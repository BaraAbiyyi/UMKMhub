<?php

namespace Tests\Unit;

use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use Symfony\Component\Finder\Finder;

/**
 * Fitness function arsitektur modular monolith UMKMHub:
 * 1. Modul hanya boleh memakai API publik (Contracts, Data, Events) modul lain.
 * 2. Arah ketergantungan antarmodul mengikuti ruleset asiklik (setara Deptrac).
 * 3. Event antarmodul hanya boleh membawa data primitif, bukan Model Eloquent.
 */
class ModuleBoundaryTest extends TestCase
{
    /** @var list<string> */
    private const PUBLIC_PARTS = ['Contracts', 'Data', 'Events'];

    /** @var array<string, list<string>> */
    private const ALLOWED_DEPENDENCIES = [
        'Calendar' => [],
        'Shipping' => ['Calendar'],
        'Catalog' => [],
        'Order' => ['Catalog'],
        'Notification' => ['Order'],
    ];

    /**
     * @return iterable<string, array{0: string, 1: string}>
     */
    public static function moduleFiles(): iterable
    {
        $root = dirname(__DIR__, 2).'/app/Modules';
        $files = Finder::create()->files()->in($root)->name('*.php')->sortByName();

        foreach ($files as $file) {
            $relativePath = str_replace('\\', '/', $file->getRelativePath());
            $module = explode('/', $relativePath)[0];
            $path = $file->getRealPath();

            if ($path !== false) {
                yield str_replace('\\', '/', $file->getRelativePathname()) => [$module, $path];
            }
        }
    }

    #[DataProvider('moduleFiles')]
    public function test_module_uses_only_public_api_of_others(string $module, string $path): void
    {
        $source = (string) file_get_contents($path);
        $violations = self::findViolations($module, $source);

        $this->assertSame([], $violations, implode("\n", $violations));
    }

    public function test_module_dependency_graph_is_acyclic(): void
    {
        $graph = [];

        foreach (self::ALLOWED_DEPENDENCIES as $module => $_) {
            $graph[$module] = [];
        }

        foreach (self::moduleFiles() as [$module, $path]) {
            $source = (string) file_get_contents($path);
            foreach (self::extractCrossModuleReferences($source) as $ref) {
                if ($ref['other'] !== $module) {
                    $graph[$module][$ref['other']] = true;
                }
            }
        }

        $state = [];
        foreach (array_keys($graph) as $node) {
            $this->assertFalse(
                $this->hasCycle($node, $graph, $state),
                "Ketergantungan melingkar terdeteksi dari modul {$node}."
            );
        }
    }

    public function test_module_events_carry_only_primitive_data_not_eloquent_models(): void
    {
        $root = dirname(__DIR__, 2).'/app/Modules';
        $eventFiles = Finder::create()->files()->in($root)->path('/Events/')->name('*.php');

        $checked = 0;

        foreach ($eventFiles as $file) {
            $relative = str_replace(['/', '.php'], ['\\', ''], str_replace('\\', '/', $file->getRelativePathname()));
            $className = 'App\\Modules\\'.$relative;

            $this->assertTrue(class_exists($className), "Kelas event {$className} tidak ditemukan.");

            $reflection = new ReflectionClass($className);
            foreach ($reflection->getProperties() as $property) {
                $type = $property->getType();
                $this->assertInstanceOf(
                    ReflectionNamedType::class,
                    $type,
                    "Properti {$className}::\${$property->getName()} harus memiliki tipe eksplisit."
                );

                $typeName = $type->getName();
                $this->assertFalse(
                    class_exists($typeName) && is_subclass_of($typeName, Model::class),
                    "Event {$className} tidak boleh membawa Model Eloquent ({$typeName}) pada properti \${$property->getName()}."
                );
            }

            $checked++;
        }

        $this->assertGreaterThanOrEqual(1, $checked, 'Minimal harus ada satu event domain di app/Modules/*/Events.');
    }

    public function test_boundary_checker_rejects_internal_module_imports_and_disallowed_directions(): void
    {
        $singleLineViolation = "<?php\nnamespace App\\Modules\\Order\\Services;\nuse App\\Modules\\Catalog\\Models\\Product;\n";
        $groupedViolation = "<?php\nnamespace App\\Modules\\Order\\Services;\nuse App\\Modules\\Catalog\\{Models\\Product, Services\\ProductService};\n";
        $inlineFqcnViolation = "<?php\nnamespace App\\Modules\\Order\\Services;\n\$p = \\App\\Modules\\Catalog\\Models\\Product::find(1);\n";
        $reverseDirectionViolation = "<?php\nnamespace App\\Modules\\Catalog\\Services;\nuse App\\Modules\\Order\\Events\\OrderStatusChanged;\n";

        $singleErrors = self::findViolations('Order', $singleLineViolation);
        $this->assertCount(1, $singleErrors);
        $this->assertStringContainsString('Modul Order melanggar batas: use App\\Modules\\Catalog\\Models', $singleErrors[0]);

        $groupedErrors = self::findViolations('Order', $groupedViolation);
        $this->assertCount(2, $groupedErrors);
        $this->assertStringContainsString('Modul Order melanggar batas:', $groupedErrors[0]);

        $inlineErrors = self::findViolations('Order', $inlineFqcnViolation);
        $this->assertCount(1, $inlineErrors);
        $this->assertStringContainsString('Modul Order melanggar batas:', $inlineErrors[0]);

        $reverseErrors = self::findViolations('Catalog', $reverseDirectionViolation);
        $this->assertCount(1, $reverseErrors);
        $this->assertStringContainsString('Modul Catalog tidak diizinkan bergantung pada modul Order', $reverseErrors[0]);
    }

    /**
     * @return list<string>
     */
    private static function findViolations(string $module, string $source): array
    {
        $violations = [];
        $allowed = self::ALLOWED_DEPENDENCIES[$module] ?? [];

        foreach (self::extractCrossModuleReferences($source) as $ref) {
            if ($ref['other'] === $module) {
                continue;
            }

            if (! in_array($ref['part'], self::PUBLIC_PARTS, true)) {
                $violations[] = "Modul {$module} melanggar batas: {$ref['statement']}";

                continue;
            }

            if (! in_array($ref['other'], $allowed, true)) {
                $violations[] = "Modul {$module} tidak diizinkan bergantung pada modul {$ref['other']}: {$ref['statement']}";
            }
        }

        return $violations;
    }

    /**
     * Mengekstrak referensi lintas modul dari pernyataan use standar, grouped use, dan FQCN inline.
     *
     * @return list<array{other: string, part: string, statement: string}>
     */
    private static function extractCrossModuleReferences(string $source): array
    {
        $references = [];

        // 1. Pernyataan use standar per baris
        preg_match_all('/^use\s+App\\\\Modules\\\\(\w+)\\\\(\w+)/m', $source, $uses, PREG_SET_ORDER);
        foreach ($uses as [$line, $other, $part]) {
            $references[] = [
                'other' => $other,
                'part' => $part,
                'statement' => $line,
            ];
        }

        // 2. Pernyataan grouped use: use App\Modules\Catalog\{Models\Product, Contracts\ProductCatalog};
        preg_match_all('/^use\s+App\\\\Modules\\\\(\w+)\\\\\{([^}]+)\}/m', $source, $groupedUses, PREG_SET_ORDER);
        foreach ($groupedUses as [, $other, $groupBody]) {
            foreach (explode(',', $groupBody) as $item) {
                $trimmed = trim($item);
                if ($trimmed === '') {
                    continue;
                }
                $part = explode('\\', $trimmed)[0];
                $references[] = [
                    'other' => $other,
                    'part' => $part,
                    'statement' => "use App\\Modules\\{$other}\\{$trimmed}",
                ];
            }
        }

        // 3. Pemanggilan FQCN inline: \App\Modules\Catalog\Models\Product
        preg_match_all('/\\\\App\\\\Modules\\\\(\w+)\\\\(\w+)/', $source, $inlineFqcns, PREG_SET_ORDER);
        foreach ($inlineFqcns as [$match, $other, $part]) {
            $references[] = [
                'other' => $other,
                'part' => $part,
                'statement' => $match,
            ];
        }

        return $references;
    }

    /**
     * @param  array<string, array<string, bool>>  $graph
     * @param  array<string, int>  $state
     */
    private function hasCycle(string $node, array $graph, array &$state): bool
    {
        $currentState = $state[$node] ?? 0;
        if ($currentState === 1) {
            return true;
        }
        if ($currentState === 2) {
            return false;
        }

        $state[$node] = 1;
        foreach (array_keys($graph[$node] ?? []) as $neighbor) {
            if ($this->hasCycle($neighbor, $graph, $state)) {
                return true;
            }
        }
        $state[$node] = 2;

        return false;
    }
}

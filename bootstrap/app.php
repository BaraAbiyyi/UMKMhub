<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureStoreApproved;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => EnsureRole::class,
            'store.approved' => EnsureStoreApproved::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Request ke /api/* selalu dijawab JSON, bukan halaman HTML
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // 401: belum login / token tidak valid / kedaluwarsa
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Silakan login terlebih dahulu.',
                    'code' => 'UNAUTHENTICATED',
                ], 401);
            }
        });

        // 429: batas rate limit terlampaui (harus didaftarkan sebelum HttpExceptionInterface)
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Terlalu banyak permintaan. Coba lagi nanti.',
                    'code' => 'TOO_MANY_REQUESTS',
                ], 429, $e->getHeaders());
            }
        });

        // 403, 404, 405, dan HTTP error lain dalam format seragam
        $exceptions->render(function (HttpExceptionInterface $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                $map = [
                    403 => ['Anda tidak memiliki akses ke aksi ini.', 'FORBIDDEN'],
                    404 => ['Resource tidak ditemukan.', 'NOT_FOUND'],
                    405 => ['Method tidak diizinkan.', 'METHOD_NOT_ALLOWED'],
                ];

                [$message, $code] = $map[$e->getStatusCode()]
                    ?? ['Terjadi kesalahan.', 'HTTP_ERROR'];

                return response()->json([
                    'message' => $message,
                    'code' => $code,
                ], $e->getStatusCode(), $e->getHeaders());
            }
        });
    })->create();

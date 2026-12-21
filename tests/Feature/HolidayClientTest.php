<?php

namespace Tests\Feature;

use App\Modules\Calendar\Services\HolidayClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HolidayClientTest extends TestCase
{
    private Carbon $holiday;

    private Carbon $regularDay;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();

        $this->holiday = now()->addMonth()->startOfMonth();
        $this->regularDay = $this->holiday->copy()->addDays(10);
    }

    public function test_returns_true_on_public_holiday_and_false_on_regular_day(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response([
                ['date' => $this->holiday->toDateString(), 'localName' => 'Hari Libur Nasional'],
            ], 200),
        ]);

        $client = app(HolidayClient::class);

        $this->assertTrue($client->isHoliday($this->holiday));
        $this->assertFalse($client->isHoliday($this->regularDay));
    }

    public function test_returns_false_when_external_api_is_down(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response(null, 503),
        ]);

        $client = app(HolidayClient::class);

        $this->assertFalse($client->isHoliday($this->holiday));
    }

    public function test_successful_result_is_cached_so_api_called_once(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response([
                ['date' => $this->holiday->toDateString()],
            ], 200),
        ]);

        $client = app(HolidayClient::class);

        $this->assertTrue($client->isHoliday($this->holiday));
        $this->assertFalse($client->isHoliday($this->regularDay));

        Http::assertSentCount(1);
    }

    public function test_failed_response_is_not_cached(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::sequence()
                ->push(null, 503)
                ->push(null, 503)
                ->push([['date' => $this->holiday->toDateString()]], 200),
        ]);

        $client = app(HolidayClient::class);

        // Panggilan pertama gagal (retry 2x -> fallback []) dan tidak di-cache.
        $this->assertFalse($client->isHoliday($this->holiday));

        // Panggilan kedua mengambil ulang dari API saat layanan pulih.
        $this->assertTrue($client->isHoliday($this->holiday));
    }
}

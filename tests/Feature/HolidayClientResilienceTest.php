<?php

namespace Tests\Feature;

use App\Modules\Calendar\Services\HolidayClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class HolidayClientResilienceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_retry_recovers_after_one_server_error(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::sequence()
                ->pushStatus(500)
                ->push([['date' => '2026-12-25']], 200),
        ]);

        $this->assertTrue(app(HolidayClient::class)->isHoliday(Carbon::parse('2026-12-25')));

        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_exhausted_retries_fall_back_to_false_and_log_warning(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::sequence()
                ->pushStatus(503)
                ->pushStatus(503),
        ]);

        Log::shouldReceive('warning')->once();

        $this->assertFalse(app(HolidayClient::class)->isHoliday(Carbon::parse('2026-12-25')));

        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_connection_failure_falls_back_and_is_logged(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        Log::shouldReceive('warning')->once();

        $this->assertFalse(app(HolidayClient::class)->isHoliday(Carbon::parse('2026-12-25')));
    }

    public function test_outgoing_request_matches_external_provider_contract(): void
    {
        Http::fake(['*' => Http::response([])]);

        app(HolidayClient::class)->isHoliday(Carbon::parse('2026-08-17'));

        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), '/publicholidays/2026/ID')
            && $request->method() === 'GET'
            && $request->hasHeader('Accept', 'application/json'));
    }

    public function test_two_checks_in_same_year_send_only_one_http_request(): void
    {
        Http::fake([
            '*/publicholidays/2026/ID' => Http::response([
                ['date' => '2026-08-17'],
            ], 200),
        ]);

        $client = app(HolidayClient::class);

        $this->assertTrue($client->isHoliday(Carbon::parse('2026-08-17')));
        $this->assertFalse($client->isHoliday(Carbon::parse('2026-08-18')));

        Http::assertSentCount(1);
    }
}

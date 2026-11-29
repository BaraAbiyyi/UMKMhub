<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShippingEstimateApiTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $holiday;

    private Carbon $workingDay;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();

        $this->holiday = now()->addMonth()->startOfMonth();
        $this->workingDay = $this->holiday->copy()->addDays(10);
    }

    public function test_shipping_estimate_returns_normal_dates_on_working_day(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response([
                ['date' => $this->holiday->toDateString(), 'localName' => 'Hari Libur'],
            ], 200),
        ]);

        $orderDate = $this->workingDay->toDateString();
        $expectedArrival = $this->workingDay->copy()->addDays(2)->toDateString();

        $this->getJson("/api/v1/shipping/estimate?city=Malang&order_date={$orderDate}")
            ->assertOk()
            ->assertJsonPath('data.city', 'Malang')
            ->assertJsonPath('data.shipping_cost', (int) config('umkmhub.shipping_cost'))
            ->assertJsonPath('data.order_date', $orderDate)
            ->assertJsonPath('data.estimated_ship_date', $orderDate)
            ->assertJsonPath('data.estimated_arrival_date', $expectedArrival)
            ->assertJsonPath('data.is_holiday_adjusted', false)
            ->assertJsonPath('data.holiday_note', null);

        Http::assertSent(fn ($request) => str_contains(
            $request->url(),
            "publicholidays/{$this->workingDay->year}/ID",
        ));
    }

    public function test_shipping_estimate_shifts_when_order_date_is_public_holiday(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response([
                ['date' => $this->holiday->toDateString(), 'localName' => 'Hari Libur'],
            ], 200),
        ]);

        $orderDate = $this->holiday->toDateString();
        $expectedShipDate = $this->holiday->copy()->addDay()->toDateString();
        $expectedArrival = $this->holiday->copy()->addDays(3)->toDateString();

        $this->getJson("/api/v1/shipping/estimate?city=Surabaya&order_date={$orderDate}")
            ->assertOk()
            ->assertJsonPath('data.order_date', $orderDate)
            ->assertJsonPath('data.estimated_ship_date', $expectedShipDate)
            ->assertJsonPath('data.estimated_arrival_date', $expectedArrival)
            ->assertJsonPath('data.is_holiday_adjusted', true);
    }

    public function test_shipping_estimate_falls_back_gracefully_when_holiday_api_is_down(): void
    {
        Http::fake([
            '*/publicholidays/*' => Http::response(null, 503),
        ]);

        $orderDate = $this->holiday->toDateString();

        $this->getJson("/api/v1/shipping/estimate?order_date={$orderDate}")
            ->assertOk()
            ->assertJsonPath('data.estimated_ship_date', $orderDate)
            ->assertJsonPath('data.is_holiday_adjusted', false);
    }

    public function test_shipping_estimate_rejects_invalid_order_date_format(): void
    {
        $this->getJson('/api/v1/shipping/estimate?order_date=29-11-2026')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['order_date']);
    }
}

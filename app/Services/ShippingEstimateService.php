<?php

namespace App\Services;

use App\Modules\Calendar\Contracts\HolidayCalendar;
use Illuminate\Support\Carbon;

class ShippingEstimateService
{
    private const MAX_HOLIDAY_SHIFT_DAYS = 14;

    private const ESTIMATED_TRANSIT_DAYS = 2;

    public function __construct(private HolidayCalendar $holidays) {}

    /**
     * Menghitung estimasi biaya dan tanggal pengiriman dengan mempertimbangkan hari libur nasional.
     *
     * @return array{
     *     city: ?string,
     *     shipping_cost: int,
     *     order_date: string,
     *     estimated_ship_date: string,
     *     estimated_arrival_date: string,
     *     is_holiday_adjusted: bool,
     *     holiday_note: ?string
     * }
     */
    public function estimate(?string $city = null, ?Carbon $orderDate = null): array
    {
        $baseDate = ($orderDate ?? now())->copy()->startOfDay();
        $shipDate = $baseDate->copy();
        $adjusted = false;
        $attempts = 0;

        while ($attempts < self::MAX_HOLIDAY_SHIFT_DAYS && $this->holidays->isHoliday($shipDate)) {
            $adjusted = true;
            $shipDate->addDay();
            $attempts++;
        }

        $arrivalDate = $shipDate->copy()->addDays(self::ESTIMATED_TRANSIT_DAYS);

        return [
            'city' => $city,
            'shipping_cost' => (int) config('umkmhub.shipping_cost'),
            'order_date' => $baseDate->toDateString(),
            'estimated_ship_date' => $shipDate->toDateString(),
            'estimated_arrival_date' => $arrivalDate->toDateString(),
            'is_holiday_adjusted' => $adjusted,
            'holiday_note' => $adjusted
                ? 'Pengiriman digeser ke hari kerja berikutnya karena tanggal bertepatan dengan hari libur nasional.'
                : null,
        ];
    }
}

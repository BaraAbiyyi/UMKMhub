<?php

namespace App\Modules\Shipping\Services;

use App\Modules\Calendar\Contracts\HolidayCalendar;
use App\Modules\Shipping\Contracts\ShippingEstimator;
use App\Modules\Shipping\Data\ShippingEstimate;
use Illuminate\Support\Carbon;

final class ShippingEstimateService implements ShippingEstimator
{
    private const MAX_HOLIDAY_SHIFT_DAYS = 14;

    private const ESTIMATED_TRANSIT_DAYS = 2;

    public function __construct(private HolidayCalendar $holidays) {}

    /**
     * Menghitung estimasi biaya dan tanggal pengiriman dengan mempertimbangkan hari libur nasional.
     */
    public function estimate(?string $city = null, ?Carbon $orderDate = null): ShippingEstimate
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

        return new ShippingEstimate(
            city: $city,
            shippingCost: (int) config('umkmhub.shipping_cost'),
            orderDate: $baseDate->toDateString(),
            estimatedShipDate: $shipDate->toDateString(),
            estimatedArrivalDate: $arrivalDate->toDateString(),
            isHolidayAdjusted: $adjusted,
            holidayNote: $adjusted
                ? 'Pengiriman digeser ke hari kerja berikutnya karena tanggal bertepatan dengan hari libur nasional.'
                : null,
        );
    }
}

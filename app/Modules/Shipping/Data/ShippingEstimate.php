<?php

namespace App\Modules\Shipping\Data;

/**
 * Data Transfer Object: hasil estimasi pengiriman yang aman melintasi batas modul.
 */
final readonly class ShippingEstimate
{
    public function __construct(
        public ?string $city,
        public int $shippingCost,
        public string $orderDate,
        public string $estimatedShipDate,
        public string $estimatedArrivalDate,
        public bool $isHolidayAdjusted,
        public ?string $holidayNote,
    ) {}

    /**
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
    public function toArray(): array
    {
        return [
            'city' => $this->city,
            'shipping_cost' => $this->shippingCost,
            'order_date' => $this->orderDate,
            'estimated_ship_date' => $this->estimatedShipDate,
            'estimated_arrival_date' => $this->estimatedArrivalDate,
            'is_holiday_adjusted' => $this->isHolidayAdjusted,
            'holiday_note' => $this->holidayNote,
        ];
    }
}

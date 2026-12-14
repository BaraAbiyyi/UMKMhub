<?php

namespace App\Modules\Calendar\Data;

/**
 * Data Transfer Object: status hari libur yang aman dibagikan lintas modul.
 */
final readonly class HolidayDateStatus
{
    public function __construct(
        public string $date,
        public bool $isHoliday,
        public string $country,
    ) {}
}

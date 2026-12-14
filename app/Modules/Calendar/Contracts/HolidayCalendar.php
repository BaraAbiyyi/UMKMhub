<?php

namespace App\Modules\Calendar\Contracts;

use App\Modules\Calendar\Data\HolidayDateStatus;
use Illuminate\Support\Carbon;

/**
 * API publik modul Calendar. Modul lain hanya boleh bergantung pada kontrak ini.
 */
interface HolidayCalendar
{
    public function isHoliday(Carbon $date): bool;

    /**
     * Mengambil daftar tanggal hari libur nasional (YYYY-MM-DD) untuk tahun tertentu.
     *
     * @return array<int, string>
     */
    public function holidays(int $year): array;

    public function checkDate(Carbon $date): HolidayDateStatus;
}

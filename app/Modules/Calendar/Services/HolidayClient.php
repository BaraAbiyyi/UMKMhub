<?php

namespace App\Modules\Calendar\Services;

use App\Modules\Calendar\Contracts\HolidayCalendar;
use App\Modules\Calendar\Data\HolidayDateStatus;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Adapter API hari libur publik (Nager.Date) untuk modul Calendar.
 */
class HolidayClient implements HolidayCalendar
{
    /**
     * Memeriksa apakah tanggal tertentu merupakan hari libur nasional.
     */
    public function isHoliday(Carbon $date): bool
    {
        $dates = $this->holidays($date->year);

        return in_array($date->toDateString(), $dates, true);
    }

    /**
     * Mengembalikan DTO status hari libur untuk tanggal tertentu.
     */
    public function checkDate(Carbon $date): HolidayDateStatus
    {
        $country = (string) config('services.holiday.country', 'ID');

        return new HolidayDateStatus(
            date: $date->toDateString(),
            isHoliday: $this->isHoliday($date),
            country: $country,
        );
    }

    /**
     * Mengambil daftar tanggal hari libur nasional (YYYY-MM-DD) untuk tahun tertentu.
     *
     * @return array<int, string>
     */
    public function holidays(int $year): array
    {
        $country = (string) config('services.holiday.country', 'ID');
        $key = "holidays:{$country}:{$year}";

        if (Cache::has($key)) {
            /** @var array<int, string> $cached */
            $cached = Cache::get($key, []);

            return $cached;
        }

        try {
            $response = Http::baseUrl((string) config('services.holiday.base_url'))
                ->acceptJson()
                ->timeout((int) config('services.holiday.timeout', 5))
                ->retry(2, 200)
                ->get("publicholidays/{$year}/{$country}")
                ->throw();

            /** @var array<int, string> $dates */
            $dates = collect($response->json())
                ->pluck('date')
                ->filter(fn (mixed $date): bool => is_string($date) && $date !== '')
                ->values()
                ->all();

            // Hanya cache respons yang berhasil agar kegagalan sementara tidak bertahan di cache.
            Cache::put($key, $dates, now()->addDay());

            return $dates;
        } catch (ConnectionException|RequestException $e) {
            // Strategi fail-open: gangguan pihak ketiga tidak boleh menjatuhkan API UMKMHub.
            Log::warning('Holiday API tidak tersedia', [
                'year' => $year,
                'country' => $country,
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }
}

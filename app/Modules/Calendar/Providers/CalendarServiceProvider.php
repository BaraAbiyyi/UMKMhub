<?php

namespace App\Modules\Calendar\Providers;

use App\Modules\Calendar\Contracts\HolidayCalendar;
use App\Modules\Calendar\Services\HolidayClient;
use Illuminate\Support\ServiceProvider;

class CalendarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(HolidayCalendar::class, HolidayClient::class);
    }
}

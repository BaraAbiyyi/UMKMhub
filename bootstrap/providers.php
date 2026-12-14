<?php

use App\Modules\Calendar\Providers\CalendarServiceProvider;
use App\Modules\Shipping\Providers\ShippingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CalendarServiceProvider::class,
    ShippingServiceProvider::class,
];

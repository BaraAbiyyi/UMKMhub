<?php

use App\Modules\Calendar\Providers\CalendarServiceProvider;
use App\Modules\Catalog\Providers\CatalogServiceProvider;
use App\Modules\Notification\Providers\NotificationServiceProvider;
use App\Modules\Order\Providers\OrderServiceProvider;
use App\Modules\Shipping\Providers\ShippingServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    CalendarServiceProvider::class,
    ShippingServiceProvider::class,
    CatalogServiceProvider::class,
    OrderServiceProvider::class,
    NotificationServiceProvider::class,
];

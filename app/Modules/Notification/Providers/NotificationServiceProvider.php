<?php

namespace App\Modules\Notification\Providers;

use App\Modules\Notification\Listeners\RecordOrderStatusNotification;
use App\Modules\Order\Events\OrderStatusChanged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Order tidak mengetahui keberadaan Notification; komunikasi satu arah lewat event.
        Event::listen(OrderStatusChanged::class, RecordOrderStatusNotification::class);
    }
}

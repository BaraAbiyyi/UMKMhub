<?php

use App\Modules\Order\Services\OrderService;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn () => app(OrderService::class)->expireOverdueOrders())
    ->everyMinute()
    ->name('expire-overdue-orders')
    ->withoutOverlapping();

Schedule::command('sanctum:prune-expired --hours=24')
    ->daily()
    ->name('prune-expired-sanctum-tokens');

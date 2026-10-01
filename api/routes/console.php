<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 | زمان‌بند.
 |
 | هر ساعت و نه هر دقیقه: جشنواره تاریخ پایان دارد، نه ساعت پایان دقیق،
 | و قیمتِ لحظه‌ای خودش بازه را بررسی می‌کند. این دستور فقط وضعیت را در
 | فهرست ادمین مرتب نگه می‌دارد.
 |
 | @see docs/SPEC.md بخش ۷
 */
Schedule::command('shop:expire-festivals')
    ->hourly()
    ->withoutOverlapping();

/*
 | یادآوری سفارش‌های معوق.
 |
 | روزی یک بار و در ساعت کاری: پیامک «پرداخت نکردی» ساعت سه بامداد
 | بدتر از نفرستادنش است. برچسب معوق خودش لحظه‌ای است و به این دستور
 | بند نیست؛ فقط یادآوری است.
 |
 | @see docs/SPEC.md بخش ۱۳
 */
Schedule::command('shop:notify-overdue')
    ->dailyAt('09:00')
    ->withoutOverlapping();

/*
 | یادآوری چک‌های نزدیک سررسید — ۱۰ روز قبل، یک بار.
 |
 | @see docs/SPEC.md بخش ۱۴
 */
Schedule::command('shop:remind-cheques')
    ->dailyAt('09:15')
    ->withoutOverlapping();

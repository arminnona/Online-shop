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
 | بخشیدن مانده مصرف‌نشده اعتبارهای منقضی‌شده.
 |
 | روزی یک بار کافی است: انقضا روزانه است، نه ساعتی، و برخلاف جشنواره
 | چیزی در فروشگاه به آن لحظه‌ای وابسته نیست — تنها اثرش مانده کیف
 | اعتبار مشتری است که همین یک بار در روز هم به‌موقع به‌روز می‌ماند.
 |
 | @see docs/ACCOUNTING.md بخش ۶
 */
Schedule::command('shop:expire-credit')
    ->dailyAt('01:00')
    ->timezone('Asia/Tehran')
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
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

/*
 | یادآوری چک‌های نزدیک سررسید — ۱۰ روز قبل، یک بار.
 |
 | @see docs/SPEC.md بخش ۱۴
 */
Schedule::command('shop:remind-cheques')
    ->dailyAt('09:15')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

/*
 | جریمه‌ی روزانه‌ی امتیازِ چک‌های برگشتیِ تسویه‌نشده.
 |
 | کمی بعد از نیمه‌شب به وقت فروشگاه، تا «امروز» همان روز تقویمی باشد.
 | اجرای مکرر بی‌خطر است و روزهای جاافتاده را پر می‌کند.
 |
 | @see docs/LOYALTY_PLAN.md فاز ۴
 */
Schedule::command('shop:penalize-bounced')
    ->dailyAt('00:10')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

/*
 | پاک‌کردن کدهای OTP قدیمی (بیش از ۷ روز).
 |
 | سقف روزانه ارسال پیامک از همین ردیف‌ها شمرده می‌شود، پس هفت روز نگه
 | می‌داریم و بعد پاک می‌کنیم تا جدول بی‌پایان بزرگ نشود.
 */
Schedule::command('shop:prune-otp-codes --days=7')
    ->dailyAt('03:30')
    ->withoutOverlapping();

/*
 | لغو خودکار سفارش‌های پرداخت‌نشده — فقط اگر `orders.auto_cancel_hours`
 | بیشتر از صفر باشد (پیش‌فرض خاموش). هر دقیقه: مهلت گروه‌ها می‌تواند فقط
 | یک ساعت باشد و مشتری تایمرش را می‌بیند؛ رزرو باید سر وقت آزاد شود.
 */
Schedule::command('shop:cancel-unpaid-orders')
    ->everyMinute()
    ->withoutOverlapping();

/*
 | پاک‌کردن سبدهای مهمان رهاشده (بیش از ۳۰ روز).
 */
Schedule::command('shop:prune-guest-carts --days=30')
    ->dailyAt('03:45')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

/*
 | پاک‌سازی هفتگی لاگ تغییرات قدیمی (طبق `activitylog.delete_records_older_than_days`).
 */
Schedule::command('activitylog:clean --force')
    ->weeklyOn(0, '03:45')
    ->withoutOverlapping();

/*
 | کانال تلگرام: کالای موجود، با قیمت روز، و حذف کالای ناموجود.
 |
 | هر دقیقه، با سقف ۱۵ تماس در هر اجرا تا از ۲۰ پیام در دقیقه‌ی تلگرام
 | رد نشود (بین هر تماس ۳ ثانیه مکث می‌کند). بدون توکن کاری نمی‌کند.
 */
Schedule::command('shop:telegram-sync --limit=15')
    ->everyMinute()
    ->withoutOverlapping(10);

/*
 | خلاصه صبح چک‌ها برای مدیر در تلگرام (معوق، امروز، فردا).
 | چک نزدیک سررسیدی نیست = پیامی نیست.
 */
Schedule::command('shop:telegram-digest')
    ->dailyAt('09:00')
    ->timezone('Asia/Tehran')
    ->withoutOverlapping();

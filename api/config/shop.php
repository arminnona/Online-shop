<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| تنظیمات ثابت فروشگاه
|--------------------------------------------------------------------------
| چیزهایی که ادمین از پنل عوض می‌کند در جدول `settings` هستند، نه اینجا.
| اینجا فقط قراردادهایی است که در کد به آن‌ها تکیه می‌شود.
|
| @see docs/ACCOUNTING.md — docs/DECISIONS.md
*/

return [

    /*
    | منطقه زمانی نمایش و مرز «ماه شمسی».
    |
    | توجه: APP_TIMEZONE روی UTC می‌ماند چون تاریخ‌ها در API و دیتابیس
    | ISO-8601 و UTC هستند. مرز ماه شمسی برای سقف ماهانه با همین منطقه
    | زمانی حساب می‌شود، نه با UTC.
    |
    | @see docs/ARCHITECTURE.md بخش ۵
    */
    'timezone' => env('SHOP_TIMEZONE', 'Asia/Tehran'),

    /*
    | همه مبالغ ریال و عدد صحیح هستند. تبدیل به تومان فقط در فرانت.
    |
    | @see docs/DECISIONS.md تصمیم ۳۰
    */
    'currency' => [
        'code' => 'IRR',
        // واحد نمایش در فرانت: هر تومان ۱۰ ریال
        'display_divisor' => 10,
    ],

    /*
    | درصدها به «واحد صدم درصد» (basis point) ذخیره می‌شوند تا گرد کردن
    | خطا نسازد: ۹٪ یعنی ۹۰۰.
    */
    'basis_points_per_percent' => 100,

    /*
    | نرخ پیش‌فرض ارزش افزوده. مقدار واقعی از جدول `settings` خوانده
    | می‌شود؛ این فقط مقدار اولیه هنگام نصب است.
    |
    | @see docs/ACCOUNTING.md بخش ۴
    */
    'default_vat_rate_bp' => (int) env('SHOP_DEFAULT_VAT_RATE_BP', 1000),

    /*
    | روش تقسیم مبالغ بین اجزا و مالک‌ها: بزرگ‌ترین باقیمانده.
    | باقیمانده ریال به ردیف‌هایی می‌رود که بزرگ‌ترین کسر را دارند.
    |
    | @see docs/ACCOUNTING.md بخش ۰
    */
    'rounding' => 'largest_remainder',

    /*
    | روش‌های کسر موجودی بین مالک‌ها. پیش‌فرض «مساوی با چرخش» است و
    | جای چرخش در ستون `allocation_cursor` محصول نگه داشته می‌شود.
    |
    | @see docs/SPEC.md بخش ۱۰ — docs/DECISIONS.md تصمیم ۱۴
    */
    'allocation_strategies' => [
        'equal_round_robin',
        'largest_stock_first',
        'cheapest_cost_first',
        'oldest_lot_first',
    ],
    'default_allocation_strategy' => 'equal_round_robin',

    /*
    | ورود با OTP: محدودیت نرخ و قفل بعد از تلاش اشتباه.
    |
    | @see docs/ARCHITECTURE.md بخش ۷
    */
    'otp' => [
        'length' => 5,

        // کد پس از ۲ دقیقه منقضی می‌شود
        'ttl_seconds' => 120,

        // پس از ۵ تلاش اشتباه، کد سوخته است
        'max_attempts' => 5,

        // حداکثر ۱ کد در هر ۲ دقیقه برای هر شماره
        'resend_after_seconds' => 120,

        // حداکثر ۵ کد در ساعت برای هر شماره
        'max_per_hour' => 5,
    ],

    /*
    | آپلود فیش، چک و مدارک: تصویر یا PDF، حداکثر ۵ مگابایت.
    */
    'uploads' => [
        'max_kilobytes' => 5120,
        'mimes' => ['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        'signed_url_ttl_minutes' => 10,
    ],

    /*
    | درایور پیامک. در فاز ۱ فقط «log» است: پیام در لاگ نوشته می‌شود.
    |
    | @see docs/DECISIONS.md تصمیم ۲۸
    */
    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
    ],

];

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
    | چهار روش کسر موجودی بین مالک‌ها در خودِ enum (`AllocationStrategyType`)
    | تعریف شده‌اند، نه اینجا — یک فهرست جدا که باید با آن enum هماهنگ
    | بماند، دقیقاً همان چیزی بود که از دست رفت (تصمیم ۱۴۴): این فهرست
    | زمانی سه نام دیگر داشت («بیشترین موجودی اول»، «ارزان‌ترین هزینه
    | اول»، «قدیمی‌ترین دسته اول») که با نام‌های واقعی SPEC بخش ۱۰
    | («به نسبت موجودی»، «اولویت‌دار»، «اول‌ورود») یکی نبودند.
    |
    | نوبتِ «مساوی با چرخش» در جدول `allocation_turns` نگه داشته می‌شود؛
    | ستون `allocation_cursor` خودِ محصول از زمانی که آن جدول ساخته شد
    | خوانده نمی‌شود (مانده چون حذفش مهاجرت جدا می‌خواهد).
    |
    | @see docs/SPEC.md بخش ۱۰ — docs/DECISIONS.md تصمیم ۱۴۴
    */

    /*
    | مقدار اولیه تنظیم‌هایی که ادمین از پنل عوض می‌کند.
    |
    | جدول `settings` تا وقتی ادمین چیزی ذخیره نکرده خالی است، و خواندنِ
    | کلیدِ نبوده باید همین مقدارها را بدهد نه null. پس این فهرست «مقدار
    | پیش‌فرض» است، نه «تنظیم»: جای تنظیم واقعی دیتابیس است.
    |
    | @see docs/SPEC.md بخش ۸
    */
    'setting_defaults' => [
        /*
        | اجزای پکیج در سقف خرید خود محصول هم شمرده شوند.
        |
        | پیش‌فرض خاموش است: سقف پکیج جدا از سقف اجزای آن است. روشن
        | کردنش یعنی خرید یک پکیج، سهمیه ماهانه محصولات داخلش را هم
        | مصرف می‌کند.
        */
        'limits.count_package_components' => false,

        /*
        | پیش‌فرض کالای تازه.
        |
        | این سه مقدار از فرم محصول **برداشته شدند**: برای بیشتر کالاها
        | یکی هستند و در هر فرم یک تصمیم اضافه می‌ساختند. ادمین یک بار
        | اینجا تنظیم می‌کند و کالای تازه خودش همین را می‌گیرد.
        |
        | ستون‌های محصول سر جایشان هستند، پس تغییر تک‌کالایی بعداً (یا با
        | ویرایش گروهی) ممکن است بدون مهاجرت.
        |
        | @see docs/DECISIONS.md تصمیم ۶۷
        */
        'catalog.default_out_of_stock_behavior' => 'show_label',
        'catalog.default_low_stock_threshold' => 0,
        'inventory.default_allocation_strategy' => 'equal_round_robin',

        /*
        | درصد ارزش افزوده، به واحد صدم درصد: ۱۰٪ یعنی ۱۰۰۰.
        |
        | قیمت‌های سایت **شامل** مالیات‌اند، پس این نرخ برای بیرون کشیدن
        | مالیات از قیمت به کار می‌رود، نه اضافه کردن به آن
        | (ACCOUNTING §۴).
        |
        | مقدار اولیه از `shop.default_vat_rate_bp` می‌آید تا نصب تازه و
        | محیط‌های مختلف یک جای تعریف داشته باشند.
        */
        'tax.vat_rate_bp' => (int) env('SHOP_DEFAULT_VAT_RATE_BP', 1000),

        /*
        | هزینه ارسال، مبلغ ثابت به ریال.
        |
        | در حساب شرکا نمی‌آید: در «درآمد ارسال» جدا ثبت می‌شود
        | (ACCOUNTING §۵).
        */
        'shipping.flat_rial' => 0,

        /*
        | سفارش زیر این مبلغ ثبت نمی‌شود. صفر یعنی حد پایینی نیست.
        |
        | فروش عمده است و سفارش ۵۰ هزار تومانی هزینه بسته‌بندی و ارسالش
        | از سودش بیشتر است.
        */
        'orders.min_total_rial' => 0,

        /*
        | لغو خودکار سفارش پرداخت‌نشده: این‌قدر ساعت بعد از پایان مهلت
        | پرداخت. صفر یعنی خاموش (سفارش فقط دستی لغو می‌شود).
        */
        'orders.auto_cancel_hours' => 0,

        /*
        | امتیاز وفاداری (docs/LOYALTY_PLAN.md).
        |
        | `points_per_million_rial`: به ازای هر یک میلیون ریال خرید
        | تسویه‌شده چند امتیاز. صفر یعنی خرید امتیاز نمی‌دهد. خواندنش
        | کار فاز ۴ است (کسب امتیاز)؛ فاز ۱ فقط تنظیم و اعتبارسنجی را دارد.
        |
        | `penalty_points_per_day`: امتیاز منفی هر روز تأخیر چک برگشتی.
        | صفر یعنی جریمه‌ی روزانه نیست (محرومیت از چک جداست و می‌ماند).
        |
        | عددهای پیش‌فرض حدسی‌اند و ادمین باید با منطق کسب‌وکار تنظیمشان کند.
        */
        'loyalty.points_per_million_rial' => 10,
        'loyalty.penalty_points_per_day' => 5,

        /*
        | اطلاعات فروشنده روی فاکتور (SPEC بخش ۱۶).
        |
        | خالی می‌مانند تا ادمین در تنظیمات پرشان کند؛ فاکتور با مقدار
        | خالی هم ساخته می‌شود، چون بسته شدن فروش نباید منتظر پر کردن
        | یک فرم بماند.
        */
        'brand.name' => '',

        /*
        | شعار و رنگ، برای هدر فروشگاه.
        |
        | SPEC بخش ۲۰: «نام فروشگاه، لوگو و رنگ اصلی از تنظیمات قابل
        | تغییرند.» رنگ خالی یعنی همان سرمه‌ای پیش‌فرض قالب.
        */
        'brand.tagline' => '',
        'brand.primary_color' => '', // قدیمی: فقط جایگزین theme.shop_color اگر آن خالی باشد
        'theme.shop_color' => '',
        'theme.admin_color' => '',
        'brand.national_id' => '',
        'brand.economic_code' => '',
        'brand.address' => '',
        'brand.phone' => '',
        // کد پستی و آدرس سایت فروشنده، روی فاکتور؛ آدرس سایت خالی باشد آدرس خود سامانه می‌آید.
        'brand.postal_code' => '',
        'brand.website' => '',
        // ایمیل تماس، در صفحهٔ «تماس با ما».
        'brand.email' => '',

        /*
        | متن صفحه‌های اطلاعاتی فروشگاه (App\Support\ShopPages). پیش‌فرض‌ها
        | یک متن نمونهٔ عمومی‌اند (resources/pages) تا صفحه خالی نماند؛ ادمین
        | ویرایششان می‌کند. خالی ذخیره شود یعنی آن صفحه نیست.
        */
        'pages.about' => (string) file_get_contents(resource_path('pages/about.md')),
        'pages.contact' => (string) file_get_contents(resource_path('pages/contact.md')),
        'pages.faq' => (string) file_get_contents(resource_path('pages/faq.md')),
        'pages.terms' => (string) file_get_contents(resource_path('pages/terms.md')),
        'pages.returns' => (string) file_get_contents(resource_path('pages/returns.md')),
        'pages.privacy' => (string) file_get_contents(resource_path('pages/privacy.md')),

        /*
        | فاکتور: مهر فروشنده (فقط با آپلود عوض می‌شود، مثل لوگوی پست) و متن پایین فاکتور.
        | لوگوی فاکتور همان `post.logo_path` است.
        */
        'invoice.stamp_path' => '',
        'invoice.footer_note' => '',

        /*
        | مشخصات فرستنده روی برچسب پست («خروجی پست» در فهرست سفارش‌ها).
        | هر کدام خالی باشد، نام و آدرس و تلفن فروشگاه جایش می‌نشیند.
        | `post.logo_path` مسیر لوگوی آپلودشده روی دیسک `media` است و از
        | فرم تنظیم‌ها با ذخیرهٔ عادی عوض نمی‌شود، فقط با آپلود.
        */
        'post.sender_name' => '',
        'post.sender_address' => '',
        'post.sender_phone' => '',
        'post.sender_postal_code' => '',
        'post.sender_national_id' => '',
        'post.sender_website' => '',
        // متن «روش حمل و نقل» پایین برچسب؛ خالی یعنی «پست».
        'post.shipping_method' => 'پست',
        'post.logo_path' => '',

        /*
        | اطلاعات پرداخت برای مشتری (کارت‌به‌کارت، چک، فیش). خالی یعنی
        | آن روش در صفحه پرداخت اطلاعاتی نشان نمی‌دهد.
        */
        'payment.card_number' => '',
        'payment.card_holder' => '',
        // حساب بانکی برای واریز؛ روی پیش‌فاکتور کنار شمارهٔ کارت چاپ می‌شود.
        'payment.bank_name' => '',
        'payment.account_number' => '',
        'payment.sheba' => '',
        'payment.cheque_payee' => '',
        'payment.cheque_note' => '',
        'payment.receipt_note' => '',
        'payment.instructions.receipt' => '',
        'payment.instructions.card_transfer' => '',
        'payment.instructions.cheque' => '',

        /*
        | قیمت چکی روزشمار و قاعده‌های ثبت چک (docs/CHEQUE_PLAN.md).
        |
        | `default_monthly_bp`: سود ماهانهٔ طرح «پیش‌فرض» به صدم درصد
        | (۳۰۰ = ۳٪)؛ روزانه حساب می‌شود (۳٪ ماهانه = ۰٫۱٪ هر روز).
        | `default_max_days`: سقف مدت طرح پیش‌فرض.
        | `single_max_mode`: دورترین چک — `cart` یعنی بلندترین سقف کالاهای
        | سبد، `fixed` یعنی `single_max_days`.
        | `max_count` و `min_amount_rial`: صفر یعنی بدون محدودیت.
        | `approve_at`: چک در کدام مرحله «پرداخت تأییدشده» شمرده شود و سفارش
        | وارد مراحل پردازش شود — `terms` (مبلغ و تاریخ)، `sayad` (صیادی) یا
        | `received` (دریافت اصل چک).
        */
        'cheque.default_monthly_bp' => 300,
        'cheque.default_max_days' => 90,
        // گام انتخاب مدت برای کالایی که گام خودش را ندارد: 1، 10، 15 یا 30 روز.
        'cheque.default_step' => 1,
        'cheque.single_max_mode' => 'cart',
        'cheque.single_max_days' => 90,
        'cheque.max_count' => 0,
        'cheque.min_amount_rial' => 0,
        'cheque.approve_at' => 'sayad',
        // چک نقدنشده از چند روز مانده به سررسید «کار باز» داشبورد می‌شود (سررسیدگذشته همیشه).
        'cheque.due_soon_days' => 7,
        // چه کسی قیمت چکی را در فروشگاه می‌بیند: public (همه، حتی مهمان)، login (هر واردشده)،
        // eligible (فقط مشتری مجاز به خرید چکی). خرید چکی همیشه فقط برای مجازهاست.
        'cheque.price_visibility' => 'public',
    ],

    /*
    | ورود با OTP: محدودیت نرخ و قفل بعد از تلاش اشتباه.
    |
    | @see docs/ARCHITECTURE.md بخش ۷
    */
    'otp' => [
        'length' => 6,

        // کد پس از ۲ دقیقه منقضی می‌شود
        'ttl_seconds' => 120,

        // پس از ۵ تلاش اشتباه، کد سوخته است
        'max_attempts' => 5,

        // حداکثر ۱ کد در هر ۲ دقیقه برای هر شماره
        'resend_after_seconds' => 120,

        // حداکثر ۵ کد در ساعت برای هر شماره
        'max_per_hour' => 5,

        // سقف روزانه (۲۴ ساعت گذشته) برای هر شماره و برای هر IP؛ جلوی
        // پیامک‌بمباران و هدررفتن اعتبار پنل پیامک را می‌گیرد.
        'max_per_mobile_per_day' => 10,
        'max_per_ip_per_day' => 30,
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

        // ملی پیامک (SMS_DRIVER=melipayamak). رمز می‌تواند کلید API پنل باشد.
        'melipayamak' => [
            'username' => env('MELIPAYAMAK_USERNAME'),
            'password' => env('MELIPAYAMAK_PASSWORD'),
            // فقط برای سرویس OTP بدون قالب؛ با قالب (body_id) لازم نیست.
            'from' => env('MELIPAYAMAK_FROM'),
            'body_id' => env('MELIPAYAMAK_BODY_ID') ?: null,
        ],
    ],

    /*
    | کش کوتاه‌مدت پاسخ‌های عمومی کاتالوگ (CacheShopResponse). برای خاموش کردن:
    | SHOP_RESPONSE_CACHE=false
    */
    'response_cache' => [
        'enabled' => (bool) env('SHOP_RESPONSE_CACHE', true),
    ],

];

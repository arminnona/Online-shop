<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | دیسک پیش‌فرض
    |--------------------------------------------------------------------------
    | پیش‌فرض «خصوصی» است تا اگر جایی دیسک صریح داده نشد، فایل به‌اشتباه
    | عمومی نشود.
    |
    | @see docs/ARCHITECTURE.md بخش ۷
    */

    'default' => env('FILESYSTEM_DISK', 'private'),

    'disks' => [

        /*
         | فیش پرداخت، تصویر چک و مدارک. فقط با لینک امضاشده و موقت
         | قابل دریافت‌اند و هیچ‌وقت مستقیم سرو نمی‌شوند.
         */
        'private' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

        /*
         | تصاویر عمومی محصولات. Caddy این پوشه را روی /files سرو می‌کند،
         | پس درخواست تصویر به PHP نمی‌رسد.
         */
        'media' => [
            'driver' => 'local',
            'root' => public_path('files'),
            /*
             | آدرس **نسبی** و نه با APP_URL: تصویر روی همان دامنه‌ای باز شود که
             | صفحه روی آن است. با آدرس کامل، کسی که سایت را با localhost باز
             | می‌کرد و APP_URL روی آی‌پی شبکه بود (یا برعکس)، عکس را از «مبدأ
             | دیگری» می‌گرفت و CSP (`img-src 'self'`) بلاکش می‌کرد. تلگرام و PDF
             | از مسیر فایل روی دیسک می‌خوانند و به این آدرس وابسته نیستند.
             */
            'url' => '/files',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        /*
         | خروجی موقت اکسل و PDF که در صف ساخته می‌شوند.
         */
        'exports' => [
            'driver' => 'local',
            'root' => storage_path('app/private/exports'),
            'serve' => true,
            'visibility' => 'private',
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    | نیازی به symlink نیست: پوشه public/files خودش زیر public است.
    */
    'links' => [],

];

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
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/files',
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

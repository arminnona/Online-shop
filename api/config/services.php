<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    /*
     | کانال تلگرام فروشگاه. خالی بودن توکن یا شناسه کانال = خاموش.
     | `proxy`: اگر سرور مستقیم به api.telegram.org نمی‌رسد.
     */
    'telegram' => [
        'token' => env('TELEGRAM_BOT_TOKEN'),
        'channel_id' => env('TELEGRAM_CHANNEL_ID'),
        'shop_url' => env('TELEGRAM_SHOP_URL'),
        'proxy' => env('TELEGRAM_PROXY'),
        // واسط روی هاست خارج از ایران (deploy/telegram-relay). خالی = مستقیم به api.telegram.org.
        'base_url' => env('TELEGRAM_BASE_URL'),
        'relay_key' => env('TELEGRAM_RELAY_KEY'),
        // مدت انتظار getUpdates؛ پشت هاست اشتراکی کمتر (مثلاً ۱۰) بگذارید.
        'poll_seconds' => (int) env('TELEGRAM_POLL_SECONDS', 25),
        // چت خصوصی مدیر برای بات مدیریت (فیش، چک، تیکت). خالی = بات مدیریت خاموش.
        'admin_chat_id' => env('TELEGRAM_ADMIN_CHAT_ID'),
    ],

    /*
     | بات مدیریت: **بات جدا** از بات کانال، با توکن خودش. اگر توکن کانال لو
     | برود یا بات کانال محدود شود، گزارش‌های مالی و فیش‌ها در خطر نیستند.
     | خالی بودن توکن = بات مدیریت خاموش.
     */
    'telegram_admin' => [
        'token' => env('TELEGRAM_ADMIN_BOT_TOKEN'),
    ],

    /*
     | کانال بله — API بله همان API تلگرام است (docs.bale.ai).
     | خالی بودن توکن یا شناسه کانال = خاموش. `shop_url` خالی باشد از تلگرام می‌آید.
     */
    'bale' => [
        'token' => env('BALE_BOT_TOKEN'),
        'channel_id' => env('BALE_CHANNEL_ID'),
        'shop_url' => env('BALE_SHOP_URL'),
        'base_url' => 'https://tapi.bale.ai',
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];

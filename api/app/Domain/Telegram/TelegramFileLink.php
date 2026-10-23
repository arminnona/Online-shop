<?php

declare(strict_types=1);

namespace App\Domain\Telegram;

use App\Http\Controllers\Api\V1\TelegramFileController;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * لینک موقت و امضاشده به یک فایل روی دیسک، برای اینکه **خود تلگرام** عکس را
 * از سایت بردارد.
 *
 * چرا: از سرور داخل ایران، آپلود بیش از چند کیلوبایت به Cloudflare (واسط
 * تلگرام) بی‌صدا قطع می‌شود؛ درخواست‌های کوچک رد می‌شوند. پس به‌جای فرستادن
 * خود عکس، فقط آدرسش را می‌فرستیم و تلگرام از `APP_URL` دانلودش می‌کند.
 *
 * فیش و تصویر چک خصوصی‌اند: لینک امضا دارد و چند دقیقه بعد باطل می‌شود؛ با
 * حدس زدن یا دست بردن در آدرس به فایل دیگری نمی‌شود رسید. فقط دو دیسک
 * `private` و `media` مجازند.
 *
 * @see TelegramFileController
 */
final class TelegramFileLink
{
    /** تلگرام عکس را همان لحظه برمی‌دارد؛ چند دقیقه برای تلاش دوباره کافی است. */
    public const TTL_MINUTES = 10;

    public const DISKS = ['private', 'media'];

    /**
     * آدرس عمومی موقت برای یک فایل محلی، یا null اگر فایل در دیسک‌های مجاز
     * نیست (آن وقت همان آپلود قبلی).
     */
    public function forLocalPath(string $absolutePath): ?string
    {
        $base = rtrim((string) config('app.url'), '/');

        if (! str_starts_with($base, 'https://')) {
            // تلگرام فقط از آدرس عمومی برمی‌دارد؛ localhost و http یعنی محیط توسعه.
            return null;
        }

        $real = realpath($absolutePath);

        if ($real === false) {
            return null;
        }

        foreach (self::DISKS as $disk) {
            $root = realpath(Storage::disk($disk)->path(''));

            if ($root === false || ! str_starts_with($real, $root.DIRECTORY_SEPARATOR)) {
                continue;
            }

            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($real, strlen($root) + 1));

            return $base.URL::temporarySignedRoute(
                'telegram.file',
                now()->addMinutes(self::TTL_MINUTES),
                ['d' => $disk, 'p' => $relative],
                absolute: false,
            );
        }

        return null;
    }
}

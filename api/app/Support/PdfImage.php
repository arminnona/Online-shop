<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * تصویر برای PDF با اندازهٔ دقیق (میلی‌متر).
 *
 * **اندازه همین‌جا حساب می‌شود و نه با CSS**: mPDF به `max-width` و
 * `max-height` تصویر اعتنا نمی‌کند و تصویر بزرگ با اندازهٔ واقعی‌اش چاپ
 * می‌شد؛ همان مشکل لوگوی «خروجی پست». تصویر با حفظ نسبت در قاب جا می‌گیرد
 * و عرض و ارتفاع صریح روی `<img>` می‌نشیند.
 */
final class PdfImage
{
    /**
     * @param  string  $relative  مسیر روی دیسک `media`؛ خالی یعنی تصویری نیست
     * @return array{path: string, width: float, height: float}|null
     */
    public static function fit(string $relative, float $boxWidthMm, float $boxHeightMm): ?array
    {
        $relative = trim($relative);

        if ($relative === '' || ! Storage::disk('media')->exists($relative)) {
            return null;
        }

        $path = Storage::disk('media')->path($relative);
        $size = @getimagesize($path);

        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        $scale = min($boxWidthMm / $size[0], $boxHeightMm / $size[1]);

        return [
            'path' => $path,
            'width' => round($size[0] * $scale, 2),
            'height' => round($size[1] * $scale, 2),
        ];
    }
}

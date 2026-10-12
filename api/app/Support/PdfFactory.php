<?php

declare(strict_types=1);

namespace App\Support;

use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;

/**
 * ساخت نمونهٔ mPDF برای همهٔ خروجی‌های PDF (فاکتور، برچسب پست، برگه انبار).
 *
 * تنظیم قلم‌ها و جهت سند یک جاست تا خروجی‌ها از هم جدا نیفتند:
 *
 *  • `vazir`      — قلم متن (وزیرمتن Regular/Bold).
 *  • `vaziratitr` — قلم تیترها (وزیرمتن Black).
 *  • `dejavusans` — فقط **جایگزین** برای نویسه‌هایی که وزیرمتن ندارد
 *    (مثل ☐ جای تیک)، با `useSubstitutions`.
 *
 * **چرا وزیرمتن و نه بی‌نازنین/بی‌تیتر؟** آن دو قلم قدیمی جدول OTL
 * ندارند و mPDF با موتور داخلی‌اش حروف را بد وصل می‌کرد (شکاف بین حرف‌ها).
 * وزیرمتن جدول‌های GSUB/GDEF دارد و با `useOTL` درست شکل می‌گیرد. همان
 * قلم سایت است و مجوز OFL دارد، پس در مخزن می‌ماند.
 *
 * فایل‌های قلم در `resources/fonts` هستند. اگر نبودند، mPDF با DejaVu
 * ادامه می‌دهد و خروجی خراب نمی‌شود.
 */
final class PdfFactory
{
    /**
     * @param  array<string, mixed>  $options  فرمت، حاشیه‌ها و …؛ روی پیش‌فرض‌ها می‌نشینند.
     */
    public static function make(array $options = []): Mpdf
    {
        $fontDir = resource_path('fonts');
        $hasFonts = is_file($fontDir.'/Vazirmatn-Regular.ttf') && is_file($fontDir.'/Vazirmatn-Black.ttf');

        $config = [
            'mode' => 'utf-8',
            // راست‌به‌چپ در سطح سند: جدول‌ها و شماره صفحه هم باید برگردند.
            'directionality' => 'rtl',
            'default_font' => 'dejavusans',
            'tempDir' => storage_path('app/mpdf'),
        ];

        if ($hasFonts) {
            $dirs = (new ConfigVariables)->getDefaults()['fontDir'];
            $data = (new FontVariables)->getDefaults()['fontdata'];

            $config['fontDir'] = [...$dirs, $fontDir];
            $config['fontdata'] = $data + [
                'vazir' => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                    'useOTL' => 0xFF,
                ],
                'vaziratitr' => [
                    'R' => 'Vazirmatn-Black.ttf',
                    'B' => 'Vazirmatn-Black.ttf',
                    'useOTL' => 0xFF,
                ],
            ];
            $config['default_font'] = 'vazir';
            $config['useSubstitutions'] = true;
            $config['backupSubsFont'] = ['dejavusans'];
        }

        return new Mpdf($options + $config);
    }
}

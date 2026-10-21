<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Exceptions\ApiException;
use App\Support\ErrorCode;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * نوشتن یک تصویر آپلودی روی دیسک `media`، در دو اندازه.
 *
 * **چرا دو اندازه؟** کارت محصول در فهرست فروشگاه حدود ۳۰۰ پیکسل جا
 * دارد. فرستادن تصویر ۱۶۰۰ پیکسلی برای آن کارت یعنی ده برابر حجم لازم،
 * ضربدر تعداد کارت‌های یک صفحه. پس کنار تصویر اصلی یک «بندانگشتی»
 * نوشته می‌شود و فهرست‌ها همان را می‌گیرند.
 *
 * **چرا بهینه‌ساز تصویر نکست استفاده نشد؟** آن ابزار فایل را از پوشه
 * `public` خودِ نکست می‌خواند و تصویرها اینجا روی دیسک API می‌نشینند و
 * با Caddy سرو می‌شوند (ARCHITECTURE بخش ۸). یعنی باید volume را به
 * کانتینر فرانت هم وصل می‌کردیم تا یک کار ساده انجام شود.
 *
 * **چرا کتابخانه تصویر اضافه نشد؟** کل کاری که لازم است کوچک کردن و
 * نوشتن است و GD — که برای mPDF از قبل نصب است — هر دو را دارد. یک
 * وابستگی تازه برای سی خط کد توجیه ندارد.
 *
 * رمزگشایی و رمزگذاری دوباره یک سود جانبی هم دارد: فراداده EXIF (از
 * جمله موقعیت جغرافیایی دوربین) در فایل خروجی نمی‌ماند.
 *
 * @see docs/SPEC.md بخش ۴ — docs/ARCHITECTURE.md بخش ۷
 */
final class ImageStore
{
    /** بزرگ‌ترین ضلع تصویر اصلی؛ بزرگ‌تر از این کوچک می‌شود. */
    private const MAX_SIDE = 1600;

    /** عرض بندانگشتی. */
    private const THUMB_WIDTH = 400;

    public const THUMB_SUFFIX = '-thumb';

    /**
     * قالب‌های مجاز و پسوند خروجی‌شان.
     *
     * قالب از **محتوای** فایل خوانده می‌شود نه از پسوند یا هدری که
     * مرورگر فرستاده؛ هر دو را فرستنده تعیین می‌کند و هیچ‌کدام سند
     * نیست (ARCHITECTURE بخش ۷).
     *
     * @var array<int, string>
     */
    private const ALLOWED = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];

    /**
     * سقف تعداد پیکسل.
     *
     * حجم فایل را درخواست اعتبارسنجی می‌کند، ولی یک PNG پنج‌مگابایتی
     * می‌تواند ۲۰۰ مگاپیکسل باشد و هنگام باز شدن در حافظه، PHP را
     * بکشد.
     *
     * GD هر پیکسل را حدود ۴ بایت (truecolor) نگه می‌دارد و هنگام
     * کوچک‌کردن و چرخاندن EXIF دو یا سه نسخه هم‌زمان در حافظه‌اند:
     * ۲۰ مگاپیکسل ≈ ۸۰ مگابایت برای یک نسخه، ≈ ۲۴۰ مگابایت در اوج، که
     * زیر `memory_limit` معمول (۵۱۲ مگابایت) می‌ماند. ۵۰ مگاپیکسل
     * همان را از سقف رد می‌کرد.
     */
    private const MAX_PIXELS = 20_000_000;

    /**
     * @param  string  $folder  پوشه نسبی، مثل `product/12`
     * @param  int  $maxSide  بزرگ‌ترین ضلع تصویر اصلی؛ بنرِ تمام‌عرض بیش از ۱۶۰۰ لازم دارد
     */
    public function store(UploadedFile $file, string $folder, int $maxSide = self::MAX_SIDE): StoredImage
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw $this->invalid('فایل آپلودی خوانده نشد. دوباره تلاش کنید.');
        }

        $info = @getimagesize($path);

        if ($info === false || ! isset(self::ALLOWED[$info[2]])) {
            throw $this->invalid('فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.');
        }

        [$width, $height] = [$info[0], $info[1]];
        $type = $info[2];
        $extension = self::ALLOWED[$type];

        if ($width * $height > self::MAX_PIXELS) {
            throw $this->invalid('ابعاد تصویر بیش از حد بزرگ است. تصویر کوچک‌تری بفرستید.');
        }

        $source = $this->read($path, $type);

        // گوشی عکس را «خوابیده» ذخیره می‌کند و جهتش را در EXIF می‌نویسد.
        // چون بازنویسی EXIF را دور می‌اندازد، باید قبل از آن اعمال شود.
        if ($type === IMAGETYPE_JPEG) {
            $source = $this->applyExifOrientation($source, $path);
        }

        try {
            $disk = Storage::disk('media');
            $disk->makeDirectory($folder);

            $name = Str::lower(Str::ulid()->toString());
            $relative = $folder.'/'.$name.'.'.$extension;
            $thumbRelative = $folder.'/'.$name.self::THUMB_SUFFIX.'.'.$extension;

            // تصویر اصلی: اگر از سقف کوچک‌تر است، همان اندازه می‌ماند.
            $main = $this->scaleToBox($source, $maxSide);
            $this->write($main, $type, $disk->path($relative));

            $thumb = $this->scaleToWidth($main, self::THUMB_WIDTH);
            $this->write($thumb, $type, $disk->path($thumbRelative));

            $stored = new StoredImage(
                path: $relative,
                width: imagesx($main),
                height: imagesy($main),
                sizeBytes: (int) $disk->size($relative),
            );

            if ($thumb !== $main) {
                imagedestroy($thumb);
            }

            if ($main !== $source) {
                imagedestroy($main);
            }

            return $stored;
        } finally {
            imagedestroy($source);
        }
    }

    /** پاک کردن فایل تصویر و بندانگشتی‌اش. */
    public function forget(string $path): void
    {
        Storage::disk('media')->delete([$path, self::thumbPathFor($path)]);
    }

    /**
     * مسیر بندانگشتی از مسیر تصویر اصلی ساخته می‌شود.
     *
     * قرارداد نام، جای ستون دوم در جدول را می‌گیرد: هر ردیف `media`
     * دقیقاً یک بندانگشتی دارد، پس ذخیره کردن مسیرش داده تکراری است.
     */
    public static function thumbPathFor(string $path): string
    {
        $dot = strrpos($path, '.');

        if ($dot === false) {
            return $path.self::THUMB_SUFFIX;
        }

        return substr($path, 0, $dot).self::THUMB_SUFFIX.substr($path, $dot);
    }

    private function read(string $path, int $type): GdImage
    {
        $image = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => false,
        };

        if ($image === false) {
            throw $this->invalid('تصویر خراب است و باز نشد.');
        }

        return $image;
    }

    /**
     * چرخاندن تصویر JPEG بر اساس برچسب جهت EXIF (فقط اگر افزونه exif باشد).
     */
    private function applyExifOrientation(GdImage $image, string $path): GdImage
    {
        if (! function_exists('exif_read_data') || ! function_exists('imagerotate')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;

        $angle = match ($orientation) {
            3, 4 => 180,
            6, 5 => -90,
            8, 7 => 90,
            default => 0,
        };

        $flip = in_array($orientation, [2, 4, 5, 7], true);

        if ($angle === 0 && ! $flip) {
            return $image;
        }

        if ($flip && function_exists('imageflip')) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        if ($angle === 0) {
            return $image;
        }

        $rotated = imagerotate($image, $angle, 0);

        if ($rotated === false) {
            return $image;
        }

        imagedestroy($image);

        return $rotated;
    }

    /** کوچک کردن تا هر دو ضلع از `$box` کمتر شوند؛ بزرگ‌نمایی هرگز. */
    private function scaleToBox(GdImage $source, int $box): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);
        $longest = max($width, $height);

        if ($longest <= $box) {
            return $source;
        }

        $ratio = $box / $longest;

        return $this->resize($source, (int) round($width * $ratio), (int) round($height * $ratio));
    }

    private function scaleToWidth(GdImage $source, int $width): GdImage
    {
        $sourceWidth = imagesx($source);

        if ($sourceWidth <= $width) {
            return $source;
        }

        $height = (int) round(imagesy($source) * ($width / $sourceWidth));

        return $this->resize($source, $width, $height);
    }

    private function resize(GdImage $source, int $width, int $height): GdImage
    {
        $target = imagecreatetruecolor(max(1, $width), max(1, $height));

        if ($target === false) {
            throw $this->invalid('کوچک کردن تصویر ممکن نشد.');
        }

        // شفافیت PNG و WebP باید حفظ شود، وگرنه پس‌زمینه سیاه می‌شود.
        imagealphablending($target, false);
        imagesavealpha($target, true);

        imagecopyresampled(
            $target, $source,
            0, 0, 0, 0,
            imagesx($target), imagesy($target),
            imagesx($source), imagesy($source),
        );

        return $target;
    }

    private function write(GdImage $image, int $type, string $absolutePath): void
    {
        // تصویر کوچک بدون بازنمونه‌گیری می‌آید و پرچم شفافیتش روشن نیست؛ بدون این
        // خط، لوگوی PNG با زمینهٔ شفاف با پس‌زمینهٔ سیاه ذخیره می‌شد.
        if ($type === IMAGETYPE_PNG || $type === IMAGETYPE_WEBP) {
            imagesavealpha($image, true);
        }

        $ok = match ($type) {
            // تصویر تدریجی: روی اینترنت کند، تصویر زودتر دیده می‌شود.
            IMAGETYPE_JPEG => imageinterlace($image, true) && imagejpeg($image, $absolutePath, 82),
            IMAGETYPE_PNG => imagepng($image, $absolutePath, 7),
            IMAGETYPE_WEBP => imagewebp($image, $absolutePath, 82),
            default => false,
        };

        if (! $ok) {
            throw $this->invalid('نوشتن تصویر روی دیسک ممکن نشد.');
        }
    }

    private function invalid(string $message): ApiException
    {
        return ApiException::unprocessable(ErrorCode::UPLOAD_INVALID, $message);
    }
}

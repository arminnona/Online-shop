<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * نتیجه ذخیره یک تصویر روی دیسک.
 *
 * ابعاد و حجم همان‌جا که فایل نوشته می‌شود خوانده می‌شوند، نه بعداً از
 * روی فایل: ردیف `media` باید ابعاد را بداند تا فرانت بتواند جای تصویر
 * را پیش از بارگذاری رزرو کند و صفحه نپرد.
 *
 * @see docs/SPEC.md بخش ۴
 */
final readonly class StoredImage
{
    public function __construct(
        /** مسیر نسبی روی دیسک `media`. */
        public string $path,
        public int $width,
        public int $height,
        public int $sizeBytes,
    ) {}
}

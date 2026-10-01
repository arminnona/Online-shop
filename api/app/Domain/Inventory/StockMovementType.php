<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * نوع حرکت موجودی.
 *
 * هر عضو این enum یک **رویداد واقعی انبار** است، نه یک دکمه در پنل. دو
 * رویدادی که اثر یکسانی روی عدد موجودی دارند (مثل اصلاح افزایشی و
 * ورود) جدا می‌مانند، چون گزارش «ارزش خرید» باید ورود واقعی را از
 * تصحیح شمارش تفکیک کند.
 *
 * @see docs/SPEC.md بخش ۹
 */
enum StockMovementType: string
{
    /** ورود با رسید؛ موجودی زیاد می‌شود. */
    case Receipt = 'receipt';

    /** رزرو هنگام ثبت سفارش؛ موجودی ثابت، آزاد کم می‌شود. */
    case Reserve = 'reserve';

    /** آزادسازی رزرو با لغو سفارش. */
    case Release = 'release';

    /** خروج واقعی کالا؛ رزرو به خروج تبدیل می‌شود. */
    case Ship = 'ship';

    /** مرجوعی؛ کالا به دسته همان مالک برمی‌گردد. */
    case ReturnIn = 'return_in';

    /** اصلاح شمارش؛ دلیل اجباری است. */
    case Adjust = 'adjust';

    /** انتقال مالکیت بین شرکا (فاز ۲). */
    case Transfer = 'transfer';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'ورود',
            self::Reserve => 'رزرو',
            self::Release => 'آزادسازی',
            self::Ship => 'خروج با فروش',
            self::ReturnIn => 'مرجوعی',
            self::Adjust => 'اصلاح',
            self::Transfer => 'انتقال مالکیت',
        };
    }

    /**
     * این حرکت `qty_on_hand` را عوض می‌کند.
     *
     * رزرو و آزادسازی کالا را از انبار بیرون نمی‌برند؛ فقط آن را برای
     * یک سفارش کنار می‌گذارند. قاطی کردن این دو، موجودی انبار را با
     * موجودی قابل فروش یکی می‌کند و همان جایی است که شمارش فیزیکی با
     * سیستم اختلاف پیدا می‌کند.
     */
    public function movesOnHand(): bool
    {
        return match ($this) {
            self::Reserve, self::Release => false,
            default => true,
        };
    }

    /**
     * این حرکت `qty_reserved` را عوض می‌کند.
     *
     * **خروج با فروش هر دو ستون را عوض می‌کند** و این تنها حالت است:
     * کالایی که برای سفارشی کنار گذاشته شده بود، از انبار بیرون رفت.
     * پس هم موجودی کم می‌شود و هم رزرو آزاد.
     *
     * نوشتنش به‌صورت دو حرکت جدا (آزادسازی + خروج) هم ممکن بود، ولی
     * «آزادسازی» در گزارش معنای «سفارش لغو شد» دارد و این دقیقاً
     * برعکسش است.
     */
    public function movesReserved(): bool
    {
        return match ($this) {
            self::Reserve, self::Release, self::Ship => true,
            default => false,
        };
    }

    /** دلیل، هنگام ثبت اجباری است. */
    public function needsReason(): bool
    {
        return match ($this) {
            self::Adjust, self::Transfer => true,
            default => false,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * وضعیت یک ردیف اعتبار.
 *
 * اعتبار خرید **در لحظه ثبت سفارش** ساخته می‌شود ولی قابل استفاده
 * نیست: تا کالا تحویل نشده و پولش نیامده، سودی که اعتبار از آن کم شده
 * قطعی نیست.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
enum CreditStatus: string
{
    /** ثبت شده، ولی قابل خرج کردن نیست. */
    case Pending = 'pending';

    /** سفارش «بسته‌شده» شد: تحویل + تسویه کامل. */
    case Available = 'available';

    /** لغو سفارش، یا مرجوعی (به نسبت). */
    case Reversed = 'reversed';

    /** تاریخ انقضا گذشت و خرج نشد. */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار',
            self::Available => 'قابل استفاده',
            self::Reversed => 'برگشت‌خورده',
            self::Expired => 'منقضی',
        };
    }

    /** این ردیف در مانده قابل خرج شمرده می‌شود. */
    public function isSpendable(): bool
    {
        return $this === self::Available;
    }
}

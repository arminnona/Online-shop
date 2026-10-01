<?php

declare(strict_types=1);

namespace App\Domain\Payments;

/**
 * روش‌های پرداخت.
 *
 * درگاه آنلاین فاز ۳ است و به‌عنوان یک عضو تازه با همین ساختار اضافه
 * می‌شود؛ برای همین هیچ‌جای کد `match` بدون شاخه پیش‌فرض روی این enum
 * نمی‌نویسیم که افزودنش بی‌صدا از قلم بیفتد.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
enum PaymentMethod: string
{
    /** آپلود فیش بانکی. */
    case Receipt = 'receipt';

    /** کارت‌به‌کارت؛ چهار رقم آخر کارت اجباری است. */
    case CardTransfer = 'card_transfer';

    /** چک؛ وضعیت دوم دارد و تا پاس نشود پول نرسیده است. */
    case Cheque = 'cheque';

    /** از کیف اعتبار مشتری (فاز ۲). */
    case Credit = 'credit';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'فیش بانکی',
            self::CardTransfer => 'کارت‌به‌کارت',
            self::Cheque => 'چک',
            self::Credit => 'اعتبار',
        };
    }

    /**
     * مشتری خودش می‌تواند این روش را ثبت کند.
     *
     * اعتبار از پنل مشتری ثبت نمی‌شود چون مصرف اعتبار فاز ۲ است و
     * قاعده‌هایش (ترتیب مصرف، انقضا) هنوز اجرا نشده‌اند.
     */
    public function isCustomerFacing(): bool
    {
        return $this !== self::Credit;
    }

    /** این روش سند تصویری می‌خواهد. */
    public function needsDocument(): bool
    {
        return $this === self::Receipt || $this === self::Cheque;
    }
}

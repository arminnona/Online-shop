<?php

declare(strict_types=1);

namespace App\Domain\Payments;

/**
 * وضعیت یک چک — جدا از وضعیت بررسی پرداخت.
 *
 * «تأیید پرداخت» یعنی حسابدار چک را دیده و پذیرفته؛ «پاس شدن» یعنی پول
 * رسیده. قاطی کردنشان یعنی سفارشی که چکش هنوز نقد نشده، تسویه‌شده
 * حساب شود.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
enum ChequeStatus: string
{
    case Received = 'received';

    case Deposited = 'deposited';

    case Cleared = 'cleared';

    case Bounced = 'bounced';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'دریافت‌شده',
            self::Deposited => 'به بانک رفته',
            self::Cleared => 'پاس‌شده',
            self::Bounced => 'برگشتی',
        };
    }

    /** پول این چک رسیده است. */
    public function hasCleared(): bool
    {
        return $this === self::Cleared;
    }

    /**
     * این چک هنوز نقد نشده و روی سفارش هشدار می‌گذارد.
     *
     * برگشتی هم «نقد نشده» است: SPEC بخش ۱۴ برایش برچسب هشدار جدا
     * می‌خواهد، ولی هر دو جلوی تسویه‌شده شمردن سفارش را می‌گیرند.
     */
    public function isUncleared(): bool
    {
        return $this !== self::Cleared;
    }

    /**
     * گذارهای مجاز.
     *
     * چک پاس‌شده برنمی‌گردد و برگشتی دوباره پاس نمی‌شود: هر دو رویداد
     * بانکی‌اند و اصلاحشان با یک پرداخت تازه انجام می‌شود، نه با عقب
     * بردن وضعیت.
     *
     * @return list<self>
     */
    public function nextStatuses(): array
    {
        return match ($this) {
            self::Received => [self::Deposited, self::Bounced],
            self::Deposited => [self::Cleared, self::Bounced],
            self::Cleared, self::Bounced => [],
        };
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->nextStatuses(), true);
    }
}

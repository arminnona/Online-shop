<?php

declare(strict_types=1);

namespace App\Domain\Payments;

/**
 * وضعیت بررسی یک پرداخت.
 *
 * فقط `Approved` در مبلغ پرداخت‌شده سفارش شمرده می‌شود: فیشی که هنوز
 * دیده نشده، پول نیست.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
enum PaymentStatus: string
{
    case Pending = 'pending';

    case Approved = 'approved';

    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار بررسی',
            self::Approved => 'تأییدشده',
            self::Rejected => 'ردشده',
        };
    }

    public function countsAsPaid(): bool
    {
        return $this === self::Approved;
    }
}

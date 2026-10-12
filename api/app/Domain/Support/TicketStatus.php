<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * وضعیت تیکت — از دید «توپ در زمین چه کسی است».
 */
enum TicketStatus: string
{
    /** مشتری نوشته و منتظر پاسخ ماست. */
    case AwaitingStaff = 'awaiting_staff';

    /** ما پاسخ داده‌ایم و منتظر مشتری هستیم. */
    case AwaitingCustomer = 'awaiting_customer';

    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingStaff => 'در انتظار پاسخ پشتیبانی',
            self::AwaitingCustomer => 'پاسخ داده شد',
            self::Closed => 'بسته‌شده',
        };
    }

    public function isOpen(): bool
    {
        return $this !== self::Closed;
    }
}

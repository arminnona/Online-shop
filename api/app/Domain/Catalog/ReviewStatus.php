<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

/**
 * وضعیت تأیید نظر مشتری روی محصول.
 */
enum ReviewStatus: string
{
    /** تازه ثبت شده؛ در فروشگاه دیده نمی‌شود. */
    case Pending = 'pending';

    /** ادمین تأیید کرده؛ در صفحه محصول دیده می‌شود. */
    case Approved = 'approved';

    /** ادمین رد کرده. */
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'در انتظار تأیید',
            self::Approved => 'تأییدشده',
            self::Rejected => 'ردشده',
        };
    }
}

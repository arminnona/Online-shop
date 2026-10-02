<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * یک پرداخت از بدهی «اعتبار جذب‌نشده» یک مالک از کجا آمد.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
enum CreditAbsorptionSource: string
{
    /** از سود یک ردیف سفارش بعدی کم شد (جذب واقعی). */
    case Absorption = 'absorption';

    /** اعتبار دستی پشتش منقضی شد و دیگر لازم نیست پرداخت شود. */
    case ExpiryWriteOff = 'expiry_write_off';

    public function label(): string
    {
        return match ($this) {
            self::Absorption => 'جذب از فروش',
            self::ExpiryWriteOff => 'بخشش به دلیل انقضا',
        };
    }
}

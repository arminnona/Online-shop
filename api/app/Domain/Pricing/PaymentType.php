<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

/**
 * نوع قیمت: نقدی یا چکی.
 *
 * هر کالا و پکیج دو قیمت دارد و هر ردیف قیمتی (`price_rows`) و هر ردیف
 * سفارش (`order_lines.price_type`) یکی از این دو را دارد.
 *
 * این «نوع قیمت» است، نه «روش پرداخت» (`Payments\PaymentMethod`): روش
 * پرداخت می‌گوید پول با چه ابزاری آمد (کارت، حواله، چک)، ولی اینجا
 * می‌گوید سفارش با کدام قیمت حساب شد. سفارش چکی ممکن است بخشی‌اش با
 * کارت پرداخت شود و همچنان با قیمت چکی حساب شده باشد.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۶ و ۷
 */
enum PaymentType: string
{
    /** قیمت نقدی؛ جشنواره فقط روی همین نوع اعمال می‌شود. */
    case Cash = 'cash';

    /** قیمت چکی؛ ردیف‌هایش `max_cheque_days` دارند. */
    case Cheque = 'cheque';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'نقدی',
            self::Cheque => 'چکی',
        };
    }
}

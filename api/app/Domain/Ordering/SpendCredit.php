<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Support\ErrorCode;
use App\Support\Fa;
use Illuminate\Support\Facades\DB;

/**
 * خرج اعتبار مشتری برای پرداخت یک سفارش.
 *
 * یک ردیف **منفی** با `source = spend` در دفتر اعتبار ثبت می‌شود.
 * هیچ هزینه دوباره‌ای ندارد: هزینه‌اش همان لحظه کسب از سود شریک اصلی
 * کم شده بود (`LineAccounting`، ACCOUNTING بخش ۶)؛ اینجا فقط مانده
 * **قابل خرج** مشتری کم می‌شود.
 *
 * **کدام ردیف دقیقاً خرج شد ثبت نمی‌شود** — نه چون بی‌اهمیت است، بلکه
 * چون از تاریخچه همیشه بازسازی‌کردنی است: اعتبار «در انتظار منقضی
 * شدن» با همین ترتیب (زودتر منقضی، بعد قدیمی‌تر) از جمع ردیف‌های کسب
 * و خرج محاسبه می‌شود (`CreditExpiry`)، درست مثل اینکه موجودی انبار از
 * جمع حرکت‌ها درمی‌آید و نه از یک ستون جدا.
 *
 * **مانده با قفل روی خود مشتری بررسی می‌شود**، نه با قفل روی ردیف‌های
 * دفتر: دو پرداخت هم‌زمان از یک مشتری نباید هر دو مانده یکسان را
 * بخوانند و با هم بیشتر از مانده واقعی خرج کنند.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — docs/SPEC.md بخش ۱۴ و ۱۵
 */
final class SpendCredit
{
    public function __invoke(
        Customer $customer,
        Order $order,
        int $amountRial,
        ?int $userId = null,
    ): CreditEntry {
        if ($amountRial <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مبلغ پرداخت از اعتبار باید بیشتر از صفر باشد.',
            );
        }

        return DB::transaction(function () use ($customer, $order, $amountRial, $userId): CreditEntry {
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $available = (int) $locked->creditEntries()
                ->where('status', CreditStatus::Available)
                ->sum('amount_rial');

            if ($amountRial > $available) {
                throw ApiException::conflict(
                    sprintf('اعتبار کافی نیست؛ %s قابل استفاده است.', Fa::toman($available)),
                    ErrorCode::CREDIT_INSUFFICIENT,
                    ['available_rial' => $available],
                );
            }

            // از مبلغ بدهی سفارش بیشتر خرج نمی‌شود: اعتبار پرداخت است،
            // نه هدیه، و این سامانه مکانیزم پس‌دادن مانده را ندارد.
            // فیش‌های در انتظار بررسی هم از بدهی کم می‌شوند.
            $outstanding = $order->payableRial();

            if ($amountRial > $outstanding) {
                throw ApiException::unprocessable(
                    ErrorCode::PAYMENT_AMOUNT_MISMATCH,
                    sprintf(
                        'مبلغ از بدهی سفارش (%s) بیشتر است.',
                        Fa::toman($outstanding),
                    ),
                );
            }

            return CreditEntry::query()->create([
                'customer_id' => $locked->id,
                'order_id' => $order->id,
                'order_line_id' => null,
                'source' => CreditSource::Spend,
                'status' => CreditStatus::Available,
                'amount_rial' => -$amountRial,
                'created_by' => $userId,
            ]);
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\PointsEntry;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * یک ردیف به دفتر امتیاز اضافه می‌کند و سطح مشتری را دوباره می‌سازد.
 *
 * **idempotent با کلید:** رویدادی که دوباره برسد (تسویه‌ی دوباره‌ی یک
 * سفارش، اجرای مکرر جریمه‌ی روزانه) ردیف دوم نمی‌سازد و همان ردیف
 * اول برمی‌گردد. کلید یکتا در دیتابیس است، ولی چون مشتری قفل می‌شود
 * اجرای هم‌زمان هم به خطای یکتایی نمی‌خورد. کلید مال **یک مشتری**
 * است؛ همان کلید برای مشتری دیگر خطاست، نه ردیف تازه.
 *
 * ردیف و محاسبه‌ی سطح در **یک** تراکنش‌اند: سطح هیچ‌وقت از مانده‌ای
 * که هنوز ثبت نشده یا ثبتش برگشته می‌آید.
 *
 * @see docs/LOYALTY_PLAN.md
 */
final readonly class RecordPoints
{
    public function __construct(private RecomputeLevel $recomputeLevel) {}

    /**
     * @param  int  $points  علامت‌دار؛ علامت باید با نوع بخواند (CHECK دیتابیس)
     * @param  string|null  $idempotencyKey  بدون کلید، هر فراخوانی ردیف تازه می‌سازد
     *
     * @throws ApiException
     */
    public function __invoke(
        Customer $customer,
        int $points,
        PointsType $type,
        ?string $idempotencyKey = null,
        ?int $orderId = null,
        ?int $paymentId = null,
        ?string $reason = null,
        ?int $userId = null,
    ): PointsEntry {
        if ($points === 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مقدار امتیاز نمی‌تواند صفر باشد.',
            );
        }

        $signOk = match ($type) {
            PointsType::Purchase, PointsType::PenaltyReversal => $points > 0,
            PointsType::Return, PointsType::Penalty => $points < 0,
            PointsType::Manual => true,
        };

        if (! $signOk) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'علامت امتیاز با نوع ردیف نمی‌خواند.',
            );
        }

        return DB::transaction(function () use (
            $customer, $points, $type, $idempotencyKey, $orderId, $paymentId, $reason, $userId,
        ): PointsEntry {
            // قفل ردیف مشتری: هم‌زمانیِ دو ردیف برای یک مشتری پشت هم می‌نشیند.
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = PointsEntry::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing !== null) {
                    if ($existing->customer_id !== $customer->id) {
                        throw ApiException::conflict(
                            'این کلید یکتا برای مشتری دیگری استفاده شده است.',
                            ErrorCode::IDEMPOTENCY_KEY_REUSED,
                        );
                    }

                    return $existing;
                }
            }

            $entry = PointsEntry::query()->create([
                'customer_id' => $customer->id,
                'points' => $points,
                'type' => $type,
                'order_id' => $orderId,
                'payment_id' => $paymentId,
                'reason' => $reason,
                'user_id' => $userId,
                'idempotency_key' => $idempotencyKey,
            ]);

            ($this->recomputeLevel)($customer);

            return $entry;
        });
    }
}

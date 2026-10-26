<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Exceptions\ApiException;
use App\Models\Owner;
use App\Models\Settlement;
use App\Support\ErrorCode;
use App\Support\Fa;
use Illuminate\Support\Facades\DB;

/**
 * تسویه با شریک — فقط-درج (SPEC بخش ۱۸: «شرکا و تسویه‌ها»).
 *
 * مانده طلب شریک هیچ‌جا ذخیره نمی‌شود؛ `OwnerBalance::of()` همیشه از
 * جمع `order_line_owner_shares.final_profit_rial` منهای جمع همین
 * جدول حساب می‌شود.
 *
 * **قواعد:**
 *
 *   • مبلغ **مثبت** است و از مانده طلب فعلی شریک بیشتر نمی‌شود (بیش از
 *     طلب پرداخت نمی‌کنیم). اصلاحِ تسویه‌ای که اشتباه ثبت شد، با ردیف
 *     منفی نیست؛ ردیف‌ها فقط-درج‌اند و اصلاح از مسیر دستی/حسابداری است.
 *   • **ردیف شریک قفل می‌شود** تا دو تسویه هم‌زمان مانده یکسان را
 *     نخوانند و با هم از طلب بیشتر ندهند.
 *   • **کلید یکتا (اختیاری):** با همان کلید، ثبت دوباره همان تسویه
 *     قبلی را برمی‌گرداند و دومی نمی‌سازد (دو بار کلیک، تلاش مجدد
 *     شبکه). تشخیص تسویه تازه از تکراری با `wasRecentlyCreated` روی
 *     خروجی است.
 */
final class RecordSettlement
{
    public function __invoke(
        Owner $owner,
        int $amountRial,
        ?string $method,
        ?string $reference,
        ?string $reason,
        ?int $userId = null,
        ?string $idempotencyKey = null,
    ): Settlement {
        if ($amountRial <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مبلغ تسویه باید بیشتر از صفر باشد.',
                ['amount_rial' => ['مبلغ تسویه باید بیشتر از صفر باشد.']],
            );
        }

        $idempotencyKey = $idempotencyKey === null || trim($idempotencyKey) === '' ? null : trim($idempotencyKey);

        return DB::transaction(function () use ($owner, $amountRial, $method, $reference, $reason, $userId, $idempotencyKey): Settlement {
            Owner::query()->whereKey($owner->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = Settlement::query()
                    ->where('owner_id', $owner->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    // همان درخواست دوباره آمده؛ تسویه قبلی را برگردان.
                    return $existing;
                }
            }

            $balance = OwnerBalance::of($owner->id)['balance_rial'];

            if ($amountRial > $balance) {
                throw ApiException::conflict(
                    sprintf('مبلغ تسویه از مانده طلب شریک (%s) بیشتر است.', Fa::toman(max(0, $balance))),
                    ErrorCode::CONFLICT,
                    ['balance_rial' => $balance],
                );
            }

            return Settlement::query()->create([
                'owner_id' => $owner->id,
                'amount_rial' => $amountRial,
                'method' => $method,
                'reference' => $reference,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'created_by' => $userId,
            ]);
        });
    }
}

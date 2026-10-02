<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Exceptions\ApiException;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\UnabsorbedCreditCharge;
use App\Support\ErrorCode;
use App\Support\Money;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * اعتبار دستی — ادمین مبلغی به مشتری می‌دهد که پشت هیچ خریدی نیست.
 *
 * **بلافاصله قابل خرج است،** نه در انتظار: اعتبار خرید تا تحویل و
 * تسویه سفارش صبر می‌کند چون سودش قطعی نیست (ACCOUNTING §۶)، ولی اینجا
 * خود ادمین همان لحظه تصمیم را گرفته — چیزی برای صبر کردن نیست.
 *
 * **هزینه‌اش به حساب «اعتبار جذب‌نشده» شرکای اصلی فعال می‌رود،** به
 * نسبت همان درصد سهمی که کارمزد و استخر اعتبار را هم تقسیم می‌کند
 * (`core_share_bp`) — جای دومی برای «سهم هر شریک» ساخته نشد. هیچ فروشی
 * پشت این هزینه نیست، پس به سود هیچ ردیفی وصل نمی‌شود؛ `AbsorbCredit`
 * در فروش‌های بعدی کم‌کم از سود همین شرکا پسش می‌گیرد.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class GrantManualCredit
{
    /**
     * @return array{entry: CreditEntry, charges: list<UnabsorbedCreditCharge>}
     */
    public function __invoke(
        Customer $customer,
        int $amountRial,
        string $reason,
        ?DateTimeInterface $expiresAt = null,
        ?int $userId = null,
    ): array {
        if ($amountRial <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مبلغ اعتبار دستی باید بیشتر از صفر باشد.',
            );
        }

        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای اعتبار دستی دلیل اجباری است.',
                ['reason' => ['دلیل را بنویسید.']],
            );
        }

        return DB::transaction(function () use ($customer, $amountRial, $reason, $expiresAt, $userId): array {
            $entry = CreditEntry::query()->create([
                'customer_id' => $customer->id,
                'source' => CreditSource::Manual,
                'status' => CreditStatus::Available,
                'amount_rial' => $amountRial,
                'reason' => $reason,
                'expires_at' => $expiresAt,
                'created_by' => $userId,
            ]);

            $coreOwners = Owner::query()
                ->where('type', OwnerType::Core)
                ->where('is_active', true)
                ->orderBy('sort')
                ->orderBy('id')
                ->get();

            $charges = $this->chargeCoreOwners($entry, $coreOwners, $amountRial);

            return ['entry' => $entry, 'charges' => $charges];
        });
    }

    /**
     * @param  Collection<int, Owner>  $coreOwners
     * @return list<UnabsorbedCreditCharge>
     */
    private function chargeCoreOwners(
        CreditEntry $entry,
        Collection $coreOwners,
        int $amountRial,
    ): array {
        if ($coreOwners->isEmpty()) {
            // هیچ شریک اصلی فعالی نیست که هزینه را به او بسپاریم؛ فروشگاه
            // خودش هزینه را می‌پذیرد و هیچ بدهی‌ای ثبت نمی‌شود — همان
            // رفتار «کارمزد بدون شریک اصلی» در LineAccounting.
            return [];
        }

        $weights = $coreOwners->map(fn (Owner $owner): int => $owner->core_share_bp)->all();

        if (array_sum($weights) === 0) {
            $weights = array_fill(0, count($weights), 1);
        }

        $shares = Money::split($amountRial, $weights);

        $charges = [];

        foreach ($coreOwners->values() as $index => $owner) {
            if ($shares[$index] <= 0) {
                continue;
            }

            $charges[] = UnabsorbedCreditCharge::query()->create([
                'owner_id' => $owner->id,
                'credit_entry_id' => $entry->id,
                'amount_rial' => $shares[$index],
                'created_at' => now(),
            ]);
        }

        return $charges;
    }
}

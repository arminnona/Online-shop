<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Models\LoyaltyLevel;
use Illuminate\Support\Facades\DB;

/**
 * تنظیم دستیِ سطح، قفل و override سقف چک یک مشتری.
 *
 * - **سطح دستیِ تازه** (متفاوت از سطح فعلی) مشتری را قفل می‌کند، مگر
 *   `level_locked` صریحاً فرستاده شود: وگرنه اولین ردیف امتیاز بعدی
 *   تصمیم ادمین را بی‌صدا پس می‌زد.
 * - **برداشتن قفل** سطح را فوراً از امتیاز دوباره می‌سازد.
 * - `cheque_limit_override_rial` مستقل از سطح است؛ `null` یعنی برداشتن.
 *
 * تغییرها با activity log خودکار مدل ثبت می‌شوند (کاربر درخواست‌کننده
 * به‌عنوان عامل).
 *
 * @see docs/LOYALTY_PLAN.md
 */
final readonly class SetCustomerLoyalty
{
    public function __construct(private RecomputeLevel $recomputeLevel) {}

    /**
     * @param  array{level_id?: int, level_locked?: bool, cheque_limit_override_rial?: int|null}  $changes
     */
    public function __invoke(Customer $customer, array $changes): Customer
    {
        return DB::transaction(function () use ($customer, $changes): Customer {
            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if (array_key_exists('cheque_limit_override_rial', $changes)) {
                $customer->cheque_limit_override_rial = $changes['cheque_limit_override_rial'];
            }

            // فرم همیشه سطح فعلی را هم می‌فرستد؛ فقط سطحِ **تغییرکرده** قفل
            // می‌کند، وگرنه برداشتن قفل هیچ‌وقت ذخیره نمی‌شد.
            $levelChanged = false;

            if (array_key_exists('level_id', $changes)) {
                $level = LoyaltyLevel::query()->findOrFail($changes['level_id']);
                $levelChanged = $customer->level_id !== $level->id;
                $customer->level_id = $level->id;
            }

            // قفلِ صریح همیشه مقدم است؛ بدون آن، سطح دستیِ تازه قفل می‌کند.
            if (array_key_exists('level_locked', $changes)) {
                $customer->level_locked = $changes['level_locked'];
            } elseif ($levelChanged) {
                $customer->level_locked = true;
            }

            $unlocked = $customer->isDirty('level_locked') && ! $customer->level_locked;

            $customer->save();

            if ($unlocked) {
                ($this->recomputeLevel)($customer);
            }

            return $customer->fresh(['level']) ?? $customer;
        });
    }
}

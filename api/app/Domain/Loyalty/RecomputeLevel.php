<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Domain\Identity\Sms\SmsDeliveryException;
use App\Domain\Identity\Sms\SmsDriver;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * سطح مشتری را از مانده امتیازش دوباره می‌سازد.
 *
 * سطح = بالاترین سطحی که `min_points`اش از مانده بیشتر نباشد؛ مانده
 * منفی یا صفر سطح پایه است. **مشتری قفل‌شده (`level_locked`) دست
 * نمی‌خورد:** ادمین سطحش را دستی تعیین کرده و محاسبه‌ی خودکار نباید
 * رویش بنویسد.
 *
 * مشتری در تراکنش قفل می‌شود تا دو ردیف هم‌زمان، دو محاسبه‌ی هم‌زمان
 * با مانده‌ی ناقص نسازند. تغییر سطح با `saveQuietly` ذخیره و **یک**
 * ردیف activity log با مانده و سطح قبلی و بعدی ثبت می‌شود (log خودکار
 * مدل فقط `level_id` را می‌دید و دلیل را نه).
 *
 * پیامک فقط برای **ارتقا** می‌رود (نه تنزل) و **بعد از commit**: تراکنشی
 * که برگردد پیامکِ دروغ نمی‌گذارد. شکست پیامک دفتر را خراب نمی‌کند.
 * `$notify = false` برای محاسبه‌ی گروهی است (بعد از تعریف یا ویرایش سطح)،
 * تا تغییر یک آستانه همه را پیامک‌باران نکند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
final readonly class RecomputeLevel
{
    public function __construct(private SmsDriver $sms) {}

    /**
     * @return LoyaltyLevel سطح مشتری بعد از محاسبه
     */
    public function __invoke(Customer $customer, bool $notify = true): LoyaltyLevel
    {
        return DB::transaction(function () use ($customer, $notify): LoyaltyLevel {
            /** @var Customer $locked */
            $locked = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            $current = $locked->level_id !== null ? $locked->level : null;

            if ($locked->level_locked) {
                $this->sync($customer, $locked);

                return $current ?? LoyaltyLevel::base();
            }

            $balance = PointsBalance::of($locked);

            $target = LoyaltyLevel::query()
                ->where('min_points', '<=', $balance)
                ->orderByDesc('min_points')
                ->first() ?? LoyaltyLevel::base();

            if ($current?->id !== $target->id) {
                $locked->level_id = $target->id;
                $locked->saveQuietly();

                activity('customer')
                    ->performedOn($locked)
                    ->event('level_changed')
                    ->withProperties([
                        'balance' => $balance,
                        'old' => ['level_id' => $current?->id],
                        'attributes' => ['level_id' => $target->id],
                    ])
                    ->log('level_changed');

                if ($notify && ($current === null || $target->min_points > $current->min_points)) {
                    DB::afterCommit(fn () => $this->notifyUpgrade($locked, $target));
                }
            }

            $this->sync($customer, $locked);

            return $target;
        });
    }

    /** نمونه‌ی دست‌ِ صدازننده را با ردیف قفل‌شده هم‌خوان نگه می‌دارد. */
    private function sync(Customer $customer, Customer $locked): void
    {
        if ($customer !== $locked) {
            $customer->setRawAttributes($locked->getAttributes(), true);
            $customer->unsetRelation('level');
        }
    }

    /**
     * نقطه‌ی اتصال پیامک ارتقا. خطای ارسال فقط لاگ می‌شود.
     */
    private function notifyUpgrade(Customer $customer, LoyaltyLevel $level): void
    {
        try {
            $this->sms->send(
                $customer->user->mobile,
                "تبریک! سطح شما در فروشگاه به «{$level->name}» ارتقا یافت.",
            );
        } catch (SmsDeliveryException $e) {
            Log::warning('پیامک ارتقای سطح ارسال نشد.', [
                'customer_id' => $customer->id,
                'level_id' => $level->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}

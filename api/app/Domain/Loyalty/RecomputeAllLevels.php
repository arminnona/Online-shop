<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Models\Customer;

/**
 * سطح همه‌ی مشتری‌های قفل‌نشده را از امتیازشان دوباره می‌سازد.
 *
 * وقتی ادمین سطحی تعریف یا آستانه‌ی سطحی را عوض می‌کند، مشتری‌ای که
 * امتیازش همین حالا در آن سطح می‌نشیند باید همان لحظه به آن برود؛ وگرنه
 * تا اولین ردیف امتیازِ بعدیِ خودش (که شاید ماه‌ها نیاید) در سطح قدیمی
 * می‌ماند. مشتری قفل‌شده را `RecomputeLevel` خودش رد می‌کند.
 *
 * پیامک ارتقا نمی‌رود: تغییر یک آستانه نباید همه را پیامک‌باران کند.
 *
 * @see docs/LOYALTY_PLAN.md
 */
final readonly class RecomputeAllLevels
{
    public function __construct(private RecomputeLevel $recomputeLevel) {}

    /**
     * @return int تعداد مشتری‌هایی که سطحشان عوض شد
     */
    public function __invoke(): int
    {
        $changed = 0;

        Customer::query()
            ->where('level_locked', false)
            ->chunkById(500, function ($customers) use (&$changed): void {
                foreach ($customers as $customer) {
                    $before = $customer->level_id;

                    ($this->recomputeLevel)($customer, notify: false);

                    if ($customer->level_id !== $before) {
                        $changed++;
                    }
                }
            });

        return $changed;
    }
}

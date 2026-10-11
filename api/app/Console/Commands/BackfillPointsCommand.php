<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Loyalty\OrderPoints;
use App\Domain\Loyalty\RecomputeLevel;
use App\Domain\Ordering\OrderStage;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderLineReturn;
use Illuminate\Console\Command;

/**
 * امتیازدهی سفارش‌های تسویه‌شده‌ی پیش از راه‌افتادن امتیاز (backfill).
 *
 * همان قاعده و همان کلید امتیازدهی زنده (`OrderPoints`): سفارشی که
 * پیش‌تر امتیاز گرفته باشد دوباره نمی‌گیرد، پس اجرای مکرر و اجرا کنار
 * امتیازدهی زنده بی‌خطر است و دوبار نمی‌شمرد. مرجوعی‌ها هم مثل مسیر
 * زنده اعمال می‌شوند. در پایان سطح مشتری‌های تغییرکرده دوباره ساخته
 * می‌شود (مشتری قفل‌شده را `RecomputeLevel` خودش رد می‌کند).
 *
 * `--dry-run` فقط می‌شمارد و چیزی نمی‌نویسد.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۱ و ۴
 */
final class BackfillPointsCommand extends Command
{
    protected $signature = 'shop:backfill-points {--dry-run : فقط بشمار، چیزی ننویس}';

    protected $description = 'امتیاز خرید سفارش‌های تسویه‌شده‌ی قدیمی را (idempotent) ثبت می‌کند';

    public function handle(OrderPoints $orderPoints, RecomputeLevel $recomputeLevel): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $orders = 0;
        $purchases = 0;
        $returns = 0;
        $points = 0;

        /** @var array<int, true> $customers */
        $customers = [];

        Order::query()
            ->whereNotNull('profit_recognized_at')
            ->where('stage', '<>', OrderStage::Cancelled->value)
            ->chunkById(200, function ($chunk) use ($orderPoints, $dryRun, &$orders, &$purchases, &$returns, &$points, &$customers): void {
                foreach ($chunk as $order) {
                    $earned = $orderPoints->earn($order, $dryRun);

                    $returnIds = OrderLineReturn::query()
                        ->whereIn('order_line_id', $order->lines()->select('id'))
                        ->orderBy('id')
                        ->pluck('id');

                    $delta = 0;

                    // با `--dry-run` کسبِ ننوشته در دفتر نیست؛ مرجوعی فقط
                    // وقتی شمرده می‌شود که امتیاز واقعاً در دفتر باشد.
                    foreach ($returnIds as $returnId) {
                        $delta = $orderPoints->applyReturn($order, (int) $returnId, $dryRun);

                        // اولین مرجوعیِ مؤثر امتیاز را به مبلغ خالص می‌رساند؛
                        // بقیه اختلافی نمی‌بینند (و در dry-run چیزی نوشته نشده).
                        if ($delta !== 0) {
                            break;
                        }
                    }

                    if ($earned === 0 && $delta === 0) {
                        continue;
                    }

                    $orders++;
                    $purchases += $earned > 0 ? 1 : 0;
                    $returns += $delta < 0 ? 1 : 0;
                    $points += $earned + $delta;
                    $customers[$order->customer_id] = true;
                }
            });

        if (! $dryRun) {
            Customer::query()->whereIn('id', array_keys($customers))->each(
                fn (Customer $customer) => $recomputeLevel($customer),
            );
        }

        $this->info(sprintf(
            '%s: %d سفارش، %d ردیف خرید، %d ردیف مرجوعی، %d امتیاز خالص، %d مشتری',
            $dryRun ? 'آزمایشی (چیزی ثبت نشد)' : 'ثبت شد',
            $orders,
            $purchases,
            $returns,
            $points,
            count($customers),
        ));

        return self::SUCCESS;
    }
}

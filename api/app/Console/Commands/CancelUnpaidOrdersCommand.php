<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Models\Order;
use App\Support\Settings;
use Illuminate\Console\Command;
use Throwable;

/**
 * لغو خودکار سفارش‌های پرداخت‌نشده.
 *
 * فقط وقتی تنظیم `orders.auto_cancel_hours` بیشتر از صفر باشد (پیش‌فرض
 * خاموش، چون SPEC لغو خودکار را نمی‌خواهد). سفارشِ «در انتظار پرداخت» که
 * مهلت پرداختش به‌اضافه این مهلت اضافه گذشته و هیچ پرداخت تأییدشده یا
 * فیش در انتظاری ندارد، با همان مسیر لغو دستی (`AdvanceStage`) لغو
 * می‌شود: رزرو آزاد و اعتبار برمی‌گردد.
 */
final class CancelUnpaidOrdersCommand extends Command
{
    protected $signature = 'shop:cancel-unpaid-orders';

    protected $description = 'لغو خودکار سفارش‌های پرداخت‌نشده پس از مهلت پرداخت و مهلت اضافه';

    public function handle(Settings $settings, AdvanceStage $advance): int
    {
        $grace = $settings->int('orders.auto_cancel_hours');

        if ($grace <= 0) {
            $this->info('لغو خودکار خاموش است (orders.auto_cancel_hours = 0).');

            return self::SUCCESS;
        }

        $cutoff = now()->subHours($grace);
        $cancelled = 0;

        Order::query()
            ->where('stage', OrderStage::AwaitingPayment->value)
            ->whereNotNull('payment_due_at')
            ->where('payment_due_at', '<=', $cutoff)
            ->where('paid_rial', 0)
            ->whereDoesntHave('payments', fn ($query) => $query->whereIn('status', ['pending', 'approved']))
            ->orderBy('id')
            ->each(function (Order $order) use ($advance, $grace, &$cancelled): void {
                try {
                    $advance(
                        $order,
                        OrderStage::Cancelled,
                        sprintf('لغو خودکار: پرداخت تا %d ساعت پس از مهلت انجام نشد.', $grace),
                    );
                    $cancelled++;
                } catch (Throwable $exception) {
                    // سفارشی که همین لحظه تغییر کرده (مثلاً فیش ثبت شده) رد می‌شود.
                    report($exception);
                }
            });

        $this->info("سفارش لغوشده: {$cancelled}");

        return self::SUCCESS;
    }
}

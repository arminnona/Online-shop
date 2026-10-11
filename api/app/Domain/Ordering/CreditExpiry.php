<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Inventory\OwnerType;
use App\Models\CreditEntry;
use App\Models\CreditExpiryRefund;
use App\Models\Customer;
use App\Models\OrderLineOwnerShare;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * انقضای اعتبار — مانده مصرف‌نشده یک ردیف کسب‌شده که تاریخ انقضایش
 * گذشت، بخشیده می‌شود (ACCOUNTING §۶).
 *
 * **دو راه، بسته به اینکه ردیف دست‌خورده یا نه:**
 *
 *   • **هیچ‌وقت خرج نشده** (مانده = مبلغ اصلی): خودِ ردیف به وضعیت
 *     `expired` می‌رود — همان کاری که لغو سفارش با `reversed` می‌کند،
 *     چون هیچ ردیف دیگری به این ردیف اشاره نکرده و برداشتنش کامل از
 *     مانده قابل‌خرج، خودش دقیقاً مبلغ درستی را کم می‌کند.
 *
 *   • **بخشی خرج شده**: وضعیت ردیف اصلی دست نمی‌خورد — چون بخشی از
 *     مبلغش از قبل با یک ردیف «مصرف» جداگانه حساب شده و هر دوی آن‌ها
 *     هنوز در مانده قابل‌خرج شمرده می‌شوند. برداشتن وضعیتِ ردیف اصلی
 *     اینجا، کل مبلغش (حتی بخش خرج‌شده) را دوباره از مانده کم می‌کرد.
 *     به‌جایش یک ردیف **تازه و منفی** دقیقاً به اندازه باقیمانده ساخته
 *     می‌شود (`source = expire`) — دقیقاً مثل یک مصرف، با این تفاوت که
 *     گیرنده‌اش مشتری نیست، زمان است.
 *
 * مانده هر ردیف از `CreditLedger` می‌آید که کل دفتر این مشتری را به
 * ترتیب مصرف واقعی بازسازی می‌کند.
 *
 * **مانده بخشیده‌شده به مالک همان ردیف برمی‌گردد:** هزینه این اعتبار
 * از ابتدا از سود مالکِ همان ردیف سفارش کم شده بود
 * (`order_line_owner_shares.credit_cost_rial`)، چه مشتری خرجش بکند چه
 * نکند؛ حالا که بخشی بی‌مصرف منقضی شد، همان مبلغ — به همان نسبتی که
 * اول بین مالکان این ردیف تقسیم شده بود — به‌عنوان سود تازه
 * (`credit_expiry_refunds`) به حسابشان می‌نشیند.
 *
 * @see docs/ACCOUNTING.md بخش ۶
 */
final class CreditExpiry
{
    public function __construct(private readonly CreditLedger $ledger) {}

    /**
     * @return array{customers_processed: int, entries_expired: int, entries_written_off: int}
     */
    public function __invoke(?CarbonInterface $now = null): array
    {
        $now = $now ?? CarbonImmutable::now();

        $customerIds = CreditEntry::query()
            ->where('source', CreditSource::Purchase)
            ->where('status', CreditStatus::Available)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->distinct()
            ->pluck('customer_id');

        $expired = 0;
        $writtenOff = 0;

        foreach ($customerIds as $customerId) {
            // خطای یک مشتری نباید بقیه را از انقضا بیندازد.
            try {
                $counts = $this->processCustomer((int) $customerId, $now);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            $expired += $counts['expired'];
            $writtenOff += $counts['written_off'];
        }

        return [
            'customers_processed' => count($customerIds),
            'entries_expired' => $expired,
            'entries_written_off' => $writtenOff,
        ];
    }

    /**
     * @return array{expired: int, written_off: int}
     */
    private function processCustomer(int $customerId, CarbonInterface $now): array
    {
        return DB::transaction(function () use ($customerId, $now): array {
            $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->firstOrFail();

            $earnEntries = $customer->creditEntries()
                // رابطه `creditEntries` خودش `orderByDesc('id')` دارد
                // (برای فهرست دفتر اعتبار در پنل مشتری)؛ اینجا باید
                // پاک شود، وگرنه همان ترتیب روی ترتیب مصرف واقعی غالب
                // می‌شد و expires_at فقط تساوی‌شکن بی‌اثر می‌ماند.
                ->reorder()
                ->where('source', CreditSource::Purchase)
                ->where('status', CreditStatus::Available)
                // فقط ردیف‌های **مثبت**: ردیف منفیِ «خرید» دلتای مرجوعی
                // است، نه کسب اعتبار؛ اگر وارد این فهرست می‌شد، `take`
                // منفی می‌شد و مبلغ مصرف‌شده روی ردیف‌های بعدی از
                // واقعیت بیشتر حساب می‌شد.
                ->where('amount_rial', '>', 0)
                // ترتیب مصرف واقعی: زودتر منقضی اول، بعد قدیمی‌تر.
                ->orderByRaw('expires_at is null, expires_at asc')
                ->orderBy('id')
                ->get();

            // دلتای منفی مرجوعی هر ردیف سفارش، از مبلغ ردیف‌های مثبتِ
            // همان ردیف سفارش کم می‌شود (به ترتیب مصرف) تا مانده‌اش
            // دوبار از دفتر کم نشود.
            $negativeByLine = $customer->creditEntries()
                ->reorder()
                ->where('source', CreditSource::Purchase)
                ->where('status', CreditStatus::Available)
                ->where('amount_rial', '<', 0)
                ->whereNotNull('order_line_id')
                ->selectRaw('order_line_id, SUM(-amount_rial) AS total')
                ->groupBy('order_line_id')
                ->pluck('total', 'order_line_id')
                ->map(fn ($total): int => (int) $total)
                ->all();

            $netAmount = [];

            foreach ($earnEntries as $entry) {
                $absorbed = min($entry->amount_rial, $negativeByLine[$entry->order_line_id] ?? 0);

                if ($absorbed > 0) {
                    $negativeByLine[$entry->order_line_id] -= $absorbed;
                }

                $netAmount[$entry->id] = $entry->amount_rial - $absorbed;
            }

            // مصرف + مانده‌هایی که قبلاً بخشیده شده‌اند. بخشیده‌شده‌ها هم
            // «مصرف‌شده» حساب می‌شوند: همین است که اجرای دوباره روی یک
            // ردیف بخشی‌خرج‌شده، مانده‌ای (`left = 0`) پیدا نمی‌کند و
            // ردیف `expire` تازه نمی‌سازد — idempotent بودن انقضا.
            $spent = abs((int) $customer->creditEntries()
                ->whereIn('source', [CreditSource::Spend, CreditSource::Expire])
                ->where('status', CreditStatus::Available)
                ->sum('amount_rial'));

            // ردیف «بازگشت» (لغو سفارشی که اعتبار خرج کرده بود) مصرفِ
            // همان سفارش را خنثی می‌کند؛ بدون کم کردنش، اعتبار برگشته
            // هم «خرج‌شده» حساب می‌شد و ردیف‌ها زودتر از حق بخشیده می‌شدند.
            $refunded = (int) $customer->creditEntries()
                ->where('source', CreditSource::Refund)
                ->where('status', CreditStatus::Available)
                ->sum('amount_rial');

            $totalSpent = max(0, $spent - $refunded);

            $remaining = $this->ledger->remainingByEntry(
                $earnEntries->map(fn ($entry): array => [
                    'id' => $entry->id,
                    'amount_rial' => $netAmount[$entry->id],
                ])->all(),
                $totalSpent,
            );

            $expired = 0;
            $writtenOff = 0;

            foreach ($earnEntries as $entry) {
                if ($entry->expires_at === null || $entry->expires_at->isAfter($now)) {
                    continue;
                }

                $left = $remaining[$entry->id];

                if ($left === 0) {
                    // قبلاً کامل خرج یا بخشیده شده؛ چیزی برای بخشیدن نمانده.
                    continue;
                }

                if ($left === $entry->amount_rial) {
                    // هیچ‌وقت خرج نشده: خودش منقضی می‌شود.
                    $entry->update(['status' => CreditStatus::Expired]);
                    $expired++;
                } else {
                    // بخشی خرج شده: فقط باقیمانده با یک ردیف جدید بخشیده می‌شود.
                    CreditEntry::query()->create([
                        'customer_id' => $customer->id,
                        'source' => CreditSource::Expire,
                        'status' => CreditStatus::Available,
                        'amount_rial' => -$left,
                        'reason' => sprintf('انقضای مانده ردیف اعتبار #%d', $entry->id),
                    ]);
                    $writtenOff++;
                }

                $this->refundOwners($entry, $left);
            }

            return ['expired' => $expired, 'written_off' => $writtenOff];
        });
    }

    /**
     * مبلغ بخشیده‌شده را، به همان نسبتی که هزینه‌اش اول بین مالکان این
     * ردیف سفارش تقسیم شده بود، به سودشان برمی‌گرداند.
     */
    private function refundOwners(CreditEntry $entry, int $amountRial): void
    {
        if ($entry->order_line_id === null) {
            return;
        }

        $shares = OrderLineOwnerShare::query()
            ->where('order_line_id', $entry->order_line_id)
            ->where('owner_type', OwnerType::Core)
            ->where('credit_cost_rial', '>', 0)
            ->get();

        if ($shares->isEmpty()) {
            return;
        }

        $weights = $shares->map(fn (OrderLineOwnerShare $share): int => $share->credit_cost_rial)->all();
        $refunds = Money::split($amountRial, $weights);

        foreach ($shares as $index => $share) {
            if ($refunds[$index] <= 0) {
                continue;
            }

            CreditExpiryRefund::query()->create([
                'owner_id' => $share->owner_id,
                'credit_entry_id' => $entry->id,
                'order_line_owner_share_id' => $share->id,
                'amount_rial' => $refunds[$index],
                'created_at' => now(),
            ]);
        }
    }
}

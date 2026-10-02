<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\CreditEntry;
use App\Models\Customer;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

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
 * **اعتبار دستیِ منقضی‌شده، بدهی «جذب‌نشده» شریک اصلی را برنمی‌گرداند**
 * — نقص شناخته‌شده‌ای که در تصمیم ۱۵۸ مستند شده: اجرای درستش به یک
 * حساب «درآمد شرکت» نیاز دارد که هنوز وجود ندارد.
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
            ->whereIn('source', [CreditSource::Purchase, CreditSource::Manual])
            ->where('status', CreditStatus::Available)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now)
            ->distinct()
            ->pluck('customer_id');

        $expired = 0;
        $writtenOff = 0;

        foreach ($customerIds as $customerId) {
            $counts = $this->processCustomer((int) $customerId, $now);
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
                ->whereIn('source', [CreditSource::Purchase, CreditSource::Manual])
                ->where('status', CreditStatus::Available)
                // ترتیب مصرف واقعی: زودتر منقضی اول، بعد قدیمی‌تر.
                ->orderByRaw('expires_at is null, expires_at asc')
                ->orderBy('id')
                ->get();

            $totalSpent = abs((int) $customer->creditEntries()
                ->where('source', CreditSource::Spend)
                ->where('status', CreditStatus::Available)
                ->sum('amount_rial'));

            $remaining = $this->ledger->remainingByEntry(
                $earnEntries->map(fn ($entry): array => [
                    'id' => $entry->id,
                    'amount_rial' => $entry->amount_rial,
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
                    // قبلاً کامل خرج شده؛ چیزی برای بخشیدن نمانده.
                    continue;
                }

                if ($left === $entry->amount_rial) {
                    // هیچ‌وقت خرج نشده: خودش منقضی می‌شود.
                    $entry->update(['status' => CreditStatus::Expired]);
                    $expired++;

                    continue;
                }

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

            return ['expired' => $expired, 'written_off' => $writtenOff];
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Models\PriceRow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * ذخیره پله‌های قیمتی یک کالا برای یک گروه، با ثبت تاریخچه.
 *
 * فهرستی که می‌رسد **کل** پله‌های آن گروه است، نه تغییرات: ردیفی که
 * نیامده، حذف شده. این‌طوری فرم ادمین حالت «سه ردیف دارم» را می‌فرستد و
 * لازم نیست خودش بفهمد کدام ردیف تازه و کدام حذف‌شده است.
 *
 * قیمت نقدی و چکی هر کدام فهرست خودش را دارد: ذخیره پله‌های نقدی یک
 * گروه هیچ‌وقت ردیف چکی همان گروه را نمی‌خواند و حذف نمی‌کند، و برعکس.
 * (فهرست چکی با `PaymentType::Cheque` می‌آید و هر ردیفش `max_cheque_days`
 * دارد.)
 *
 * همه در یک تراکنش: اگر ثبت تاریخچه بخورد، قیمت هم عوض نمی‌شود. قیمتی
 * که تاریخچه ندارد بعداً قابل توضیح نیست.
 *
 * @see docs/SPEC.md بخش ۶
 */
final class SavePriceRows
{
    /**
     * @param  Model  $item  محصول یا پکیج
     * @param  list<array{min_qty: int, price_rial: int, max_cheque_days?: int|null}>  $rows
     */
    public function save(
        Model $item,
        int $groupId,
        array $rows,
        PaymentType $paymentType = PaymentType::Cash,
    ): void {
        DB::transaction(function () use ($item, $groupId, $rows, $paymentType): void {
            $isCheque = $paymentType === PaymentType::Cheque;

            /** @var array<int, PriceRow> $existing */
            $existing = $item->priceRows() // @phpstan-ignore method.notFound
                ->where('group_id', $groupId)
                ->where('payment_type', $paymentType->value)
                ->get()
                ->keyBy('min_qty')
                ->all();

            $keptQuantities = [];

            foreach ($rows as $row) {
                $minQty = $row['min_qty'];
                $keptQuantities[] = $minQty;
                $days = $isCheque ? ($row['max_cheque_days'] ?? null) : null;

                $current = $existing[$minQty] ?? null;

                if ($current === null) {
                    $item->priceRows()->create([ // @phpstan-ignore method.notFound
                        'group_id' => $groupId,
                        'payment_type' => $paymentType,
                        'min_qty' => $minQty,
                        'price_rial' => $row['price_rial'],
                        'max_cheque_days' => $days,
                    ]);

                    $this->record($item, $groupId, $minQty, null, $row['price_rial'], $paymentType);

                    continue;
                }

                // قیمتی که عوض نشده، ردیف تاریخچه نمی‌سازد.
                if ($current->price_rial === $row['price_rial']) {
                    // فقط مدت چک عوض شده: ردیف به‌روز می‌شود ولی قیمت
                    // تغییری نکرده که تاریخچه‌اش ردیف بگیرد.
                    if ($current->max_cheque_days !== $days) {
                        $current->update(['max_cheque_days' => $days]);
                    }

                    continue;
                }

                $old = $current->price_rial;
                $current->update(['price_rial' => $row['price_rial'], 'max_cheque_days' => $days]);

                $this->record($item, $groupId, $minQty, $old, $row['price_rial'], $paymentType);
            }

            foreach ($existing as $minQty => $row) {
                if (in_array($minQty, $keptQuantities, true)) {
                    continue;
                }

                $this->record($item, $groupId, (int) $minQty, $row->price_rial, null, $paymentType);

                $row->delete();
            }
        });
    }

    /**
     * تغییر قیمت **پایه** خود کالا.
     *
     * قیمت پایه ستون روی کالاست و ردیف جدول قیمت نیست، ولی تاریخچه‌اش
     * باید در همان جدول بیاید — وگرنه نمودار قیمت یک کالا شکاف داشت.
     */
    public function recordBaseChange(Model $item, int $oldPriceRial, int $newPriceRial): void
    {
        if ($oldPriceRial === $newPriceRial) {
            return;
        }

        $this->record($item, null, null, $oldPriceRial, $newPriceRial);
    }

    /**
     * تغییر قیمت پایه **چکی** کالا؛ مثل قیمت پایه نقدی، بدون گروه.
     *
     * قیمت قبلی یا جدید می‌تواند خالی باشد (قیمت چکی گذاشته یا برداشته
     * شده)، و تاریخچه همان را نشان می‌دهد. مدت چک تاریخچه ندارد؛ خودِ
     * مدل در activity log آن را ثبت می‌کند.
     */
    public function recordChequeBaseChange(Model $item, ?int $oldPriceRial, ?int $newPriceRial): void
    {
        if ($oldPriceRial === $newPriceRial) {
            return;
        }

        $this->record($item, null, null, $oldPriceRial, $newPriceRial, PaymentType::Cheque);
    }

    /** ردیف اولِ تاریخچه برای کالای تازه‌ساخته (قیمت قبلی ندارد). */
    public function recordInitialBase(Model $item, int $priceRial): void
    {
        $this->record($item, null, null, null, $priceRial);
    }

    private function record(
        Model $item,
        ?int $groupId,
        ?int $minQty,
        ?int $oldPriceRial,
        ?int $newPriceRial,
        PaymentType $paymentType = PaymentType::Cash,
    ): void {
        // از طریق رابطه، تا کلیدهای چندریختی خودکار پر شوند و لازم
        // نباشد `priceable_type` در `fillable` باز بماند.
        $item->priceChanges()->create([ // @phpstan-ignore method.notFound
            'group_id' => $groupId,
            'payment_type' => $paymentType,
            'min_qty' => $minQty,
            'old_price_rial' => $oldPriceRial,
            'new_price_rial' => $newPriceRial,
            'user_id' => Auth::id(),
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Models\Package;
use App\Models\PackageItem;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * سهم هر جزء پکیج از مبلغ یک ردیف سفارش.
 *
 * ۱. **وزن هر جزء:**
 *    • خودکار: `basePrice(component) × qty`
 *    • دستی: سهم تعیین‌شده برای آن جزء
 * ۲. `lineGross` به نسبت وزن‌ها و با روش بزرگ‌ترین باقیمانده تقسیم می‌شود.
 * ۳. سهم هر جزء بین واحدهایش (`qty × تعداد پکیج`) و باز با همان روش
 *    تقسیم می‌شود.
 *
 * برای محصول تکی همین قانون با یک جزء اجرا می‌شود.
 *
 * @see docs/ACCOUNTING.md بخش ۳
 */
final class PackageShares
{
    /**
     * @param  int  $lineGrossRial  مبلغ کل ردیف، شامل مالیات
     * @param  int  $packageQty  تعداد پکیج در آن ردیف
     * @return list<array{
     *     product_id: int,
     *     qty: int,
     *     gross_rial: int,
     *     per_unit_rial: list<int>,
     *     is_tax_exempt: bool,
     *     net_rial: int,
     *     vat_rial: int
     * }>
     */
    public function split(Package $package, int $lineGrossRial, int $packageQty, int $vatRateBp): array
    {
        $package->loadMissing('items.product');

        return $this->splitItems(
            $package->items,
            $package->share_mode === PackageShareMode::Manual,
            $lineGrossRial,
            $packageQty,
            $vatRateBp,
        );
    }

    /**
     * جدا نگه داشته شده تا قاعده بدون ساختن پکیج در دیتابیس هم قابل
     * تست باشد.
     *
     * @param  Collection<int, PackageItem>  $items
     * @return list<array{
     *     product_id: int,
     *     qty: int,
     *     gross_rial: int,
     *     per_unit_rial: list<int>,
     *     is_tax_exempt: bool,
     *     net_rial: int,
     *     vat_rial: int
     * }>
     */
    public function splitItems(
        Collection $items,
        bool $manual,
        int $lineGrossRial,
        int $packageQty,
        int $vatRateBp,
    ): array {
        if ($items->isEmpty() || $packageQty <= 0) {
            return [];
        }

        $weights = $items
            ->map(fn (PackageItem $item): int => $this->weight($item, $manual))
            ->values()
            ->all();

        $grossShares = Money::split($lineGrossRial, $weights);

        $result = [];

        foreach ($items->values() as $index => $item) {
            $gross = $grossShares[$index];

            // تعداد کل واحدهای این جزء در کل ردیف
            $totalUnits = $item->qty * $packageQty;

            // سهم هر واحد، باز با بزرگ‌ترین باقیمانده تا جمع دقیق بماند.
            $perUnit = Money::split($gross, array_fill(0, $totalUnits, 1));

            $exempt = $item->product->is_tax_exempt;
            $vat = Money::splitVat($gross, $vatRateBp, $exempt);

            $result[] = [
                'product_id' => $item->product_id,
                'qty' => $totalUnits,
                'gross_rial' => $gross,
                'per_unit_rial' => $perUnit,
                'is_tax_exempt' => $exempt,
                'net_rial' => $vat['net'],
                'vat_rial' => $vat['vat'],
            ];
        }

        return $result;
    }

    /**
     * وزن یک جزء.
     *
     * در روش دستی، جزئی که سهمش تعیین نشده وزن صفر می‌گیرد و چیزی
     * نمی‌برد — نه اینکه بی‌صدا به روش خودکار برگردد، که تقسیم را برای
     * بقیه اجزا هم عوض می‌کرد.
     */
    private function weight(PackageItem $item, bool $manual): int
    {
        if ($manual) {
            return $item->manual_share_bp ?? 0;
        }

        return $item->product->base_price_rial * $item->qty;
    }
}

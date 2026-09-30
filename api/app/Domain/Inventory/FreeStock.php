<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * موجودی آزاد محصولات.
 *
 * ```
 * free(p) = onHand(p) − reserved(p)
 * ```
 *
 * دو معنای «آزاد» وجود دارد و قاطی کردنشان اشتباه حساب می‌سازد:
 *
 *   • **برای ظرفیت پکیج:** `reservedForPackages` کم نمی‌شود. آن عدد فقط
 *     فروش تکی را محدود می‌کند و برای همین کنار گذاشته شده است.
 *   • **برای فروش تکی:** `reservedForPackages` هم کم می‌شود.
 *
 * @see docs/ACCOUNTING.md بخش ۲ — docs/SPEC.md بخش ۹
 */
final class FreeStock
{
    /**
     * موجودی آزاد چند محصول، با یک پرسش.
     *
     * محصولی که هیچ دسته موجودی ندارد در نتیجه با صفر می‌آید، نه غایب:
     * فراخوان نباید مجبور باشد نبودن کلید را جدا مدیریت کند.
     *
     * @param  list<int>  $productIds
     * @return array<int, int> شناسه محصول ← موجودی آزاد
     */
    public function forPackages(array $productIds): array
    {
        return $this->query($productIds, subtractPackageReserve: false);
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public function forSingleSale(array $productIds): array
    {
        return $this->query($productIds, subtractPackageReserve: true);
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    private function query(array $productIds, bool $subtractPackageReserve): array
    {
        $productIds = array_values(array_unique(array_map('intval', $productIds)));

        if ($productIds === []) {
            return [];
        }

        $rows = DB::table('stock_lots')
            ->selectRaw('product_id, COALESCE(SUM(qty_on_hand - qty_reserved), 0) AS free')
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->get();

        $free = array_fill_keys($productIds, 0);

        foreach ($rows as $row) {
            $free[(int) $row->product_id] = (int) $row->free;
        }

        if (! $subtractPackageReserve) {
            return $free;
        }

        $reserved = Product::query()
            ->whereIn('id', $productIds)
            ->pluck('reserved_for_packages', 'id');

        foreach ($free as $productId => $quantity) {
            // موجودی آزاد منفی بی‌معنی است: اگر کنارگذاشته‌شده از موجودی
            // بیشتر شد، فروش تکی صفر است، نه منفی.
            $free[$productId] = max(0, $quantity - (int) ($reserved[$productId] ?? 0));
        }

        return $free;
    }
}

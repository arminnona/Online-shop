<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Models\Package;
use Illuminate\Support\Facades\DB;

/**
 * ذخیره پکیج به‌همراه اجزا و گروه‌های مجاز، در یک تراکنش.
 *
 * پکیجی که اجزایش نیمه‌ذخیره شده باشد، ظرفیت و سهم را اشتباه حساب
 * می‌کند.
 *
 * @see docs/SPEC.md بخش ۵
 */
final class SavePackage
{
    public function __construct(private CatalogDefaults $defaults) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, qty: int, manual_share_bp: int|null}>|null  $items
     * @param  list<int>|null  $visibleGroupIds
     */
    public function create(array $data, ?array $items = null, ?array $visibleGroupIds = null): Package
    {
        return DB::transaction(function () use ($data, $items, $visibleGroupIds): Package {
            /*
             | پیش‌فرض اول، داده فرم بعد — مثل محصول. فرم «رفتار در
             | ناموجودی» را نمی‌پرسد و از تنظیم‌های سراسری می‌آید.
             */
            $package = Package::query()->create([
                ...$this->defaults->forNewPackage(),
                ...$data,
            ]);

            $this->syncItems($package, $items);
            $this->syncVisibility($package, $visibleGroupIds);

            return $package;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, qty: int, manual_share_bp: int|null}>|null  $items
     * @param  list<int>|null  $visibleGroupIds
     */
    public function update(
        Package $package,
        array $data,
        ?array $items = null,
        ?array $visibleGroupIds = null,
    ): Package {
        return DB::transaction(function () use ($package, $data, $items, $visibleGroupIds): Package {
            $package->update($data);

            $this->syncItems($package, $items);
            $this->syncVisibility($package, $visibleGroupIds);

            return $package->fresh() ?? $package;
        });
    }

    /**
     * @param  list<array{product_id: int, qty: int, manual_share_bp: int|null}>|null  $items
     */
    private function syncItems(Package $package, ?array $items): void
    {
        // null یعنی «این بخش از فرم فرستاده نشده»، پس اجزا دست نمی‌خورند.
        if ($items === null) {
            return;
        }

        $before = $package->items()->orderBy('sort')->get(['product_id', 'qty', 'manual_share_bp'])->toArray();

        $package->items()->delete();

        foreach ($items as $sort => $item) {
            $package->items()->create([
                'product_id' => $item['product_id'],
                'qty' => $item['qty'],
                // سهم دستی در روش خودکار ذخیره نمی‌شود: عددی که در
                // محاسبه نقشی ندارد و در فرم گمراه‌کننده است.
                'manual_share_bp' => $package->share_mode === PackageShareMode::Manual
                    ? $item['manual_share_bp']
                    : null,
                'sort' => $sort,
            ]);
        }

        // اجزا خودشان لاگ ندارند؛ تغییرشان زیر لاگ خود پکیج می‌آید.
        $after = array_map(fn (array $item): array => [
            'product_id' => $item['product_id'],
            'qty' => $item['qty'],
            'manual_share_bp' => $package->share_mode === PackageShareMode::Manual ? $item['manual_share_bp'] : null,
        ], $items);

        if ($before !== $after) {
            activity('package')
                ->performedOn($package)
                ->causedBy(auth()->user())
                ->event('items_changed')
                ->withProperties(['old' => $before, 'new' => $after])
                ->log('items_changed');
        }
    }

    /**
     * @param  list<int>|null  $groupIds
     */
    private function syncVisibility(Package $package, ?array $groupIds): void
    {
        if ($groupIds === null) {
            return;
        }

        $package->visibilityRules()->delete();

        foreach (array_unique($groupIds) as $groupId) {
            $package->visibilityRules()->create(['group_id' => $groupId]);
        }
    }
}

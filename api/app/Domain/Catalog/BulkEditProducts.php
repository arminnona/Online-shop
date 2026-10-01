<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Exceptions\ApiException;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * تغییر یک ستون روی چند محصول، با یک درخواست.
 *
 * فرم محصول عمداً فقط چهار فیلد اجباری دارد و ستون‌هایی مثل «رفتار در
 * ناموجودی» و «آستانه کمبود» از تنظیم‌های سراسری می‌آیند (تصمیم ۶۲).
 * ولی همان ستون‌ها گاهی باید برای یک دسته کالا با هم عوض شوند، و عوض
 * کردنشان یکی‌یکی از فرم یعنی سی بار باز و بسته کردن. اینجا جای همان
 * کار است.
 *
 * **فیلدی که نیامده دست نمی‌خورد.** تفاوت «null بفرست» و «نفرست» معنادار
 * است: اولی یعنی خالی کن، دومی یعنی کاری نداشته باش. پس تغییرها در یک
 * آرایه جدا می‌آیند و با `array_key_exists` خوانده می‌شوند، نه با `??`.
 *
 * **محصولی که نمی‌شود تغییرش داد، رد می‌شود و گزارش می‌شود.** عوض کردن
 * دسته یا انتشار یک پیش‌نویس می‌تواند محصول را ناقص کند — دسته تازه
 * مشخصه‌ای اجباری دارد که محصول ندارد، یا پیش‌نویس هنوز قیمت ندارد.
 * نیمه‌اعمال کردن بدترین حالت است: ادمین نمی‌داند کدام کالا عوض شد. پس
 * آن محصول کنار گذاشته می‌شود و نامش با دلیل برمی‌گردد.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲
 */
final class BulkEditProducts
{
    /** بیشترین تعداد محصول در یک درخواست. */
    public const MAX_IDS = 500;

    public function __construct(private readonly ProductAttributeValidator $attributes) {}

    /**
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $changes
     * @return array{
     *     changed: list<int>,
     *     skipped: list<array{id: int, name: string, reason: string}>
     * }
     */
    public function __invoke(array $ids, array $changes): array
    {
        if ($changes === []) {
            return ['changed' => [], 'skipped' => []];
        }

        return DB::transaction(function () use ($ids, $changes): array {
            $products = Product::query()
                ->whereIn('id', $ids)
                // ردیف‌ها قفل می‌شوند تا ویرایش هم‌زمان یکی‌شان از فرم،
                // تغییر گروهی را روی داده کهنه حساب نکند.
                ->lockForUpdate()
                ->get();

            // دسته‌های مقصد یکجا خوانده می‌شوند، نه یکی برای هر محصول.
            $categories = $this->categoriesFor($products, $changes);

            $changed = [];
            $skipped = [];

            foreach ($products as $product) {
                $reason = $this->apply($product, $changes, $categories);

                if ($reason !== null) {
                    $skipped[] = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'reason' => $reason,
                    ];

                    continue;
                }

                $changed[] = $product->id;
            }

            return ['changed' => $changed, 'skipped' => $skipped];
        });
    }

    /**
     * یک محصول. `null` یعنی انجام شد، رشته یعنی رد شد و این دلیلش است.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<int, Category>  $categories
     */
    private function apply(Product $product, array $changes, array $categories): ?string
    {
        $status = array_key_exists('status', $changes)
            ? ProductStatus::from((string) $changes['status'])
            : $product->status;

        $categoryId = array_key_exists('category_id', $changes)
            ? ($changes['category_id'] === null ? null : (int) $changes['category_id'])
            : $product->category_id;

        /*
         | مشخصه‌ها فقط وقتی دوباره سنجیده می‌شوند که دسته یا وضعیت عوض
         | شده باشد. تغییر «معاف از مالیات» روی صد محصول نباید صد بار
         | اعتبارسنجی مشخصه راه بیندازد.
         */
        $needsCheck = $categoryId !== $product->category_id || $status !== $product->status;

        if ($needsCheck && $status->requiresCompleteData()) {
            $missing = $this->missingRequirement($product, $categoryId);

            if ($missing !== null) {
                return $missing;
            }
        }

        if ($needsCheck && $categoryId !== null) {
            try {
                $product->setAttributeValues($this->attributes->validate(
                    $categories[$categoryId],
                    $product->attributeValues(),
                    ! $status->requiresCompleteData(),
                ));
            } catch (ApiException $exception) {
                return $exception->getMessage();
            }
        }

        $product->status = $status;
        $product->category_id = $categoryId;

        foreach (['is_tax_exempt', 'out_of_stock_behavior', 'low_stock_threshold', 'allocation_strategy'] as $column) {
            if (array_key_exists($column, $changes)) {
                $product->{$column} = $changes[$column];
            }
        }

        $product->save();

        if (array_key_exists('visible_group_ids', $changes)) {
            /** @var list<int> $groupIds */
            $groupIds = $changes['visible_group_ids'] ?? [];

            // جایگزینی، نه افزودن: «این کالاها را فقط این گروه‌ها
            // ببینند» خواسته روشنی است؛ «به مجموعه‌ای که هر کالا دارد
            // یکی اضافه کن» نتیجه‌اش برای هر ردیف فرق می‌کند.
            $product->visibilityRules()->delete();

            foreach (array_unique($groupIds) as $groupId) {
                $product->visibilityRules()->create(['group_id' => $groupId]);
            }
        }

        return null;
    }

    /**
     * چیزی که برای **منتشر شدن** لازم است و محصول ندارد.
     *
     * همان چهار فیلد اجباری فرم. بدون این بررسی، «انتشار گروهی» یک
     * پیش‌نویس بی‌قیمت را به فروشگاه می‌فرستاد.
     */
    private function missingRequirement(Product $product, ?int $categoryId): ?string
    {
        if ($categoryId === null) {
            return 'دسته ندارد و بدون دسته منتشر نمی‌شود.';
        }

        if ($product->unit_id === null) {
            return 'واحد فروش ندارد.';
        }

        if ($product->base_price_rial <= 0) {
            return 'قیمت پایه ندارد.';
        }

        return null;
    }

    /**
     * دسته‌هایی که ممکن است لازم شوند، در یک پرسش.
     *
     * @param  Collection<int, Product>  $products
     * @param  array<string, mixed>  $changes
     * @return array<int, Category>
     */
    private function categoriesFor($products, array $changes): array
    {
        $ids = $products->pluck('category_id')->filter()->all();

        if (array_key_exists('category_id', $changes) && $changes['category_id'] !== null) {
            $ids[] = (int) $changes['category_id'];
        }

        /** @var array<int, Category> $categories */
        $categories = Category::query()
            ->whereIn('id', array_unique($ids))
            ->get()
            ->keyBy('id')
            ->all();

        return $categories;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Excel;

use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\SaveProduct;
use App\Domain\Pricing\SavePriceRows;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use App\Support\Digits;
use Generator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ورود و خروج اکسل محصولات — SPEC بخش ۱۸.
 *
 * فقط همان **چهار فیلد اجباری** فرم محصول (نام، دسته، واحد، قیمت پایه)
 * الزامی‌اند؛ بقیه ستون‌ها اختیاری‌اند، دقیقاً مثل خود فرم
 * (`ProductRequest`). ردیف‌ها از روی **کد کالا (sku)** به‌روزرسانی
 * می‌شوند؛ بدون کد کالا، محصول تازه ساخته می‌شود.
 *
 * تغییر قیمت پایه یک کالای موجود نیاز به دسترسی `prices.edit` دارد و از
 * همان مسیر تاریخچه صفحه «قیمت‌ها» ثبت می‌شود.
 *
 * @see docs/SPEC.md بخش ۴ و ۱۸ — docs/DECISIONS.md تصمیم ۶۲، ۶۶، ۶۷
 */
final class ProductSpreadsheet
{
    /** @var list<string> */
    private const HEADER = [
        'sku', 'name', 'category', 'unit', 'base_price_rial',
        'status', 'is_tax_exempt', 'low_stock_threshold', 'brand',
    ];

    public function __construct(
        private readonly SaveProduct $saveProduct,
        private readonly SavePriceRows $priceHistory,
    ) {}

    public function export(): StreamedResponse
    {
        return SpreadsheetIO::download('products.xlsx', self::HEADER, $this->exportRows());
    }

    /**
     * کالاها دسته‌دسته خوانده می‌شوند (cursor روی شناسه)، نه یک‌جا.
     *
     * @return Generator<int, list<mixed>>
     */
    private function exportRows(): Generator
    {
        $products = Product::query()->with(['category', 'unit', 'brand'])->orderBy('id')->lazyById(500);

        foreach ($products as $product) {
            yield [
                $product->sku,
                $product->name,
                $product->category?->name,
                $product->unit?->name,
                $product->base_price_rial,
                $product->status->value,
                $product->is_tax_exempt ? 1 : 0,
                $product->low_stock_threshold,
                $product->brand?->name,
            ];
        }
    }

    /**
     * @param  bool  $canEditPrices  کاربر `prices.edit` دارد؛ بدون آن، تغییر
     *                               قیمت پایه کالای موجود ردیف را رد می‌کند.
     */
    public function import(string $path, ?int $userId = null, bool $canEditPrices = true): ExcelImportResult
    {
        $result = new ExcelImportResult;
        $rows = SpreadsheetIO::read($path);

        $categoriesByName = Category::query()->get()->keyBy(fn (Category $category): string => mb_strtolower(trim($category->name)));
        $unitsByName = Unit::query()->get()->keyBy(fn (Unit $unit): string => mb_strtolower(trim($unit->name)));

        // یک پرس‌وجو برای همه کدهای فایل، نه یکی برای هر ردیف.
        $existingBySku = collect();
        $skus = collect($rows)
            ->map(fn (array $row): string => trim((string) ($row['sku'] ?? '')))
            ->filter()
            ->unique()
            ->chunk(1000);

        foreach ($skus as $chunk) {
            $existingBySku = $existingBySku->merge(
                Product::query()->whereIn('sku', $chunk->all())->get()->keyBy('sku'),
            );
        }

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2; // ردیف ۱ هدر است.

            try {
                $data = $this->rowToAttributes($row, $categoriesByName, $unitsByName);
                $sku = trim((string) ($row['sku'] ?? ''));

                /** @var Product|null $existing */
                $existing = $sku !== '' ? $existingBySku->get($sku) : null;

                $effectiveStatus = isset($data['status'])
                    ? ProductStatus::from($data['status'])
                    : ($existing?->status ?? ProductStatus::Draft);

                if (array_key_exists('base_price_rial', $data)
                    && $data['base_price_rial'] <= 0
                    && $effectiveStatus->requiresCompleteData()) {
                    throw new RuntimeException('قیمت پایه برای محصول منتشرشده باید بیشتر از صفر باشد.');
                }

                if ($existing === null) {
                    foreach (['category_id', 'unit_id', 'base_price_rial'] as $required) {
                        if (! array_key_exists($required, $data)) {
                            throw new RuntimeException('برای محصول تازه، دسته، واحد و قیمت پایه اجباری‌اند.');
                        }
                    }

                    $created = $this->saveProduct->create($data);

                    if ($sku !== '') {
                        $existingBySku->put($sku, $created);
                    }

                    $result->created++;

                    continue;
                }

                $oldPrice = (int) $existing->base_price_rial;
                $changesPrice = array_key_exists('base_price_rial', $data) && $data['base_price_rial'] !== $oldPrice;

                if ($changesPrice && ! $canEditPrices) {
                    throw new RuntimeException('برای تغییر قیمت پایه دسترسی «ویرایش قیمت» لازم است.');
                }

                $updated = DB::transaction(function () use ($existing, $data, $oldPrice, $changesPrice): Product {
                    $product = $this->saveProduct->update($existing, $data);

                    // همان مسیر تاریخچه صفحه «قیمت‌ها»، تا price_changes ردیف بگیرد.
                    if ($changesPrice) {
                        $this->priceHistory->recordBaseChange($product, $oldPrice, (int) $product->base_price_rial);
                    }

                    return $product;
                });

                $existingBySku->put($sku, $updated);
                $result->updated++;
            } catch (Throwable $e) {
                if (! $e instanceof RuntimeException) {
                    report($e);
                }

                // فقط خطای تجاری (RuntimeException) به کاربر نشان داده می‌شود.
                $result->addError($rowNumber, $e instanceof RuntimeException ? $e->getMessage() : 'ردیف ذخیره نشد.');
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<string, Category>  $categoriesByName
     * @param  Collection<string, Unit>  $unitsByName
     * @return array<string, mixed>
     */
    private function rowToAttributes(array $row, $categoriesByName, $unitsByName): array
    {
        $name = trim((string) ($row['name'] ?? ''));

        if ($name === '') {
            throw new RuntimeException('نام محصول خالی است.');
        }

        $data = ['name' => $name];

        if (trim((string) ($row['sku'] ?? '')) !== '') {
            $data['sku'] = trim((string) $row['sku']);
        }

        if (($categoryName = trim((string) ($row['category'] ?? ''))) !== '') {
            $category = $categoriesByName->get(mb_strtolower($categoryName));

            if ($category === null) {
                throw new RuntimeException(sprintf('دسته «%s» پیدا نشد.', $categoryName));
            }

            $data['category_id'] = $category->id;
        }

        if (($unitName = trim((string) ($row['unit'] ?? ''))) !== '') {
            $unit = $unitsByName->get(mb_strtolower($unitName));

            if ($unit === null) {
                throw new RuntimeException(sprintf('واحد «%s» پیدا نشد.', $unitName));
            }

            $data['unit_id'] = $unit->id;
        }

        // سلول خالی یعنی «دست نزن»؛ ولی مقدار نادرست خطاست، نه صفر.
        $price = SpreadsheetIO::parseInt($row['base_price_rial'] ?? null, 'قیمت پایه', required: false);

        if ($price !== null) {
            $data['base_price_rial'] = $price;
        }

        if (($status = trim((string) ($row['status'] ?? ''))) !== '') {
            $enum = ProductStatus::tryFrom($status);

            if ($enum === null) {
                throw new RuntimeException(sprintf('وضعیت «%s» معتبر نیست.', $status));
            }

            $data['status'] = $enum->value;
        }

        if (($exempt = $row['is_tax_exempt'] ?? null) !== null && $exempt !== '') {
            $data['is_tax_exempt'] = in_array(mb_strtolower(Digits::toLatin(trim((string) $exempt))), ['1', 'true', 'yes', 'بله'], true);
        }

        $threshold = SpreadsheetIO::parseInt($row['low_stock_threshold'] ?? null, 'آستانه کمبود', required: false);

        if ($threshold !== null) {
            $data['low_stock_threshold'] = $threshold;
        }

        // برند با نام فارسی یا انگلیسی پیدا می‌شود؛ اگر نبود ساخته می‌شود.
        if (($brand = trim((string) ($row['brand'] ?? ''))) !== '') {
            $data['brand_id'] = (Brand::query()
                ->where('name', $brand)
                ->orWhereRaw('lower(name_en) = ?', [mb_strtolower($brand)])
                ->first() ?? Brand::query()->create(['name' => $brand]))->id;
        }

        return $data;
    }
}

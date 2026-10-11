<?php

declare(strict_types=1);

namespace App\Domain\Excel;

use App\Domain\Pricing\SavePriceRows;
use App\Models\CustomerGroup;
use App\Models\PriceRow;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ورود و خروج اکسل ماتریس قیمت — SPEC بخش ۶ و ۱۸.
 *
 * هر ردیف یک پله قیمتی یک کالا برای یک گروه است. ردیف گروه **پیش‌فرض**
 * با حداقل تعداد ۱، همان `base_price_rial` خود کالاست و روی خود محصول
 * نوشته می‌شود، نه در `price_rows` (migration بخش قیمت توضیح داده).
 *
 * @see docs/SPEC.md بخش ۶
 */
final class PriceSpreadsheet
{
    /** @var list<string> */
    private const HEADER = ['sku', 'product_name', 'group', 'min_qty', 'price_rial'];

    private const CHUNK = 500;

    public function __construct(private readonly SavePriceRows $priceHistory) {}

    public function export(): StreamedResponse
    {
        return SpreadsheetIO::download('prices.xlsx', self::HEADER, $this->exportRows());
    }

    /**
     * کالاها دسته‌دسته خوانده می‌شوند، نه یک‌جا.
     *
     * @return \Generator<int, list<mixed>>
     */
    private function exportRows(): \Generator
    {
        $defaultGroup = CustomerGroup::default();
        $morph = (new Product)->getMorphClass();
        $lastId = 0;

        while (true) {
            $products = Product::query()->where('id', '>', $lastId)->orderBy('id')->limit(self::CHUNK)->get();

            if ($products->isEmpty()) {
                return;
            }

            $priceRowsByProduct = PriceRow::query()
                ->where('priceable_type', $morph)
                ->whereIn('priceable_id', $products->pluck('id'))
                ->with('group')
                ->get()
                ->groupBy('priceable_id');

            foreach ($products as $product) {
                yield [$product->sku, $product->name, $defaultGroup?->name, 1, $product->base_price_rial];

                foreach ($priceRowsByProduct->get($product->id, collect()) as $priceRow) {
                    yield [$product->sku, $product->name, $priceRow->group->name, $priceRow->min_qty, $priceRow->price_rial];
                }
            }

            $lastId = $products->last()->id;
        }
    }

    public function import(string $path): ExcelImportResult
    {
        $result = new ExcelImportResult;
        $rows = SpreadsheetIO::read($path);

        $groupsByName = CustomerGroup::query()->get()->keyBy(fn (CustomerGroup $group): string => mb_strtolower(trim($group->name)));

        // یک پرس‌وجو برای همه کدهای فایل، نه یکی برای هر ردیف.
        $skus = collect($rows)
            ->map(fn (array $row): string => trim((string) ($row['sku'] ?? '')))
            ->filter()
            ->unique()
            ->values();

        $productsBySku = collect();

        foreach ($skus->chunk(1000) as $chunk) {
            $productsBySku = $productsBySku->merge(Product::query()->whereIn('sku', $chunk->all())->get()->keyBy('sku'));
        }

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            try {
                $sku = trim((string) ($row['sku'] ?? ''));

                if ($sku === '') {
                    throw new \RuntimeException('کد کالا خالی است.');
                }

                /** @var Product|null $product */
                $product = $productsBySku->get($sku);

                if ($product === null) {
                    throw new \RuntimeException(sprintf('کالایی با کد «%s» پیدا نشد.', $sku));
                }

                $groupName = trim((string) ($row['group'] ?? ''));
                $group = $groupsByName->get(mb_strtolower($groupName));

                if ($group === null) {
                    throw new \RuntimeException(sprintf('گروه «%s» پیدا نشد.', $groupName));
                }

                // خالی بودن حداقل تعداد یعنی ۱؛ ولی مقدار نادرست خطاست.
                $minQty = SpreadsheetIO::parseInt($row['min_qty'] ?? null, 'حداقل تعداد', required: false) ?? 1;
                $price = SpreadsheetIO::parseInt($row['price_rial'] ?? null, 'قیمت');

                if ($minQty < 1) {
                    throw new \RuntimeException('حداقل تعداد باید ۱ یا بیشتر باشد.');
                }

                $isBase = $group->is_default && $minQty === 1;

                // قیمت صفر فقط برای پیش‌نویسِ قیمت‌نگذاشته‌شده مجاز است.
                if ($price <= 0 && ! ($isBase && ! $product->status->requiresCompleteData())) {
                    throw new \RuntimeException('قیمت باید بیشتر از صفر باشد.');
                }

                DB::transaction(function () use ($product, $group, $minQty, $price, $isBase): void {
                    if ($isBase) {
                        $old = (int) $product->base_price_rial;
                        $product->update(['base_price_rial' => $price]);
                        $this->priceHistory->recordBaseChange($product, $old, $price);

                        return;
                    }

                    PriceRow::query()->updateOrCreate(
                        [
                            'priceable_type' => $product->getMorphClass(),
                            'priceable_id' => $product->id,
                            'group_id' => $group->id,
                            'min_qty' => $minQty,
                        ],
                        ['price_rial' => $price],
                    );
                });

                $result->updated++;
            } catch (\Throwable $e) {
                if (! $e instanceof \RuntimeException) {
                    report($e);
                }

                // فقط خطای تجاری (RuntimeException) به کاربر نشان داده می‌شود.
                $result->addError($rowNumber, $e instanceof \RuntimeException ? $e->getMessage() : 'ردیف ذخیره نشد.');
            }
        }

        return $result;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Excel;

use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\SavePriceRows;
use App\Models\CustomerGroup;
use App\Models\PriceRow;
use App\Models\Product;
use Generator;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ورود و خروج اکسل ماتریس قیمت — SPEC بخش ۶ و ۱۸.
 *
 * هر ردیف یک پله قیمتی یک کالا برای یک گروه است. ردیف گروه **پیش‌فرض**
 * با حداقل تعداد ۱، همان `base_price_rial` خود کالاست و روی خود محصول
 * نوشته می‌شود، نه در `price_rows` (migration بخش قیمت توضیح داده).
 *
 * ستون‌های `payment_type` (`cash` یا `cheque`) و `max_cheque_days` برای
 * قیمت چکی‌اند و آخر هدر می‌آیند. فایل قدیمی که این ستون‌ها را ندارد
 * (یا خالی‌شان گذاشته) همه‌اش نقدی حساب می‌شود. ردیف چکیِ گروه پیش‌فرض با
 * حداقل تعداد ۱، قیمت پایه چکی خود کالاست. `max_cheque_days` برای ردیف
 * چکی اجباری است.
 *
 * @see docs/SPEC.md بخش ۶ — docs/LOYALTY_PLAN.md فاز ۲
 */
final class PriceSpreadsheet
{
    /** @var list<string> */
    private const HEADER = ['sku', 'product_name', 'group', 'min_qty', 'price_rial', 'payment_type', 'max_cheque_days'];

    private const CHUNK = 500;

    public function __construct(private readonly SavePriceRows $priceHistory) {}

    public function export(): StreamedResponse
    {
        return SpreadsheetIO::download('prices.xlsx', self::HEADER, $this->exportRows());
    }

    /**
     * کالاها دسته‌دسته خوانده می‌شوند، نه یک‌جا.
     *
     * @return Generator<int, list<mixed>>
     */
    private function exportRows(): Generator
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
                yield [$product->sku, $product->name, $defaultGroup?->name, 1, $product->base_price_rial, PaymentType::Cash->value, null];

                if ($product->base_cheque_price_rial !== null) {
                    yield [$product->sku, $product->name, $defaultGroup?->name, 1, $product->base_cheque_price_rial, PaymentType::Cheque->value, $product->base_cheque_max_days];
                }

                foreach ($priceRowsByProduct->get($product->id, collect()) as $priceRow) {
                    yield [
                        $product->sku, $product->name, $priceRow->group->name, $priceRow->min_qty, $priceRow->price_rial,
                        $priceRow->payment_type->value, $priceRow->max_cheque_days,
                    ];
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
                    throw new RuntimeException('کد کالا خالی است.');
                }

                /** @var Product|null $product */
                $product = $productsBySku->get($sku);

                if ($product === null) {
                    throw new RuntimeException(sprintf('کالایی با کد «%s» پیدا نشد.', $sku));
                }

                $groupName = trim((string) ($row['group'] ?? ''));
                $group = $groupsByName->get(mb_strtolower($groupName));

                if ($group === null) {
                    throw new RuntimeException(sprintf('گروه «%s» پیدا نشد.', $groupName));
                }

                // خالی بودن حداقل تعداد یعنی ۱؛ ولی مقدار نادرست خطاست.
                $minQty = SpreadsheetIO::parseInt($row['min_qty'] ?? null, 'حداقل تعداد', required: false) ?? 1;
                $price = SpreadsheetIO::parseInt($row['price_rial'] ?? null, 'قیمت');

                if ($minQty < 1) {
                    throw new RuntimeException('حداقل تعداد باید ۱ یا بیشتر باشد.');
                }

                $paymentType = $this->paymentType($row['payment_type'] ?? null);
                $isCheque = $paymentType === PaymentType::Cheque;
                $days = null;

                if ($isCheque) {
                    $days = SpreadsheetIO::parseInt($row['max_cheque_days'] ?? null, 'حداکثر مدت چک');

                    if ($days < 1 || $days > 365) {
                        throw new RuntimeException('حداکثر مدت چک باید بین ۱ و ۳۶۵ روز باشد.');
                    }
                }

                $isBase = $group->is_default && $minQty === 1;

                // قیمت صفر فقط برای پیش‌نویسِ قیمت‌نگذاشته‌شده مجاز است (و فقط نقدی).
                if ($price <= 0 && ! ($isBase && ! $isCheque && ! $product->status->requiresCompleteData())) {
                    throw new RuntimeException('قیمت باید بیشتر از صفر باشد.');
                }

                DB::transaction(function () use ($product, $group, $minQty, $price, $isBase, $paymentType, $days): void {
                    if ($isBase && $paymentType === PaymentType::Cheque) {
                        $old = $product->base_cheque_price_rial;
                        $product->update(['base_cheque_price_rial' => $price, 'base_cheque_max_days' => $days]);
                        $this->priceHistory->recordChequeBaseChange($product, $old, $price);

                        return;
                    }

                    if ($isBase) {
                        $old = (int) $product->base_price_rial;
                        $product->update(['base_price_rial' => $price]);
                        $this->priceHistory->recordBaseChange($product, $old, $price);

                        return;
                    }

                    // از طریق رابطه، تا کلیدهای چندریختی خودکار پر شوند.
                    $product->priceRows()->updateOrCreate(
                        [
                            'group_id' => $group->id,
                            'payment_type' => $paymentType,
                            'min_qty' => $minQty,
                        ],
                        ['price_rial' => $price, 'max_cheque_days' => $days],
                    );
                });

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
     * نوع قیمت یک سلول؛ خالی (یا ستون نبودنِ فایل قدیمی) یعنی نقدی.
     *
     * @throws RuntimeException
     */
    private function paymentType(mixed $value): PaymentType
    {
        $text = mb_strtolower(trim((string) ($value ?? '')));

        return match ($text) {
            '', 'cash', 'نقدی', 'نقد' => PaymentType::Cash,
            'cheque', 'چکی', 'چک' => PaymentType::Cheque,
            default => throw new RuntimeException(sprintf('نوع قیمت «%s» شناخته نشد (cash یا cheque).', $text)),
        };
    }
}

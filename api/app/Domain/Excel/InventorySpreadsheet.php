<?php

declare(strict_types=1);

namespace App\Domain\Excel;

use App\Domain\Inventory\AdjustStock;
use App\Domain\Inventory\ReceiveGoods;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use Generator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ورود و خروج اکسل موجودی — SPEC بخش ۹ و ۱۸.
 *
 * خروجی، موجودی فعلی به تفکیک کالا و مالک است. ورودی یک **اصلاح** است،
 * نه رسید رسمی: عدد ستون `delta` روی موجودی دسته موجود آن کالا/مالک
 * اعمال می‌شود (`AdjustStock`، دلیل اجباری)، و اگر چنین دسته‌ای هنوز
 * نبود و عدد مثبت بود، دسته تازه با `ReceiveGoods` ساخته می‌شود.
 *
 * @see docs/SPEC.md بخش ۹
 */
final class InventorySpreadsheet
{
    /** @var list<string> */
    private const HEADER = ['sku', 'product_name', 'owner', 'qty_on_hand', 'qty_reserved', 'unit_cost_rial'];

    public function __construct(
        private readonly AdjustStock $adjustStock,
        private readonly ReceiveGoods $receiveGoods,
    ) {}

    public function export(): StreamedResponse
    {
        return SpreadsheetIO::download('inventory.xlsx', self::HEADER, $this->exportRows());
    }

    /**
     * دسته‌های موجودی دسته‌دسته خوانده می‌شوند، نه یک‌جا.
     *
     * @return Generator<int, list<mixed>>
     */
    private function exportRows(): Generator
    {
        $lots = StockLot::query()->with(['product', 'owner'])->orderBy('product_id')->orderBy('owner_id')->orderBy('id')->lazy(500);

        foreach ($lots as $lot) {
            yield [
                $lot->product->sku,
                $lot->product->name,
                $lot->owner->name,
                $lot->qty_on_hand,
                $lot->qty_reserved,
                $lot->unit_cost_rial,
            ];
        }
    }

    /**
     * ستون‌های فایل ورودی: `sku`، `owner`، `delta` (علامت‌دار)، `reason`
     * و برای دسته تازه `unit_cost_rial`.
     */
    public function import(string $path, string $defaultReason, ?int $userId = null): ExcelImportResult
    {
        $result = new ExcelImportResult;
        $rows = SpreadsheetIO::read($path);

        // کالاها و مالکان یک‌جا بار می‌شوند، نه یک پرس‌وجو برای هر ردیف.
        $productsBySku = collect();

        foreach (collect($rows)
            ->map(fn (array $row): string => trim((string) ($row['sku'] ?? '')))
            ->filter()->unique()->chunk(1000) as $chunk) {
            $productsBySku = $productsBySku->merge(Product::query()->whereIn('sku', $chunk->all())->get()->keyBy('sku'));
        }

        $ownersByName = Owner::query()->get()->keyBy(fn (Owner $owner): string => mb_strtolower(trim($owner->name)));

        foreach ($rows as $index => $row) {
            $rowNumber = $index + 2;

            try {
                $sku = trim((string) ($row['sku'] ?? ''));
                $ownerName = trim((string) ($row['owner'] ?? ''));
                $delta = SpreadsheetIO::parseInt($row['delta'] ?? null, 'مقدار تغییر', allowNegative: true);
                $reason = trim((string) ($row['reason'] ?? '')) ?: $defaultReason;

                if ($sku === '' || $ownerName === '' || $delta === 0) {
                    throw new RuntimeException('کد کالا، مالک و مقدار تغییر را پر کنید.');
                }

                /** @var Product|null $product */
                $product = $productsBySku->get($sku);

                if ($product === null) {
                    throw new RuntimeException(sprintf('کالایی با کد «%s» پیدا نشد.', $sku));
                }

                $owner = $ownersByName->get(mb_strtolower($ownerName));

                if ($owner === null) {
                    throw new RuntimeException(sprintf('شریک «%s» پیدا نشد.', $ownerName));
                }

                $lot = StockLot::query()
                    ->where('product_id', $product->id)
                    ->where('owner_id', $owner->id)
                    ->orderBy('id')
                    ->first();

                if ($lot === null) {
                    if ($delta < 0) {
                        throw new RuntimeException('برای این کالا و مالک هیچ دسته‌ای نیست؛ عدد کاهشی معنا ندارد.');
                    }

                    // قیمت تمام‌شده برای دسته تازه اجباری است؛ خالی نباید صفر شود.
                    $unitCost = SpreadsheetIO::parseInt($row['unit_cost_rial'] ?? null, 'قیمت تمام‌شده');

                    ($this->receiveGoods)([[
                        'product_id' => $product->id,
                        'owner_id' => $owner->id,
                        'qty' => $delta,
                        'unit_cost_rial' => $unitCost,
                    ]], note: $reason, userId: $userId);
                } else {
                    ($this->adjustStock)($lot, $delta, $reason, $userId);
                }

                $result->updated++;
            } catch (Throwable $e) {
                if (! $e instanceof RuntimeException) {
                    report($e);
                }

                // فقط خطای تجاری (RuntimeException/ApiException) به کاربر نشان داده می‌شود.
                $result->addError($rowNumber, $e instanceof RuntimeException ? $e->getMessage() : 'ردیف ذخیره نشد.');
            }
        }

        return $result;
    }
}

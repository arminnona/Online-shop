<?php

declare(strict_types=1);

use App\Domain\Excel\PriceSpreadsheet;
use App\Domain\Excel\SpreadsheetIO;
use App\Domain\Pricing\PaymentType;
use App\Models\CustomerGroup;
use App\Models\PriceChange;
use App\Models\Product;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * اکسل ماتریس قیمت با ستون‌های نوع قیمت و مدت چک.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۲
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->defaultGroup = CustomerGroup::default();
    $this->wholesale = CustomerGroup::factory()->create(['name' => 'عمده']);
    $this->product = Product::factory()->create(['sku' => 'CH-1', 'base_price_rial' => 1_000_000, 'status' => 'active']);
});

/** @param  list<list<mixed>>  $rows */
function priceWorkbook(array $header, array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'px_').'.xlsx';
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray($header, null, 'A1');
    $sheet->fromArray($rows, null, 'A2');
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

it('imports cash and cheque rows of both kinds and exports them back', function (): void {
    $path = priceWorkbook(
        ['sku', 'product_name', 'group', 'min_qty', 'price_rial', 'payment_type', 'max_cheque_days'],
        [
            ['CH-1', 'x', $this->defaultGroup->name, 1, 1_050_000, 'cash', null],
            ['CH-1', 'x', $this->defaultGroup->name, 1, 1_300_000, 'cheque', 60],
            ['CH-1', 'x', 'عمده', 10, 900_000, 'cash', null],
            ['CH-1', 'x', 'عمده', 10, 1_100_000, 'cheque', 45],
            ['CH-1', 'x', 'عمده', 20, 1_000_000, 'چکی', 90],
        ],
    );

    $result = app(PriceSpreadsheet::class)->import($path);

    expect($result->errors)->toBe([])
        ->and($result->updated)->toBe(5);

    $this->product->refresh();

    expect($this->product->base_price_rial)->toBe(1_050_000)
        ->and($this->product->base_cheque_price_rial)->toBe(1_300_000)
        ->and($this->product->base_cheque_max_days)->toBe(60)
        ->and($this->product->priceRows()->where('payment_type', 'cash')->count())->toBe(1)
        ->and($this->product->priceRows()->where('payment_type', 'cheque')->count())->toBe(2)
        ->and(PriceChange::query()->where('payment_type', 'cheque')->where('new_price_rial', 1_300_000)->count())->toBe(1);

    // خروجی را دوباره می‌خوانیم.
    ob_start();
    app(PriceSpreadsheet::class)->export()->sendContent();
    $bytes = (string) ob_get_clean();

    $exported = tempnam(sys_get_temp_dir(), 'pe_').'.xlsx';
    file_put_contents($exported, $bytes);
    $rows = collect(SpreadsheetIO::read($exported));

    expect($rows->pluck('payment_type')->unique()->sort()->values()->all())->toBe(['cash', 'cheque'])
        ->and($rows->where('payment_type', 'cheque')->where('group', 'عمده')->where('min_qty', 10)->first()['max_cheque_days'])->toBe(45);

    // رفت‌وبرگشت: همان فایل خروجی دوباره وارد شود، چیزی عوض نمی‌شود.
    $again = app(PriceSpreadsheet::class)->import($exported);

    expect($again->errors)->toBe([])
        ->and($this->product->refresh()->base_cheque_price_rial)->toBe(1_300_000)
        ->and($this->product->priceRows()->count())->toBe(3);
});

it('treats a file without the new columns as cash and leaves cheque data alone', function (): void {
    $this->product->update(['base_cheque_price_rial' => 1_300_000, 'base_cheque_max_days' => 60]);
    $this->product->priceRows()->create([
        'group_id' => $this->wholesale->id,
        'payment_type' => PaymentType::Cheque,
        'min_qty' => 10,
        'price_rial' => 1_100_000,
        'max_cheque_days' => 45,
    ]);

    $path = priceWorkbook(
        ['sku', 'product_name', 'group', 'min_qty', 'price_rial'],
        [
            ['CH-1', 'x', $this->defaultGroup->name, 1, 1_020_000],
            ['CH-1', 'x', 'عمده', 10, 880_000],
        ],
    );

    $result = app(PriceSpreadsheet::class)->import($path);

    expect($result->errors)->toBe([]);

    $this->product->refresh();

    expect($this->product->base_price_rial)->toBe(1_020_000)
        ->and($this->product->base_cheque_price_rial)->toBe(1_300_000)
        ->and($this->product->priceRows()->where('payment_type', 'cash')->value('price_rial'))->toBe(880_000)
        ->and($this->product->priceRows()->where('payment_type', 'cheque')->value('price_rial'))->toBe(1_100_000);
});

it('reports row errors for a cheque row without days or an unknown payment type', function (): void {
    $path = priceWorkbook(
        ['sku', 'product_name', 'group', 'min_qty', 'price_rial', 'payment_type', 'max_cheque_days'],
        [
            ['CH-1', 'x', 'عمده', 10, 1_100_000, 'cheque', null],
            ['CH-1', 'x', 'عمده', 10, 1_100_000, 'cheque', 0],
            ['CH-1', 'x', 'عمده', 10, 1_100_000, 'barter', null],
            ['CH-1', 'x', 'عمده', 10, 1_100_000, 'cheque', 30],
        ],
    );

    $result = app(PriceSpreadsheet::class)->import($path);

    expect(collect($result->errors)->pluck('row')->all())->toBe([2, 3, 4])
        ->and($result->updated)->toBe(1)
        ->and($this->product->priceRows()->count())->toBe(1);
});

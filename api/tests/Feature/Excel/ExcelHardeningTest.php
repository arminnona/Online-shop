<?php

declare(strict_types=1);

use App\Domain\Excel\ProductSpreadsheet;
use App\Domain\Excel\SpreadsheetIO;
use App\Models\Category;
use App\Models\PriceChange;
use App\Models\Product;
use App\Models\Unit;
use Database\Seeders\UnitSeeder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * سخت‌سازی ورود و خروج اکسل: عدد نادرست خطای همان ردیف است نه صفر،
 * و خروجی فرمول اجرا نمی‌کند.
 */
beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
});

/** @param  list<list<mixed>>  $rows */
function hardeningWorkbook(array $header, array $rows): string
{
    $path = tempnam(sys_get_temp_dir(), 'xl_').'.xlsx';
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray($header, null, 'A1');
    $sheet->fromArray($rows, null, 'A2');
    (new Xlsx($spreadsheet))->save($path);

    return $path;
}

it('rejects bad numbers per row without breaking the rest of the file', function (): void {
    $category = Category::factory()->create(['name' => 'دسته سخت']);
    $unit = Unit::query()->firstOrFail();

    $path = hardeningWorkbook(
        ['sku', 'name', 'category', 'unit', 'base_price_rial', 'status'],
        [
            ['H-1', 'متنی', $category->name, $unit->name, 'abc', 'active'],
            ['H-2', 'اعشاری', $category->name, $unit->name, '1500.5', 'active'],
            ['H-3', 'منفی', $category->name, $unit->name, -5, 'active'],
            ['H-4', 'صفر منتشرشده', $category->name, $unit->name, 0, 'active'],
            ['H-5', 'بدون قیمت', $category->name, $unit->name, null, 'active'],
            ['H-6', 'درست', $category->name, $unit->name, '۱٬۵۰۰٬۰۰۰', 'active'],
            ['H-7', 'اعشار صفر', $category->name, $unit->name, '2500000.00', 'active'],
        ],
    );

    $result = app(ProductSpreadsheet::class)->import($path);

    expect($result->created)->toBe(2)
        ->and($result->errors)->toHaveCount(5)
        ->and(collect($result->errors)->pluck('row')->all())->toBe([2, 3, 4, 5, 6])
        ->and(Product::query()->where('sku', 'H-6')->value('base_price_rial'))->toBe(1_500_000)
        ->and(Product::query()->where('sku', 'H-7')->value('base_price_rial'))->toBe(2_500_000)
        ->and(Product::query()->where('sku', 'H-1')->exists())->toBeFalse();

    @unlink($path);
});

it('rejects a price change without prices.edit and records history when allowed', function (): void {
    $product = Product::factory()->create(['sku' => 'P-HIST', 'base_price_rial' => 1_000_000, 'status' => 'active']);
    $path = hardeningWorkbook(['sku', 'name', 'base_price_rial'], [['P-HIST', $product->name, 3_000_000]]);

    $excel = app(ProductSpreadsheet::class);

    $denied = $excel->import($path, null, canEditPrices: false);

    expect($denied->updated)->toBe(0)
        ->and($denied->errors)->toHaveCount(1)
        ->and($product->refresh()->base_price_rial)->toBe(1_000_000)
        ->and(PriceChange::query()->count())->toBe(0);

    $allowed = $excel->import($path, null, canEditPrices: true);

    expect($allowed->errors)->toBe([])
        ->and($product->refresh()->base_price_rial)->toBe(3_000_000)
        ->and(PriceChange::query()->where('new_price_rial', 3_000_000)->count())->toBe(1);

    @unlink($path);
});

it('parses Persian digits and thousands separators and rejects junk', function (): void {
    expect(SpreadsheetIO::parseInt('۱٬۲۵۰٬۰۰۰', 'x'))->toBe(1_250_000)
        ->and(SpreadsheetIO::parseInt('1,250,000.00', 'x'))->toBe(1_250_000)
        ->and(SpreadsheetIO::parseInt(15.0, 'x'))->toBe(15)
        ->and(SpreadsheetIO::parseInt('', 'x', required: false))->toBeNull()
        ->and(SpreadsheetIO::parseInt('-3', 'x', allowNegative: true))->toBe(-3);

    foreach (['', 'abc', '12.5', '-1', '1e5', '99999999999999999'] as $bad) {
        expect(fn () => SpreadsheetIO::parseInt($bad, 'x'))->toThrow(RuntimeException::class);
    }
});

it('writes risky leading characters as explicit strings and keeps negative numbers numeric', function (): void {
    $response = SpreadsheetIO::download('t.xlsx', ['name', 'amount'], [
        ['=HYPERLINK("http://evil")', -500],
        ['+1', 5],
        ['@SUM(A1)', 7],
        ['عادی', 1],
    ]);

    $path = tempnam(sys_get_temp_dir(), 'xl_').'.xlsx';
    ob_start();
    $response->sendContent();
    file_put_contents($path, ob_get_clean());

    $sheet = IOFactory::load($path)->getActiveSheet();

    expect($sheet->getCell('A2')->getValue())->toBe("'=HYPERLINK(\"http://evil\")")
        ->and($sheet->getCell('A2')->getDataType())->toBe('s')
        ->and($sheet->getCell('B2')->getValue())->toBe(-500)
        ->and($sheet->getCell('A3')->getValue())->toBe("'+1")
        ->and($sheet->getCell('A4')->getValue())->toBe("'@SUM(A1)")
        ->and($sheet->getCell('A5')->getValue())->toBe('عادی');

    @unlink($path);
});

it('refuses files with too many rows', function (): void {
    $path = hardeningWorkbook(['sku'], [['a'], ['b'], ['c']]);

    expect(fn () => SpreadsheetIO::read($path, maxRows: 2))->toThrow(RuntimeException::class);

    @unlink($path);
});

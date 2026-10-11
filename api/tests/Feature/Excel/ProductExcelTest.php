<?php

declare(strict_types=1);

use App\Domain\Excel\ProductSpreadsheet;
use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Database\Seeders\UnitSeeder;

/**
 * ورود و خروج اکسل محصولات — SPEC بخش ۱۸.
 */
beforeEach(function (): void {
    $this->seed(UnitSeeder::class);
});

it('round-trips products through export and import', function (): void {
    $category = Category::factory()->create(['name' => 'دسته اکسل']);
    $unit = Unit::query()->firstOrFail();

    $product = Product::factory()->create([
        'sku' => 'SKU-EXCEL-1',
        'name' => 'محصول اکسل',
        'category_id' => $category->id,
        'unit_id' => $unit->id,
        'base_price_rial' => 1_000_000,
    ]);

    $excel = app(ProductSpreadsheet::class);

    $response = $excel->export();
    $path = sys_get_temp_dir().'/products_test.xlsx';
    ob_start();
    $response->sendContent();
    file_put_contents($path, ob_get_clean());

    // ویرایش قیمت از همان فایل خروجی.
    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setCellValue('E2', 2_500_000);
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

    $result = $excel->import($path);

    expect($result->errors)->toBe([])
        ->and($result->updated)->toBe(1)
        ->and($result->created)->toBe(0)
        ->and($product->refresh()->base_price_rial)->toBe(2_500_000);

    @unlink($path);
});

it('creates a new product from a row without a known sku', function (): void {
    $category = Category::factory()->create(['name' => 'دسته تازه']);
    $unit = Unit::query()->firstOrFail();

    $excel = app(ProductSpreadsheet::class);

    $path = sys_get_temp_dir().'/products_new.xlsx';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(['sku', 'name', 'category', 'unit', 'base_price_rial', 'status', 'is_tax_exempt', 'low_stock_threshold', 'brand'], null, 'A1');
    $sheet->fromArray(['', 'محصول نو', $category->name, $unit->name, 3_000_000, 'active', 0, 5, ''], null, 'A2');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

    $result = $excel->import($path);

    expect($result->errors)->toBe([])
        ->and($result->created)->toBe(1)
        ->and(Product::query()->where('name', 'محصول نو')->exists())->toBeTrue();

    @unlink($path);
});

it('reports a clear error for an unknown category instead of failing the whole file', function (): void {
    $unit = Unit::query()->firstOrFail();
    $excel = app(ProductSpreadsheet::class);

    $path = sys_get_temp_dir().'/products_bad.xlsx';
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(['sku', 'name', 'category', 'unit', 'base_price_rial'], null, 'A1');
    $sheet->fromArray(['', 'محصول بی‌دسته', 'دسته‌ای که وجود ندارد', $unit->name, 1000], null, 'A2');
    (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($path);

    $result = $excel->import($path);

    expect($result->created)->toBe(0)
        ->and($result->errors)->toHaveCount(1)
        ->and($result->errors[0]['message'])->toContain('دسته');

    @unlink($path);
});

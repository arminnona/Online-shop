<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Inventory\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;

/**
 * رسید ورود کالا.
 *
 * فرم یک صفحه است و هر ردیف چهار چیز می‌خواهد: کالا، تعداد، مالک،
 * قیمت خرید. این تست‌ها تثبیت می‌کنند که موجودی و حرکت **با هم** ساخته
 * می‌شوند و هیچ‌وقت از هم جدا نمی‌افتند.
 *
 * @see docs/SPEC.md بخش ۹
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($this->admin);

    $this->product = Product::factory()->create();
    $this->owner = Owner::factory()->create();
});

it('receives goods and creates the lot, the line and the movement together', function (): void {
    $response = $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'qty' => 40,
            'unit_cost_rial' => 1_200_000,
        ]],
    ]);

    $response->assertCreated();

    $lot = StockLot::query()->firstOrFail();

    expect($lot->qty_on_hand)->toBe(40)
        ->and($lot->qty_reserved)->toBe(0)
        ->and($lot->unit_cost_rial)->toBe(1_200_000)
        ->and($lot->owner_id)->toBe($this->owner->id);

    // ردیف رسید و دسته به هم وصل‌اند.
    $receipt = GoodsReceipt::query()->with('lines')->firstOrFail();

    expect($receipt->lines->first()->stock_lot_id)->toBe($lot->id)
        ->and($receipt->created_by)->toBe($this->admin->id);

    // و حرکت ورود، با همان قیمت خرید.
    $movement = StockMovement::query()->firstOrFail();

    expect($movement->type)->toBe(StockMovementType::Receipt)
        ->and($movement->qty)->toBe(40)
        ->and($movement->unit_cost_rial)->toBe(1_200_000)
        ->and($movement->source_type)->toBe('receipt')
        ->and($movement->source_id)->toBe($receipt->id);
});

it('defaults the receipt date to now so the form need not ask', function (): void {
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'qty' => 1,
            'unit_cost_rial' => 1000,
        ]],
    ])->assertCreated();

    expect(GoodsReceipt::query()->firstOrFail()->received_at->diffInMinutes(now()))
        ->toBeLessThan(2);
});

it('makes a separate lot per line even for the same product and owner', function (): void {
    /*
     | قیمت خرید هر دسته مبنای سود همان دسته است. ادغام دو ردیف با دو
     | قیمت، سود را میانگین می‌کرد و ردپای «این تعداد با این قیمت آمد»
     | را پاک می‌کرد.
     */
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [
            [
                'product_id' => $this->product->id,
                'owner_id' => $this->owner->id,
                'qty' => 10,
                'unit_cost_rial' => 1_000_000,
            ],
            [
                'product_id' => $this->product->id,
                'owner_id' => $this->owner->id,
                'qty' => 10,
                'unit_cost_rial' => 1_100_000,
            ],
        ],
    ])->assertCreated();

    expect(StockLot::query()->count())->toBe(2)
        ->and(StockLot::query()->sum('qty_on_hand'))->toBe(20);
});

it('accepts Persian digits and thousands separators', function (): void {
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'qty' => '۲۵',
            'unit_cost_rial' => '۱٬۲۵۰٬۰۰۰',
        ]],
    ])->assertCreated();

    $lot = StockLot::query()->firstOrFail();

    expect($lot->qty_on_hand)->toBe(25)
        ->and($lot->unit_cost_rial)->toBe(1_250_000);
});

it('keeps the optional batch number and expiry when given', function (): void {
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'qty' => 5,
            'unit_cost_rial' => 1000,
            'batch_no' => 'B-2026-07',
            'expires_at' => '2027-03-20',
        ]],
    ])->assertCreated();

    $lot = StockLot::query()->firstOrFail();

    expect($lot->batch_no)->toBe('B-2026-07')
        ->and($lot->expires_at->toDateString())->toBe('2027-03-20');
});

it('rejects a receipt with no lines', function (): void {
    $this->postJson('/api/v1/admin/receipts', ['lines' => []])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['lines']);
});

it('rejects a line with no quantity', function (): void {
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'unit_cost_rial' => 1000,
        ]],
    ])->assertStatus(422)->assertJsonValidationErrors(['lines.0.qty']);
});

it('leaves nothing behind when one line of the receipt is bad', function (): void {
    /*
     | رسیدی که نیمی از ردیف‌هایش موجودی ساخته باشد بدتر از رسید
     | ثبت‌نشده است، چون انباردار فکر می‌کند کار تمام شده.
     */
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [
            [
                'product_id' => $this->product->id,
                'owner_id' => $this->owner->id,
                'qty' => 10,
                'unit_cost_rial' => 1000,
            ],
            [
                'product_id' => 999_999,
                'owner_id' => $this->owner->id,
                'qty' => 10,
                'unit_cost_rial' => 1000,
            ],
        ],
    ])->assertStatus(422);

    expect(GoodsReceipt::query()->count())->toBe(0)
        ->and(StockLot::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('shows the receipt with its lines and total cost', function (): void {
    $this->postJson('/api/v1/admin/receipts', [
        'lines' => [[
            'product_id' => $this->product->id,
            'owner_id' => $this->owner->id,
            'qty' => 3,
            'unit_cost_rial' => 2_000_000,
        ]],
    ])->assertCreated();

    $id = GoodsReceipt::query()->value('id');

    $response = $this->getJson("/api/v1/admin/receipts/{$id}");

    $response->assertOk();

    expect($response->json('data.receipt.total_cost_rial'))->toBe(6_000_000)
        ->and($response->json('data.receipt.lines.0.owner_name'))->toBe($this->owner->name);
});

it('refuses a receipt from someone without the receive permission', function (): void {
    // مدیر فروش موجودی را می‌بیند ولی رسید نمی‌زند.
    $salesManager = User::factory()->create();
    $salesManager->assignRole(Roles::SALES_MANAGER);

    $this->actingAs($salesManager)
        ->postJson('/api/v1/admin/receipts', [
            'lines' => [[
                'product_id' => $this->product->id,
                'owner_id' => $this->owner->id,
                'qty' => 1,
                'unit_cost_rial' => 1000,
            ]],
        ])
        ->assertForbidden();
});

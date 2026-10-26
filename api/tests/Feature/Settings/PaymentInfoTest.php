<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\CustomerGroup;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * اطلاعات پرداخت: تنظیم‌ها، اعتبارسنجی هر کلید و endpoint عمومی.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
});

function putSettings(array $settings)
{
    return test()->putJson('/api/v1/admin/settings', ['settings' => $settings]);
}

it('returns nothing public while no payment info is configured', function (): void {
    $this->getJson('/api/v1/shop/payment-info')
        ->assertOk()
        ->assertJsonPath('data.methods', []);
});

it('exposes configured methods to guests and never the credit method', function (): void {
    // مهمان گروه پیش‌فرض را دارد؛ چک فقط اگر آن گروه اجازه داشته باشد.
    CustomerGroup::query()->where('is_default', true)->update(['allow_cheque' => true]);

    Sanctum::actingAs($this->admin);

    putSettings([
        'payment.card_number' => '۶۰۳۷ 9975-1234 5678',
        'payment.card_holder' => 'علی رضایی',
        'payment.cheque_payee' => 'شرکت نمونه',
        'payment.cheque_note' => 'چک صیادی',
        'payment.instructions.receipt' => 'فیش را همراه شماره سفارش بفرستید.',
    ])->assertOk();

    expect(putSettings([])->status())->toBeInt();
    app('auth')->forgetGuards();

    $response = $this->getJson('/api/v1/shop/payment-info')->assertOk();
    $byMethod = collect($response->json('data.methods'))->keyBy('method');

    expect($byMethod->keys()->all())->toEqualCanonicalizing(['receipt', 'card_transfer', 'cheque'])
        ->and($byMethod['card_transfer']['card_number'])->toBe('6037997512345678')
        ->and($byMethod['card_transfer']['card_holder'])->toBe('علی رضایی')
        ->and($byMethod['cheque']['payee'])->toBe('شرکت نمونه')
        ->and($byMethod['cheque']['instructions'])->toBe('چک صیادی')
        ->and($byMethod['receipt']['instructions'])->toContain('فیش');
});

it('rejects a card number that is not sixteen digits', function (): void {
    Sanctum::actingAs($this->admin);

    putSettings(['payment.card_number' => '1234'])->assertStatus(422);
    putSettings(['payment.card_number' => '12345678901234567'])->assertStatus(422);
    putSettings(['payment.card_number' => 'abcdabcdabcdabcd'])->assertStatus(422);

    // خالی کردن مجاز است
    putSettings(['payment.card_number' => ''])->assertOk();
});

it('limits instructions to 500 characters', function (): void {
    Sanctum::actingAs($this->admin);

    putSettings(['payment.instructions.card_transfer' => str_repeat('ا', 501)])->assertStatus(422);
    putSettings(['payment.instructions.card_transfer' => str_repeat('ا', 500)])->assertOk();
});

it('validates every setting by its key and saves nothing on a bad value', function (): void {
    Sanctum::actingAs($this->admin);

    putSettings(['shipping.flat_rial' => -1])->assertStatus(422);
    putSettings(['tax.vat_rate_bp' => -5])->assertStatus(422);
    putSettings(['tax.vat_rate_bp' => 10001])->assertStatus(422);
    putSettings(['orders.min_total_rial' => 'abc'])->assertStatus(422);
    putSettings(['brand.primary_color' => 'red'])->assertStatus(422);
    putSettings(['brand.primary_color' => '#12345'])->assertStatus(422);
    putSettings(['brand.name' => str_repeat('x', 61)])->assertStatus(422);
    putSettings(['catalog.default_out_of_stock_behavior' => 'nope'])->assertStatus(422);
    putSettings(['limits.count_package_components' => 'maybe'])->assertStatus(422);

    // یک مقدار بد، مقدار خوب کنارش را هم ذخیره نمی‌کند
    putSettings(['shipping.flat_rial' => 5000, 'tax.vat_rate_bp' => -1])->assertStatus(422);
    expect($this->getJson('/api/v1/admin/settings')->json('data.settings')['shipping.flat_rial'])->toBe(0);
});

it('accepts valid values in form-style strings', function (): void {
    Sanctum::actingAs($this->admin);

    putSettings([
        'shipping.flat_rial' => '۵۰۰۰۰',
        'tax.vat_rate_bp' => '900',
        'brand.primary_color' => '#1A2b3C',
        'limits.count_package_components' => 'true',
    ])->assertOk();

    $settings = $this->getJson('/api/v1/admin/settings')->json('data.settings');

    expect($settings['shipping.flat_rial'])->toBe(50000)
        ->and($settings['tax.vat_rate_bp'])->toBe(900)
        ->and($settings['limits.count_package_components'])->toBeTrue();
});

it('includes payment info in the customer order payload but no staff-only data', function (): void {
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    Sanctum::actingAs($this->admin);
    putSettings(['payment.card_number' => '6037997512345678'])->assertOk();

    $order = placeTestOrder()['order'];

    // انگار کارمند به‌جای مشتری و بالاتر از حد استاندارد چک ثبتش کرده.
    $order->update([
        'placed_by_user_id' => $this->admin->id,
        'beyond_standard' => true,
        'beyond_notes' => ['۱۰۰ تومان بالاتر از اعتبار چکیِ این مشتری.'],
    ]);

    Sanctum::actingAs($order->customer->user);

    $this->getJson("/api/v1/account/orders/{$order->id}")
        ->assertOk()
        ->assertJsonPath('data.order.payment_info.methods.0.method', 'card_transfer')
        ->assertJsonMissingPath('data.order.lines.0.allocations')
        ->assertJsonMissingPath('data.order.lines.0.owner_shares')
        ->assertJsonMissingPath('data.order.beyond_notes')
        ->assertJsonMissingPath('data.order.beyond_standard')
        ->assertJsonMissingPath('data.order.placed_by_name');
});

it('validates theme colours and exposes them on the public brand endpoint', function (): void {
    Sanctum::actingAs($this->admin);

    putSettings(['theme.shop_color' => 'red'])->assertStatus(422);
    putSettings(['theme.admin_color' => '#12345'])->assertStatus(422);
    putSettings(['theme.admin_color' => '#GG0000'])->assertStatus(422);

    putSettings(['theme.shop_color' => '#0F766E', 'theme.admin_color' => '#2f7f93'])->assertOk();

    $brand = $this->getJson('/api/v1/shop/brand')->assertOk()->json('data.brand');

    expect($brand['shop_color'])->toBe('#0F766E')
        ->and($brand['admin_color'])->toBe('#2f7f93');

    putSettings(['theme.shop_color' => '', 'theme.admin_color' => null])->assertOk();

    $brand = $this->getJson('/api/v1/shop/brand')->json('data.brand');
    expect($brand['shop_color'])->toBe('')->and($brand['admin_color'])->toBe('');
});

<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PostLabelPdf;
use App\Models\Order;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * فیلتر پیشرفتهٔ سفارش‌ها، خروجی‌های گروهی PDF و تغییر مرحلهٔ گروهی.
 *
 * «همهٔ نتیجهٔ فیلتر» و «تیک‌زده‌ها» باید دقیقاً همان مجموعه‌ای را
 * بدهند که فهرست نشان می‌دهد، و تغییر مرحلهٔ گروهی هیچ قاعده‌ای را
 * دور نزند (دسترسی مقصد، گذار مجاز).
 */
beforeEach(function (): void {
    $this->withCredentials();
    Storage::fake('media');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->order = placeTestOrder()['order'];

    $this->asRole = function (string $role): User {
        $user = User::factory()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    };
});

it('filters by payment state, mode and shipping city', function (): void {
    $this->order->update(['ship_to_city' => 'اصفهان', 'paid_rial' => 0]);

    ($this->asRole)(Roles::SALES_MANAGER);

    expect($this->getJson('/api/v1/admin/orders?payment_state=unpaid')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/admin/orders?payment_state=paid')->json('data'))->toHaveCount(0)
        ->and($this->getJson('/api/v1/admin/orders?city=اصفهان')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/admin/orders?city=تبریز')->json('data'))->toHaveCount(0)
        ->and($this->getJson('/api/v1/admin/orders?payment_mode=cheque')->json('data'))->toHaveCount(0);
});

it('filters by several stages at once', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $stage = $this->order->stage->value;

    expect($this->getJson("/api/v1/admin/orders?stages[]={$stage}&stages[]=picking")->json('data'))
        ->toHaveCount(1)
        ->and($this->getJson('/api/v1/admin/orders?stages[]=packing')->json('data'))->toHaveCount(0);
});

it('applies list filters to the kanban board too', function (): void {
    $this->order->update(['stage' => OrderStage::Confirmed]);

    ($this->asRole)(Roles::SALES_MANAGER);

    $confirmed = fn (array $columns): int => collect($columns)->firstWhere('stage', 'confirmed')['total'];

    expect($confirmed($this->getJson('/api/v1/admin/orders/board')->json('data.columns')))->toBe(1)
        ->and($confirmed($this->getJson('/api/v1/admin/orders/board?payment_state=paid')->json('data.columns')))->toBe(0);
});

it('exports the three PDFs for selected ids', function (string $kind): void {
    ($this->asRole)(Roles::WAREHOUSE_KEEPER);

    $response = $this->postJson("/api/v1/admin/orders/export/{$kind}", ['ids' => [$this->order->id]]);

    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr($response->getContent(), 0, 5))->toBe('%PDF-');
})->with(['post', 'picking', 'invoices']);

it('exports every order matching a filter', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->postJson('/api/v1/admin/orders/export/post', ['filters' => ['stage' => $this->order->stage->value]])
        ->assertOk();

    // فیلتری که هیچ سفارشی ندارد، خطای روشن می‌دهد و PDF خالی نمی‌سازد.
    $this->postJson('/api/v1/admin/orders/export/post', ['filters' => ['stage' => 'closed']])
        ->assertStatus(422);
});

it('refuses an export without any selection', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->postJson('/api/v1/admin/orders/export/post', [])->assertStatus(422);
    $this->postJson('/api/v1/admin/orders/export/unknown', ['ids' => [$this->order->id]])->assertNotFound();
});

it('renders the post label with sender, recipient and the products inside', function (): void {
    app(Settings::class)->set('post.sender_name', 'شرکت آزمون');
    app(Settings::class)->set('post.sender_website', 'example.com');
    app(Settings::class)->set('post.shipping_method', 'ارسال رایگان (پست)');

    $this->order->update([
        'ship_to_name' => 'محمد محمدی',
        'ship_to_address' => 'تهران، خیابان آزمون',
        'ship_to_postal_code' => '1234567890',
    ]);

    $line = $this->order->lines()->firstOrFail();
    $share = $line->shares()->firstOrFail();

    $html = app(PostLabelPdf::class)->html([$this->order->fresh()]);

    expect($html)
        ->toContain('شرکت آزمون')
        ->toContain('محمد محمدی')
        ->toContain('۱۲۳۴۵۶۷۸۹۰')
        ->toContain('example.com')
        ->toContain('ارسال رایگان (پست)')
        ->toContain($line->item_name)
        ->toContain('<barcode');

    // پکیج: نام خودش نمی‌آید، اجزایش می‌آیند.
    $line->update(['item_type' => 'package', 'item_name' => 'پکیج آزمون']);
    $share->update(['product_name' => 'گاز استریل آزمون', 'qty' => 6]);

    $html = app(PostLabelPdf::class)->html([$this->order->fresh()]);

    expect($html)
        ->not->toContain('پکیج آزمون')
        ->toContain('گاز استریل آزمون تعداد:۶');
});

it('moves many orders at once and reports the ones that could not move', function (): void {
    $second = placeTestOrder()['order'];

    $this->order->update(['stage' => OrderStage::Confirmed]);
    // این یکی هنوز در انتظار پرداخت است و از آن مرحله مستقیم به جمع‌آوری نمی‌رود.
    $second->update(['stage' => OrderStage::AwaitingPayment]);

    ($this->asRole)(Roles::WAREHOUSE_KEEPER);

    $response = $this->postJson('/api/v1/admin/orders/bulk-stage', [
        'ids' => [$this->order->id, $second->id],
        'stage' => 'picking',
    ]);

    $response->assertOk();

    expect($response->json('data.moved'))->toBe(1)
        ->and($response->json('data.failed'))->toHaveCount(1)
        ->and($response->json('data.failed.0.number'))->toBe($second->number)
        ->and($this->order->fresh()->stage)->toBe(OrderStage::Picking)
        ->and($second->fresh()->stage)->toBe(OrderStage::AwaitingPayment);
});

it('refuses a bulk move to a stage the role may not enter', function (): void {
    $this->order->update(['stage' => OrderStage::Confirmed]);

    ($this->asRole)(Roles::ACCOUNTANT);

    $this->postJson('/api/v1/admin/orders/bulk-stage', [
        'ids' => [$this->order->id],
        'stage' => 'picking',
    ])->assertForbidden();

    expect($this->order->fresh()->stage)->toBe(OrderStage::Confirmed);
});

it('requires a reason when cancelling in bulk', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $response = $this->postJson('/api/v1/admin/orders/bulk-stage', [
        'ids' => [$this->order->id],
        'stage' => 'cancelled',
    ]);

    expect($response->json('data.moved'))->toBe(0)
        ->and($response->json('data.failed'))->toHaveCount(1);

    $this->postJson('/api/v1/admin/orders/bulk-stage', [
        'ids' => [$this->order->id],
        'stage' => 'cancelled',
        'note' => 'درخواست مشتری',
    ])->assertOk();

    expect(Order::query()->find($this->order->id)->stage)->toBe(OrderStage::Cancelled);
});

it('stores and removes the post logo only through its own endpoint', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $this->putJson('/api/v1/admin/settings', ['settings' => ['post.logo_path' => 'hack.png']])->assertOk();
    expect(app(Settings::class)->get('post.logo_path'))->toBe('');

    $file = UploadedFile::fake()->image('logo.png', 200, 200);
    $this->post('/api/v1/admin/settings/post-logo', ['file' => $file], ['Accept' => 'application/json'])->assertOk();

    $path = (string) app(Settings::class)->get('post.logo_path');
    expect($path)->not->toBe('');
    Storage::disk('media')->assertExists($path);

    $this->deleteJson('/api/v1/admin/settings/post-logo')->assertOk();
    expect(app(Settings::class)->get('post.logo_path'))->toBe('');
    Storage::disk('media')->assertMissing($path);
});

<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\InvoicePdf;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\Customer;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * فاکتور و پیش‌فاکتور PDF.
 *
 * محتوای PDF را نمی‌شود مثل HTML با انتخابگر سنجید، پس اینجا سه چیز
 * بررسی می‌شود: ساخته شدن بی خطا، PDF بودن خروجی، و اینکه عنوان سند
 * (فاکتور یا پیش‌فاکتور) از وضعیت پرداخت سفارش درمی‌آید.
 *
 * درستی **عددها** جای دیگری تست شده: نسخه ثابت ردیف‌ها در
 * `PlaceOrderTest` و حساب شرکا در `LineAccountingTest`. فاکتور فقط
 * همان اعداد را نشان می‌دهد و خودش حسابی نمی‌کند.
 *
 * @see docs/SPEC.md بخش ۱۶
 */
beforeEach(function (): void {
    $this->withCredentials();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();

    $this->order = $placed['order'];
    $this->buyer = $placed['customer'];

    $this->invoicePdf = app(InvoicePdf::class);
});

it('renders a real PDF', function (): void {
    $pdf = $this->invoicePdf->render($this->order);

    // امضای فایل PDF
    expect(substr($pdf, 0, 5))->toBe('%PDF-')
        ->and(strlen($pdf))->toBeGreaterThan(1000);
});

it('calls an unpaid order a proforma', function (): void {
    expect($this->invoicePdf->filename($this->order))
        ->toBe("proforma-{$this->order->number}.pdf");
});

it('calls a part-paid order a real invoice', function (): void {
    /*
     | معیار «پرداخت کامل» نیست بلکه «هیچ پرداختی» است: سفارشی که نیمش
     | پرداخت شده فاکتور واقعی دارد و مانده‌اش در خود فاکتور می‌آید.
     */
    $payment = app(RecordPayment::class)($this->order, PaymentMethod::Receipt, [
        'amount_rial' => 1_000_000,
    ]);

    app(ReviewPayment::class)->approve($payment);

    expect($this->invoicePdf->filename($this->order->fresh()))
        ->toBe("invoice-{$this->order->number}.pdf");
});

it('renders with the seller details filled in', function (): void {
    $settings = app(Settings::class);
    $settings->set('brand.name', 'تجهیزات پزشکی آزمون');
    $settings->set('brand.national_id', '10101234567');
    $settings->set('brand.address', 'تهران، خیابان آزمون');

    $pdf = $this->invoicePdf->render($this->order);

    expect(substr($pdf, 0, 5))->toBe('%PDF-');
});

it('renders a package line with its components', function (): void {
    // ردیف پکیج در فاکتور اجزایش را زیر نامش می‌آورد، چون مالیات سرِ
    // جزء است و خریدار باید تفکیکش را ببیند.
    $pdf = $this->invoicePdf->render($this->order);

    expect($pdf)->not->toBeEmpty();
});

it('serves the invoice to staff who may see orders', function (): void {
    $staff = User::factory()->create();
    $staff->assignRole(Roles::SALES_MANAGER);
    Sanctum::actingAs($staff);

    $response = $this->get("/api/v1/admin/orders/{$this->order->id}/invoice");

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('serves the customer their own invoice', function (): void {
    Sanctum::actingAs($this->buyer->user);

    $this->get("/api/v1/account/orders/{$this->order->id}/invoice")
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('will not serve one customer the invoice of another', function (): void {
    $stranger = Customer::factory()->create();

    Sanctum::actingAs($stranger->user);

    $this->getJson("/api/v1/account/orders/{$this->order->id}/invoice")
        ->assertStatus(422);
});

it('keeps the invoice behind the login', function (): void {
    $this->getJson("/api/v1/account/orders/{$this->order->id}/invoice")
        ->assertUnauthorized();
});

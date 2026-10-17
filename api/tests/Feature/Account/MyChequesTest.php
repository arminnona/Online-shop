<?php

declare(strict_types=1);

use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Laravel\Sanctum\Sanctum;

use function Tests\Feature\Ordering\placeTestOrder;

/**
 * «چک‌های من» در حساب مشتری.
 *
 * یادآوری پیامکی از قبل بود؛ این مسیر همان اطلاعات را در سایت هم
 * می‌گذارد، برای مشتری‌ای که پیامک را از دست داده.
 *
 * @see docs/SPEC.md بخش ۱۲
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $placed = placeTestOrder();
    $this->customer = $placed['customer'];
    $this->order = $placed['order'];

    // پرداخت مستقیم ساخته می‌شود و نه از راه `RecordPayment`: اینجا
    // رفتارِ **خواندن** فهرست آزموده می‌شود و ثبت پرداخت تست خودش را
    // دارد؛ عبور از آن مسیر فقط این تست را شکننده می‌کرد.
    $this->cheque = fn (array $attributes = []): Payment => Payment::query()->create([
        'order_id' => $this->order->id,
        'method' => PaymentMethod::Cheque,
        'status' => PaymentStatus::Approved,
        'amount_rial' => 5_000_000,
        // قید دیتابیس: چکِ بدون شماره و سررسید و وضعیت پذیرفته نمی‌شود.
        'cheque_number' => '1234',
        'cheque_bank' => 'ملی',
        'cheque_status' => ChequeStatus::Received,
        'cheque_due_date' => now()->addDays(10)->toDateString(),
        ...$attributes,
    ]);
});

it('refuses a user that is not a customer', function (): void {
    $this->getJson('/api/v1/account/cheques')->assertUnauthorized();
});

it('lists the cheques of the signed-in customer only', function (): void {
    ($this->cheque)(['amount_rial' => 5_000_000]);

    // چکِ یک مشتری دیگر نباید در فهرست این یکی بیاید.
    $other = placeTestOrder();
    Payment::query()->create([
        'order_id' => $other['order']->id,
        'method' => PaymentMethod::Cheque,
        'status' => PaymentStatus::Approved,
        'amount_rial' => 9_000_000,
        'cheque_number' => '5678',
        'cheque_status' => ChequeStatus::Received,
        'cheque_due_date' => now()->addDays(3)->toDateString(),
    ]);

    Sanctum::actingAs($this->customer->user);

    $response = $this->getJson('/api/v1/account/cheques')->assertOk();

    expect($response->json('data.cheques'))->toHaveCount(1)
        ->and($response->json('data.cheques.0.amount_rial'))->toBe(5_000_000)
        ->and($response->json('data.summary.open_count'))->toBe(1)
        ->and($response->json('data.summary.open_rial'))->toBe(5_000_000);
});

it('counts a past due date as overdue and says how many days', function (): void {
    ($this->cheque)(['cheque_due_date' => now()->subDays(4)->toDateString()]);

    Sanctum::actingAs($this->customer->user);

    $response = $this->getJson('/api/v1/account/cheques')->assertOk();

    expect($response->json('data.cheques.0.days_left'))->toBe(-4)
        ->and($response->json('data.summary.overdue_count'))->toBe(1);
});

it('keeps a cleared cheque in the list but out of the open total', function (): void {
    ($this->cheque)([
        'amount_rial' => 7_000_000,
        'cheque_status' => ChequeStatus::Cleared,
    ]);

    Sanctum::actingAs($this->customer->user);

    $response = $this->getJson('/api/v1/account/cheques')->assertOk();

    expect($response->json('data.cheques'))->toHaveCount(1)
        ->and($response->json('data.cheques.0.is_open'))->toBeFalse()
        ->and($response->json('data.summary.open_count'))->toBe(0)
        ->and($response->json('data.summary.open_rial'))->toBe(0);
});

it('leaves out a cheque the accountant rejected', function (): void {
    // چکِ ردشده پرداخت نیست؛ نشان دادنش یعنی مشتری فکر کند تسویه است.
    ($this->cheque)([
        'status' => PaymentStatus::Rejected,
        // قید دیتابیس: پرداخت ردشده بدون دلیل ثبت نمی‌شود.
        'reject_reason' => 'تصویر چک ناخواناست.',
    ]);

    Sanctum::actingAs($this->customer->user);

    expect($this->getJson('/api/v1/account/cheques')->json('data.cheques'))->toBe([]);
});

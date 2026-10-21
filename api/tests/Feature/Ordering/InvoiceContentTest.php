<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Ordering\InvoicePdf;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Models\User;
use App\Support\PersianWords;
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
 * محتوای فاکتور: فقط محاسبه (بدون پرداخت‌شده و مانده)، اطلاعات واریز روی
 * پیش‌فاکتور، مشخصات خریدار، لوگو و مهر با اندازهٔ دقیق.
 *
 * @see docs/INVOICE.md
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

    $this->approveOnePayment = function (): void {
        $payment = app(RecordPayment::class)($this->order, PaymentMethod::Receipt, ['amount_rial' => 1_000_000]);
        app(ReviewPayment::class)->approve($payment);
    };
});

it('is only a calculation: no paid or remaining amounts', function (): void {
    ($this->approveOnePayment)();

    $html = $this->invoicePdf->html($this->order->fresh());

    expect($html)->not->toContain('پرداخت‌شده')
        ->and($html)->not->toContain('مانده')
        ->and($html)->toContain('مبلغ کل فاکتور')
        ->and($html)->toContain('مبلغ به حروف');
});

it('prints the transfer details on a proforma only', function (): void {
    $settings = app(Settings::class);
    $settings->set('payment.card_number', '6219861936028124');
    $settings->set('payment.card_holder', 'آزمون');
    $settings->set('payment.bank_name', 'سامان');
    $settings->set('payment.account_number', '123.456.789');
    $settings->set('payment.sheba', 'IR120620000000302951234567');

    $proforma = $this->invoicePdf->html($this->order);

    expect($proforma)->toContain('6219-8619-3602-8124')
        ->and($proforma)->toContain('123.456.789')
        ->and($proforma)->toContain('IR120620000000302951234567')
        ->and($proforma)->toContain('سامان');

    ($this->approveOnePayment)();

    expect($this->invoicePdf->html($this->order->fresh()))->not->toContain('6219-8619-3602-8124');
});

it('shows the buyer national or economic code, the site address and the footer note', function (): void {
    $this->buyer->update(['national_id' => '0012345678', 'economic_code' => '411111111111']);

    $settings = app(Settings::class);
    $settings->set('brand.website', 'https://www.example.test/');
    $settings->set('invoice.footer_note', 'کالای فروخته‌شده تا ۷ روز قابل مرجوعی است.');

    $html = $this->invoicePdf->html($this->order->fresh());

    expect($html)->toContain('0012345678')
        ->and($html)->toContain('411111111111')
        ->and($html)->toContain('www.example.test')
        ->and($html)->toContain('کالای فروخته‌شده تا ۷ روز قابل مرجوعی است.');
});

it('sizes the logo and the stamp in exact millimetres inside their boxes', function (): void {
    Storage::fake('media');

    // تصویر بزرگ و پهن: بدون اندازهٔ صریح، mPDF با اندازهٔ واقعی چاپش می‌کرد.
    Storage::disk('media')->put('settings/logo.png', UploadedFile::fake()->image('logo.png', 1600, 400)->getContent());
    Storage::disk('media')->put('settings/stamp.png', UploadedFile::fake()->image('stamp.png', 900, 900)->getContent());

    $settings = app(Settings::class);
    $settings->set('post.logo_path', 'settings/logo.png');
    $settings->set('invoice.stamp_path', 'settings/stamp.png');

    $html = $this->invoicePdf->html($this->order);

    // لوگو ۱۶۰۰×۴۰۰ در قاب ۳۸×۱۶ ⟵ ۳۸×۹٫۵؛ مهر مربع ۹۰۰ در قاب ۳۰×۲۴ ⟵ ۲۴×۲۴.
    expect($html)->toContain('width: 38mm; height: 9.5mm;')
        ->and($html)->toContain('width: 24mm; height: 24mm;')
        ->and(substr($this->invoicePdf->render($this->order), 0, 5))->toBe('%PDF-');
});

it('spells numbers in words', function (): void {
    expect(PersianWords::number(1_250_000))->toBe('یک میلیون و دویست و پنجاه هزار')
        ->and(PersianWords::number(1000))->toBe('هزار')
        ->and(PersianWords::number(21))->toBe('بیست و یک');
});

describe('invoice settings', function (): void {
    beforeEach(function (): void {
        $admin = User::factory()->create();
        $admin->assignRole(Roles::SUPER_ADMIN);
        Sanctum::actingAs($admin);
    });

    it('stores and removes the stamp only through its own endpoint', function (): void {
        Storage::fake('media');

        $this->post('/api/v1/admin/settings/invoice-stamp', [
            'file' => UploadedFile::fake()->image('stamp.png', 300, 300),
        ])->assertOk();

        $path = app(Settings::class)->get('invoice.stamp_path');
        expect($path)->not->toBe('');

        // فرم تنظیم‌ها مسیر مهر را عوض نمی‌کند.
        $this->putJson('/api/v1/admin/settings', ['settings' => ['invoice.stamp_path' => 'evil.png']])->assertOk();
        expect(app(Settings::class)->get('invoice.stamp_path'))->toBe($path);

        $this->deleteJson('/api/v1/admin/settings/invoice-stamp')->assertOk();
        expect(app(Settings::class)->get('invoice.stamp_path'))->toBe('');
    });

    it('normalizes and validates the sheba', function (): void {
        $this->putJson('/api/v1/admin/settings', ['settings' => ['payment.sheba' => 'ir12 0620 0000 0030 2951 2345 67']])->assertOk();
        expect(app(Settings::class)->get('payment.sheba'))->toBe('IR120620000000302951234567');

        $this->putJson('/api/v1/admin/settings', ['settings' => ['payment.sheba' => 'IR123']])->assertUnprocessable();
    });
});

<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * صفحه‌های اطلاعاتی (OPEN_ISSUES P2): متن نمونهٔ پیش‌فرض دارند؛ خالی ذخیره شود، نیستند.
 */
it('serves every page with its default text, and hides one saved empty', function (): void {
    $this->getJson('/api/v1/shop/pages/nonsense')->assertNotFound();
    $this->getJson('/api/v1/shop/brand')->assertOk()->assertJsonCount(6, 'data.brand.pages');

    $this->getJson('/api/v1/shop/pages/terms')
        ->assertOk()
        ->assertJsonPath('data.page.title', 'قوانین و شرایط')
        ->assertJsonPath('data.page.contact', null);

    expect($this->getJson('/api/v1/shop/pages/faq')->json('data.page.body'))->toContain('## [');

    app(Settings::class)->set('pages.terms', '');

    $this->getJson('/api/v1/shop/pages/terms')->assertNotFound();
    $this->getJson('/api/v1/shop/brand')->assertJsonCount(5, 'data.brand.pages');
});

it('builds the contact page from the shop phone and address alone', function (): void {
    app(Settings::class)->set('pages.contact', '');
    app(Settings::class)->set('brand.phone', '02112345678');

    $this->getJson('/api/v1/shop/pages/contact')
        ->assertOk()
        ->assertJsonPath('data.page.contact.phone', '02112345678')
        ->assertJsonPath('data.page.body', '');
});

it('uploads an image for page text', function (): void {
    Storage::fake('media');
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->staff()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    $path = $this->post('/api/v1/admin/settings/page-image', [
        'file' => UploadedFile::fake()->image('shop.jpg', 800, 600),
    ], ['Accept' => 'application/json'])->assertCreated()->json('data.path');

    expect($path)->toStartWith('pages/');
    Storage::disk('media')->assertExists($path);
});

it('lets an admin save page text and the contact email', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $admin = User::factory()->staff()->create();
    $admin->assignRole(Roles::SUPER_ADMIN);
    Sanctum::actingAs($admin);

    $this->putJson('/api/v1/admin/settings', ['settings' => [
        'pages.about' => 'فروشگاه تجهیزات پزشکی از ۱۴۰۰.',
        'brand.email' => 'info@example.ir',
    ]])->assertOk();

    $this->putJson('/api/v1/admin/settings', ['settings' => ['brand.email' => 'not-an-email']])
        ->assertUnprocessable();

    expect(app(Settings::class)->get('pages.about'))->toBe('فروشگاه تجهیزات پزشکی از ۱۴۰۰.');
});

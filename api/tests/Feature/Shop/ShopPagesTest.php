<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\User;
use App\Support\Settings;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * صفحه‌های اطلاعاتی (OPEN_ISSUES P2): فقط صفحهٔ دارای متن وجود دارد.
 */
it('hides pages without text and lists only the written ones', function (): void {
    $this->getJson('/api/v1/shop/pages/terms')->assertNotFound();
    $this->getJson('/api/v1/shop/pages/nonsense')->assertNotFound();
    $this->getJson('/api/v1/shop/brand')->assertOk()->assertJsonPath('data.brand.pages', []);

    $settings = app(Settings::class);
    $settings->set('pages.terms', "## ثبت سفارش\n\nسفارش پس از پرداخت ارسال می‌شود.");

    $this->getJson('/api/v1/shop/pages/terms')
        ->assertOk()
        ->assertJsonPath('data.page.title', 'قوانین و شرایط')
        ->assertJsonPath('data.page.contact', null);

    $this->getJson('/api/v1/shop/brand')
        ->assertJsonPath('data.brand.pages', [['slug' => 'terms', 'title' => 'قوانین و شرایط']]);
});

it('builds the contact page from the shop phone and address alone', function (): void {
    app(Settings::class)->set('brand.phone', '02112345678');

    $this->getJson('/api/v1/shop/pages/contact')
        ->assertOk()
        ->assertJsonPath('data.page.contact.phone', '02112345678')
        ->assertJsonPath('data.page.body', '');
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

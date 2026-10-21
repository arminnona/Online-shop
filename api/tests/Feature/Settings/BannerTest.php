<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\Banner;
use App\Models\Category;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * بنرهای صفحهٔ اصلی: افزودن با دو تصویر، ویرایش، حذف، ترتیب،
 * پیشنهاد لینک و آنچه فروشگاه می‌بیند.
 */
beforeEach(function (): void {
    Storage::fake('media');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
});

function bannerImage(int $width = 1200, int $height = 450): UploadedFile
{
    return UploadedFile::fake()->image('banner.png', $width, $height);
}

it('creates a banner with desktop and mobile images and a link', function (): void {
    Sanctum::actingAs($this->admin);

    $response = $this->post('/api/v1/admin/settings/banners', [
        'desktop' => bannerImage(),
        'mobile' => bannerImage(600, 300),
        'title' => 'جشنواره پاییز',
        'link' => '/categories/navar',
        'is_active' => '1',
    ], ['Accept' => 'application/json']);

    $response->assertCreated()
        ->assertJsonPath('data.banner.title', 'جشنواره پاییز')
        ->assertJsonPath('data.banner.link', '/categories/navar')
        ->assertJsonPath('data.banner.desktop.width', 1200)
        ->assertJsonPath('data.banner.mobile.width', 600);

    $banner = Banner::query()->sole();
    Storage::disk('media')->assertExists($banner->desktop_path);
    Storage::disk('media')->assertExists((string) $banner->mobile_path);
});

it('refuses a javascript or bare link', function (string $link): void {
    Sanctum::actingAs($this->admin);

    $this->post('/api/v1/admin/settings/banners', [
        'desktop' => bannerImage(),
        'link' => $link,
    ], ['Accept' => 'application/json'])->assertUnprocessable();
})->with(['javascript:alert(1)', 'categories/x', '//evil.example']);

it('replaces an image, drops the mobile one and removes old files', function (): void {
    Sanctum::actingAs($this->admin);

    $this->post('/api/v1/admin/settings/banners', [
        'desktop' => bannerImage(),
        'mobile' => bannerImage(600, 300),
    ], ['Accept' => 'application/json'])->assertCreated();

    $banner = Banner::query()->sole();
    $oldDesktop = $banner->desktop_path;
    $oldMobile = (string) $banner->mobile_path;

    $this->post("/api/v1/admin/settings/banners/{$banner->id}", [
        'desktop' => bannerImage(1400, 500),
        'remove_mobile' => '1',
        'link' => 'https://example.com/sale',
        'is_active' => '0',
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.banner.desktop.width', 1400)
        ->assertJsonPath('data.banner.mobile', null)
        ->assertJsonPath('data.banner.is_active', false);

    Storage::disk('media')->assertMissing($oldDesktop);
    Storage::disk('media')->assertMissing($oldMobile);
});

it('deletes a banner with its files', function (): void {
    Sanctum::actingAs($this->admin);

    $this->post('/api/v1/admin/settings/banners', ['desktop' => bannerImage()], ['Accept' => 'application/json']);
    $banner = Banner::query()->sole();

    $this->deleteJson("/api/v1/admin/settings/banners/{$banner->id}")->assertNoContent();

    expect(Banner::query()->count())->toBe(0);
    Storage::disk('media')->assertMissing($banner->desktop_path);
});

it('reorders banners', function (): void {
    Sanctum::actingAs($this->admin);

    [$first, $second, $third] = Banner::factory()->count(3)->sequence(
        ['sort' => 1],
        ['sort' => 2],
        ['sort' => 3],
    )->create();

    $this->putJson('/api/v1/admin/settings/banners/order', ['ids' => [$third->id, $first->id, $second->id]])
        ->assertOk();

    expect(Banner::query()->ordered()->pluck('id')->all())->toBe([$third->id, $first->id, $second->id]);
});

it('suggests pages and categories as links', function (): void {
    Sanctum::actingAs($this->admin);

    Category::factory()->create(['name' => 'ویلچر', 'slug' => 'wheelchair', 'is_active' => true]);

    $options = $this->getJson('/api/v1/admin/settings/banners/link-options?q=ویلچر')->json('data.options');

    expect(collect($options)->pluck('href')->all())->toContain('/categories/wheelchair');

    $all = $this->getJson('/api/v1/admin/settings/banners/link-options')->json('data.options');

    expect(collect($all)->pluck('href')->all())->toContain('/cheque');
});

it('shows only active banners on the home page, in order', function (): void {
    Banner::factory()->create(['title' => 'دوم', 'sort' => 2]);
    Banner::factory()->create(['title' => 'اول', 'sort' => 1]);
    Banner::factory()->inactive()->create(['title' => 'خاموش', 'sort' => 0]);

    $banners = $this->getJson('/api/v1/shop/home')->json('data.banners');

    expect(collect($banners)->pluck('title')->all())->toBe(['اول', 'دوم'])
        ->and($banners[0]['desktop']['url'])->toContain('banner/')
        ->and($banners[0]['mobile'])->toBeNull();
});

it('keeps banner management for settings managers only', function (): void {
    $clerk = User::factory()->staff()->create();
    $clerk->assignRole(Roles::SHIPPING_CLERK);
    Sanctum::actingAs($clerk);

    $this->getJson('/api/v1/admin/settings/banners')->assertForbidden();
});

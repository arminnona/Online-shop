<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Media\ImageStore;
use App\Domain\Media\MediaLibrary;
use App\Models\Category;
use App\Models\Media;
use App\Models\Package;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * آپلود تصویر محصول، پکیج و دسته.
 *
 * دیسک `media` جعلی می‌شود تا فایل‌های تست در `public/files` نصب واقعی
 * نمانند. دیسک جعلی لاراول هم محلی است، پس `path()` مسیر واقعی می‌دهد و
 * GD می‌تواند روی آن بنویسد — چیزی که `ImageStore` لازم دارد.
 *
 * @see docs/SPEC.md بخش ۴
 */
beforeEach(function (): void {
    Storage::fake('media');

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($this->admin);

    $this->product = Product::factory()->create([
        'name' => 'دستگاه تست',
        'unit_id' => Unit::query()->value('id'),
    ]);

    $this->upload = function (array $files, array $extra = []): TestResponse {
        return $this->post(
            "/api/v1/admin/media/product/{$this->product->id}",
            ['images' => $files] + $extra,
        );
    };
});

it('stores an image and makes the first one primary', function (): void {
    $response = ($this->upload)([UploadedFile::fake()->image('front.jpg', 900, 600)])
        ->assertCreated();

    $media = $response->json('data.media');

    expect($media)->toHaveCount(1)
        ->and($media[0]['is_primary'])->toBeTrue()
        ->and($media[0]['width'])->toBe(900)
        ->and($media[0]['height'])->toBe(600)
        ->and($media[0]['size_bytes'])->toBeGreaterThan(0);

    // مسیر از نام مستعار چندریختی و شناسه ساخته می‌شود.
    $path = Media::query()->firstOrFail()->path;

    expect($path)->toStartWith("product/{$this->product->id}/");
    Storage::disk('media')->assertExists($path);
});

it('writes a thumbnail next to the image', function (): void {
    ($this->upload)([UploadedFile::fake()->image('wide.jpg', 1200, 800)])->assertCreated();

    $media = Media::query()->firstOrFail();

    Storage::disk('media')->assertExists(ImageStore::thumbPathFor($media->path));

    // بندانگشتی باید واقعاً کوچک‌تر باشد، وگرنه بی‌فایده است.
    $thumbSize = getimagesize(Storage::disk('media')->path(ImageStore::thumbPathFor($media->path)));

    expect($thumbSize)->not->toBeFalse()
        ->and($thumbSize[0])->toBe(400)
        ->and($thumbSize[1])->toBe(267);
});

it('shrinks an image larger than the maximum side', function (): void {
    ($this->upload)([UploadedFile::fake()->image('huge.jpg', 3000, 1500)])->assertCreated();

    $media = Media::query()->firstOrFail();

    // بزرگ‌ترین ضلع به ۱۶۰۰ می‌رسد و نسبت حفظ می‌شود.
    expect($media->width)->toBe(1600)
        ->and($media->height)->toBe(800);
});

it('leaves a small image at its own size', function (): void {
    ($this->upload)([UploadedFile::fake()->image('small.png', 300, 200)])->assertCreated();

    expect(Media::query()->firstOrFail()->width)->toBe(300);
});

it('accepts several images in one request', function (): void {
    $response = ($this->upload)([
        UploadedFile::fake()->image('a.jpg', 800, 800),
        UploadedFile::fake()->image('b.png', 800, 800),
        UploadedFile::fake()->image('c.webp', 800, 800),
    ])->assertCreated();

    $media = $response->json('data.media');

    expect($media)->toHaveCount(3)
        // فقط اولی اصلی است.
        ->and(array_column($media, 'is_primary'))->toBe([true, false, false]);
});

it('refuses a file that is not an image', function (): void {
    ($this->upload)([UploadedFile::fake()->create('catalog.pdf', 50, 'application/pdf')])
        ->assertStatus(422);

    expect(Media::query()->count())->toBe(0);
});

it('refuses going past the per-item cap', function (): void {
    $library = app(MediaLibrary::class);

    for ($i = 0; $i < MediaLibrary::MAX_PER_ITEM; $i++) {
        $library->add($this->product, UploadedFile::fake()->image("x{$i}.jpg", 100, 100));
    }

    $response = ($this->upload)([UploadedFile::fake()->image('one-too-many.jpg', 100, 100)])
        ->assertStatus(422);

    expect($response->json('code'))->toBe(ErrorCode::UPLOAD_INVALID)
        ->and(Media::query()->count())->toBe(MediaLibrary::MAX_PER_ITEM);
});

it('moves the primary flag without ever leaving two', function (): void {
    ($this->upload)([
        UploadedFile::fake()->image('a.jpg', 100, 100),
        UploadedFile::fake()->image('b.jpg', 100, 100),
    ])->assertCreated();

    $second = Media::query()->orderByDesc('id')->firstOrFail();

    $this->patchJson("/api/v1/admin/media/{$second->id}", ['is_primary' => true])
        ->assertOk();

    expect(Media::query()->where('is_primary', true)->pluck('id')->all())
        ->toBe([$second->id]);
});

it('promotes the next image when the primary one is deleted', function (): void {
    ($this->upload)([
        UploadedFile::fake()->image('a.jpg', 100, 100),
        UploadedFile::fake()->image('b.jpg', 100, 100),
    ])->assertCreated();

    [$first, $second] = Media::query()->orderBy('id')->get()->all();

    $this->deleteJson("/api/v1/admin/media/{$first->id}")->assertOk();

    // کالا بی‌تصویر اصلی نمی‌ماند.
    expect(Media::query()->firstOrFail()->id)->toBe($second->id)
        ->and(Media::query()->firstOrFail()->is_primary)->toBeTrue();
});

it('takes both files off the disk when an image is deleted', function (): void {
    ($this->upload)([UploadedFile::fake()->image('a.jpg', 100, 100)])->assertCreated();

    $media = Media::query()->firstOrFail();
    $path = $media->path;

    $this->deleteJson("/api/v1/admin/media/{$media->id}")->assertOk();

    Storage::disk('media')->assertMissing($path);
    Storage::disk('media')->assertMissing(ImageStore::thumbPathFor($path));
});

it('reorders the images', function (): void {
    ($this->upload)([
        UploadedFile::fake()->image('a.jpg', 100, 100),
        UploadedFile::fake()->image('b.jpg', 100, 100),
        UploadedFile::fake()->image('c.jpg', 100, 100),
    ])->assertCreated();

    $ids = Media::query()->orderBy('id')->pluck('id')->all();
    $wanted = [$ids[2], $ids[0], $ids[1]];

    $response = $this->postJson(
        "/api/v1/admin/media/product/{$this->product->id}/reorder",
        ['ids' => $wanted],
    )->assertOk();

    expect(array_column($response->json('data.media'), 'id'))->toBe($wanted);
});

it('ignores an id that belongs to another item when reordering', function (): void {
    $other = Product::factory()->create(['unit_id' => Unit::query()->value('id')]);

    ($this->upload)([UploadedFile::fake()->image('a.jpg', 100, 100)])->assertCreated();
    app(MediaLibrary::class)->add($other, UploadedFile::fake()->image('b.jpg', 100, 100));

    [$mine, $theirs] = Media::query()->orderBy('id')->get()->all();

    $this->postJson(
        "/api/v1/admin/media/product/{$this->product->id}/reorder",
        ['ids' => [$theirs->id, $mine->id]],
    )->assertOk();

    // تصویر کالای دیگر دست‌نخورده می‌ماند.
    expect($theirs->fresh()->sort)->toBe($theirs->sort);
});

it('saves the alt text', function (): void {
    ($this->upload)(
        [UploadedFile::fake()->image('a.jpg', 100, 100)],
        ['alt' => 'نمای روبه‌رو'],
    )->assertCreated();

    $media = Media::query()->firstOrFail();

    expect($media->alt)->toBe('نمای روبه‌رو');

    $this->patchJson("/api/v1/admin/media/{$media->id}", ['alt' => 'نمای کنار'])->assertOk();

    expect($media->fresh()->alt)->toBe('نمای کنار');
});

it('accepts images for a package and for a category', function (): void {
    $package = Package::factory()->create();
    $category = Category::factory()->create();

    $this->post("/api/v1/admin/media/package/{$package->id}", [
        'images' => [UploadedFile::fake()->image('p.jpg', 100, 100)],
    ])->assertCreated();

    $this->post("/api/v1/admin/media/category/{$category->id}", [
        'images' => [UploadedFile::fake()->image('c.jpg', 100, 100)],
    ])->assertCreated();

    expect($package->media()->count())->toBe(1)
        ->and($category->media()->count())->toBe(1);
});

it('refuses an item type that cannot hold images', function (): void {
    $this->post('/api/v1/admin/media/receipt/1', [
        'images' => [UploadedFile::fake()->image('a.jpg', 100, 100)],
    ])->assertStatus(422);
});

it('keeps the upload behind the catalog edit permission', function (): void {
    $plain = User::factory()->staff()->create();
    $plain->assignRole(Roles::SHIPPING_CLERK);

    $this->actingAs($plain);

    $this->post("/api/v1/admin/media/product/{$this->product->id}", [
        'images' => [UploadedFile::fake()->image('a.jpg', 100, 100)],
    ])->assertForbidden();
});

it('sends only the primary image with the product list', function (): void {
    /*
     | فهرست نباید گالری کامل را بگیرد: صفحه ۲۴تایی با ۱۰ تصویر برای هر
     | کالا، ۲۴۰ ردیف می‌شود تا ۲۴ بندانگشتی نشان داده شود.
     */
    app(MediaLibrary::class)->add($this->product, UploadedFile::fake()->image('a.jpg', 100, 100));
    app(MediaLibrary::class)->add($this->product, UploadedFile::fake()->image('b.jpg', 100, 100));

    $response = $this->getJson('/api/v1/admin/products')->assertOk();

    $row = collect($response->json('data'))
        ->firstWhere('id', $this->product->id);

    expect($row['primary_image'])->not->toBeNull()
        ->and($row['primary_image']['is_primary'])->toBeTrue()
        // گالری کامل در فهرست نمی‌آید.
        ->and($row)->not->toHaveKey('media');
});

it('reports no primary image for a product without one', function (): void {
    $row = collect($this->getJson('/api/v1/admin/products')->json('data'))
        ->firstWhere('id', $this->product->id);

    expect($row['primary_image'])->toBeNull();
});

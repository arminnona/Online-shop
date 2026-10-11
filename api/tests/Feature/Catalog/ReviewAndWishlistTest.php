<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\ReviewStatus;
use App\Domain\Identity\Roles;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\Package;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;

/**
 * نظرات محصول و پکیج (با تأیید ادمین) و علاقه‌مندی‌ها — خواسته کاربر،
 * ۱۴۰۵/۰۷/۱۲.
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(RolesAndPermissionsSeeder::class);

    $this->customer = Customer::factory()->create();
    $this->product = Product::factory()->create(['status' => ProductStatus::Active]);
});

it('lets a logged-in customer submit a review that starts pending and hidden', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product',
        'item_id' => $this->product->id,
        'rating' => 5,
        'body' => 'عالی بود.',
    ])->assertCreated();

    expect(Review::query()->first()->status)->toBe(ReviewStatus::Pending);

    $this->getJson("/api/v1/shop/products/{$this->product->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.count', 0);
});

it('replaces the previous review instead of stacking a second one', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product', 'item_id' => $this->product->id, 'rating' => 2,
    ])->assertCreated();

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product', 'item_id' => $this->product->id, 'rating' => 4,
    ])->assertCreated();

    expect(Review::query()->count())->toBe(1)
        ->and(Review::query()->first()->rating)->toBe(4);
});

it('only shows an approved review in the shop, with its average', function (): void {
    $review = Review::query()->create([
        'reviewable_type' => 'product',
        'reviewable_id' => $this->product->id,
        'customer_id' => $this->customer->id,
        'rating' => 4,
        'body' => 'خوب بود.',
        'status' => ReviewStatus::Pending,
    ]);

    $this->getJson("/api/v1/shop/products/{$this->product->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.count', 0);

    $review->update(['status' => ReviewStatus::Approved]);

    $this->getJson("/api/v1/shop/products/{$this->product->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.count', 1)
        ->assertJsonPath('data.average', 4);
});

it('also lets a customer review a package, separately from products', function (): void {
    $package = Package::factory()->create(['status' => ProductStatus::Active]);

    Sanctum::actingAs($this->customer->user);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'package', 'item_id' => $package->id, 'rating' => 5,
    ])->assertCreated();

    $review = Review::query()->first();
    $review->update(['status' => ReviewStatus::Approved]);

    $this->getJson("/api/v1/shop/packages/{$package->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.count', 1);

    // روی محصول عادی که جدا مانده باید صفر بماند.
    $this->getJson("/api/v1/shop/products/{$this->product->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.count', 0);
});

it('lets an admin with reviews.moderate approve a pending review', function (): void {
    $review = Review::query()->create([
        'reviewable_type' => 'product',
        'reviewable_id' => $this->product->id,
        'customer_id' => $this->customer->id,
        'rating' => 3,
        'status' => ReviewStatus::Pending,
    ]);

    $staff = User::factory()->create(['type' => 'staff']);
    $staff->assignRole(Role::findOrCreate(Roles::SALES_MANAGER));

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertOk();

    expect($review->fresh()->status)->toBe(ReviewStatus::Approved);
});

it('blocks a staff member without reviews.moderate from approving', function (): void {
    $review = Review::query()->create([
        'reviewable_type' => 'product',
        'reviewable_id' => $this->product->id,
        'customer_id' => $this->customer->id,
        'rating' => 3,
        'status' => ReviewStatus::Pending,
    ]);

    $staff = User::factory()->create(['type' => 'staff']);
    $staff->assignRole(Role::findOrCreate(Roles::SHIPPING_CLERK));

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/admin/reviews/{$review->id}/approve")->assertForbidden();
});

it('lets a customer like and unlike a product', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->postJson("/api/v1/account/wishlist/{$this->product->id}")->assertOk();

    $this->getJson('/api/v1/account/wishlist')
        ->assertOk()
        ->assertJsonCount(1, 'data.items');

    $this->deleteJson("/api/v1/account/wishlist/{$this->product->id}")->assertOk();

    $this->getJson('/api/v1/account/wishlist')
        ->assertOk()
        ->assertJsonCount(0, 'data.items');
});

it('shows is_wishlisted true on the product page once liked', function (): void {
    Sanctum::actingAs($this->customer->user);

    $this->postJson("/api/v1/account/wishlist/{$this->product->id}")->assertOk();

    $this->getJson("/api/v1/shop/products/{$this->product->slug}")
        ->assertOk()
        ->assertJsonPath('data.product.is_wishlisted', true);
});

it('answers 403, not 500, when a staff user without a customer profile reviews or likes', function (): void {
    $staff = User::factory()->staff()->create();

    Sanctum::actingAs($staff);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product', 'item_id' => $this->product->id, 'rating' => 5,
    ])->assertForbidden();

    $this->postJson("/api/v1/account/wishlist/{$this->product->id}")->assertForbidden();
    $this->getJson('/api/v1/account/wishlist')->assertForbidden();
});

it('answers 404 for a product that is inactive or hidden from the customer group', function (): void {
    Sanctum::actingAs($this->customer->user);

    $draft = Product::factory()->create(['status' => ProductStatus::Draft]);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product', 'item_id' => $draft->id, 'rating' => 5,
    ])->assertNotFound();
    $this->postJson("/api/v1/account/wishlist/{$draft->id}")->assertNotFound();

    $otherGroup = CustomerGroup::factory()->create();
    $hidden = Product::factory()->create(['status' => ProductStatus::Active]);
    $hidden->visibilityRules()->create(['group_id' => $otherGroup->id]);

    $this->postJson('/api/v1/account/reviews', [
        'item_type' => 'product', 'item_id' => $hidden->id, 'rating' => 5,
    ])->assertNotFound();
    $this->postJson("/api/v1/account/wishlist/{$hidden->id}")->assertNotFound();
});

it('shows a masked display name on the public review list', function (): void {
    $this->customer->user->update(['name' => 'علی رضایی']);
    $this->customer->update(['invoice_name' => 'شرکت بزرگ دارویی']);

    Review::query()->create([
        'reviewable_type' => 'product',
        'reviewable_id' => $this->product->id,
        'customer_id' => $this->customer->id,
        'rating' => 5,
        'status' => ReviewStatus::Approved,
    ]);

    $this->getJson("/api/v1/shop/products/{$this->product->slug}/reviews")
        ->assertOk()
        ->assertJsonPath('data.reviews.0.customer_name', 'علی ر.');
});

it('validates the admin review status filter and returns top level pagination meta', function (): void {
    $staff = User::factory()->staff()->create();
    $staff->assignRole(Role::findOrCreate(Roles::SALES_MANAGER));
    Sanctum::actingAs($staff);

    $this->getJson('/api/v1/admin/reviews?status=bogus')->assertStatus(422);

    Review::query()->create([
        'reviewable_type' => 'product',
        'reviewable_id' => $this->product->id,
        'customer_id' => $this->customer->id,
        'rating' => 3,
        'status' => ReviewStatus::Pending,
    ]);

    $response = $this->getJson('/api/v1/admin/reviews')->assertOk();

    expect($response->json('data.0.rating'))->toBe(3)
        ->and($response->json('meta.total'))->toBe(1)
        ->and($response->json('meta.last_page'))->toBe(1);
});

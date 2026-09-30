<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
});

it('turns a guest away from the category endpoints', function (): void {
    expect($this->getJson('/api/v1/admin/categories'))
        ->toBeApiError(ErrorCode::UNAUTHENTICATED, 401);
});

it('turns away a signed-in user without the catalog permission', function (): void {
    $customer = User::factory()->create();
    $customer->assignRole(Roles::CUSTOMER);

    $this->actingAs($customer);

    // دسترسی سمت API بررسی می‌شود، نه با پنهان کردن دکمه در فرانت.
    $this->getJson('/api/v1/admin/categories')->assertForbidden();
});

it('lets a product operator read and edit but not delete', function (): void {
    $operator = User::factory()->staff()->create();
    $operator->assignRole(Roles::PRODUCT_OPERATOR);

    $this->actingAs($operator);

    $this->getJson('/api/v1/admin/categories')->assertOk();

    $created = $this->postJson('/api/v1/admin/categories', ['name' => 'دسته تازه'])
        ->assertCreated();

    $this->deleteJson('/api/v1/admin/categories/'.$created->json('data.category.id'))
        ->assertForbidden();
});

it('creates a category and derives the slug', function (): void {
    $this->actingAs($this->admin);

    $this->postJson('/api/v1/admin/categories', [
        'name' => 'تجهیزات تشخیصی',
    ])->assertCreated()
        ->assertJsonPath('data.category.slug', 'تجهیزات-تشخیصی')
        ->assertJsonPath('data.category.is_active', true)
        ->assertJsonPath('data.category.parent_id', null);
});

it('returns the whole tree with a product count', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();
    Product::factory()->inCategory($child)->count(2)->create();

    $this->actingAs($this->admin);

    $response = $this->getJson('/api/v1/admin/categories')->assertOk();

    expect($response->json('meta.total'))->toBe(2);

    $rows = collect($response->json('data'))->keyBy('id');
    expect($rows[$child->id]['products_count'])->toBe(2);
    expect($rows[$root->id]['products_count'])->toBe(0);
});

it('refuses to move a category under its own descendant', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();

    $this->actingAs($this->admin);

    $response = $this->putJson('/api/v1/admin/categories/'.$root->id, [
        'name' => $root->name,
        'parent_id' => $child->id,
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
    expect($response->json('errors.parent_id'))->not->toBeEmpty();
});

it('explains why a category with children cannot be deleted', function (): void {
    $root = Category::factory()->create();
    Category::factory()->under($root)->create();

    $this->actingAs($this->admin);

    $response = $this->deleteJson('/api/v1/admin/categories/'.$root->id);

    expect($response)->toBeApiError(ErrorCode::CONFLICT, 409);
    expect($response->json('message'))->toContain('زیرمجموعه');
});

it('explains why a category with products cannot be deleted', function (): void {
    $category = Category::factory()->create();
    Product::factory()->inCategory($category)->create();

    $this->actingAs($this->admin);

    $response = $this->deleteJson('/api/v1/admin/categories/'.$category->id);

    expect($response)->toBeApiError(ErrorCode::CONFLICT, 409);
    expect($response->json('message'))->toContain('محصول');
});

it('deletes an empty leaf category', function (): void {
    $category = Category::factory()->create();

    $this->actingAs($this->admin);

    $this->deleteJson('/api/v1/admin/categories/'.$category->id)->assertNoContent();

    expect(Category::query()->count())->toBe(0);
});

it('saves a new display order in one request', function (): void {
    $a = Category::factory()->create(['sort' => 0]);
    $b = Category::factory()->create(['sort' => 1]);

    $this->actingAs($this->admin);

    $this->postJson('/api/v1/admin/categories/reorder', [
        'items' => [
            ['id' => $a->id, 'sort' => 10],
            ['id' => $b->id, 'sort' => 5],
        ],
    ])->assertNoContent();

    expect($a->fresh()->sort)->toBe(10);
    expect($b->fresh()->sort)->toBe(5);
});

it('lists own, inherited and effective attributes separately', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();

    AttributeDefinition::factory()->for($root)->create(['key' => 'brand']);
    AttributeDefinition::factory()->for($child)->create(['key' => 'size']);

    $this->actingAs($this->admin);

    $response = $this->getJson('/api/v1/admin/categories/'.$child->id.'/attributes')->assertOk();

    expect(collect($response->json('data.own'))->pluck('key')->all())->toBe(['size']);
    // فرم محصول به فهرست «موثر» نیاز دارد، وگرنه مشخصه دسته والد جا می‌ماند.
    expect(collect($response->json('data.effective'))->pluck('key')->all())
        ->toBe(['brand', 'size']);
});

it('creates a select attribute and derives its key', function (): void {
    $category = Category::factory()->create();

    $this->actingAs($this->admin);

    $this->postJson('/api/v1/admin/categories/'.$category->id.'/attributes', [
        'name' => 'جنس',
        'type' => 'select',
        'options' => ['پلاستیک', 'فلز'],
        'is_required' => true,
        'is_filterable' => true,
    ])->assertCreated()
        ->assertJsonPath('data.attribute.key', 'جنس')
        ->assertJsonPath('data.attribute.is_required', true);
});

it('refuses a select attribute with no options', function (): void {
    $category = Category::factory()->create();

    $this->actingAs($this->admin);

    // «انتخاب از لیست» بدون گزینه یعنی فرمی که هیچ‌وقت پر نمی‌شود.
    $response = $this->postJson('/api/v1/admin/categories/'.$category->id.'/attributes', [
        'name' => 'جنس',
        'type' => 'select',
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

it('clears the options when the type stops needing them', function (): void {
    $category = Category::factory()->create();
    $attribute = AttributeDefinition::factory()->for($category)->select(['الف', 'ب'])->create();

    $this->actingAs($this->admin);

    $this->putJson(
        '/api/v1/admin/categories/'.$category->id.'/attributes/'.$attribute->id,
        ['name' => $attribute->name, 'type' => 'text'],
    )->assertOk()->assertJsonPath('data.attribute.options', null);
});

it('never changes the key of an existing attribute', function (): void {
    $category = Category::factory()->create();
    $attribute = AttributeDefinition::factory()->for($category)->create(['key' => 'brand']);

    $this->actingAs($this->admin);

    // مقدار مشخصه‌ها در jsonb محصول با همین کلید ذخیره شده؛ تغییر کلید
    // آن‌ها را بی‌صاحب می‌کند.
    $this->putJson(
        '/api/v1/admin/categories/'.$category->id.'/attributes/'.$attribute->id,
        ['name' => 'برند تازه', 'type' => 'text', 'key' => 'something-else'],
    )->assertOk()->assertJsonPath('data.attribute.key', 'brand');
});

it('sends an inherited attribute back to the category that owns it', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();
    $attribute = AttributeDefinition::factory()->for($root)->create();

    $this->actingAs($this->admin);

    $response = $this->putJson(
        '/api/v1/admin/categories/'.$child->id.'/attributes/'.$attribute->id,
        ['name' => 'تغییر از دسته فرزند', 'type' => 'text'],
    );

    expect($response)->toBeApiError(ErrorCode::CONFLICT, 409);
    expect($response->json('meta.owner_category_id'))->toBe($root->id);
});

it('refuses two attributes with the same key in one category', function (): void {
    $category = Category::factory()->create();
    AttributeDefinition::factory()->for($category)->create(['key' => 'brand']);

    $this->actingAs($this->admin);

    $response = $this->postJson('/api/v1/admin/categories/'.$category->id.'/attributes', [
        'name' => 'برند دیگر',
        'key' => 'brand',
        'type' => 'text',
    ]);

    expect($response)->toBeApiError(ErrorCode::VALIDATION_FAILED, 422);
});

<?php

declare(strict_types=1);

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Identity\Roles;
use App\Domain\Inventory\AllocationStrategyType;
use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;

/**
 * ویرایش گروهی محصول.
 *
 * دو قاعده‌ای که این فایل می‌سنجد و بقیه از آن‌ها درمی‌آیند:
 *
 *   ۱. **فیلدی که نیامده دست نمی‌خورد.** تفاوت «null بفرست» و «نفرست»
 *      معنادار است.
 *   ۲. **نیمه‌اعمال نمی‌شود.** محصولی که تغییر ناقصش می‌کند رد و
 *      گزارش می‌شود، نه اینکه ناقص ذخیره شود.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->admin = User::factory()->staff()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);
    $this->actingAs($this->admin);

    $this->unit = Unit::query()->where('name', 'عدد')->firstOrFail();
    $this->category = Category::factory()->create(['name' => 'لوازم مصرفی']);

    $this->make = function (array $overrides = []): Product {
        return Product::factory()->create(array_merge([
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'status' => ProductStatus::Active,
            'base_price_rial' => 5_000_000,
            'is_tax_exempt' => false,
        ], $overrides));
    };

    $this->bulk = fn (array $ids, array $changes) => $this->postJson(
        '/api/v1/admin/products/bulk',
        ['ids' => $ids, 'changes' => $changes],
    );
});

it('changes one column on many products', function (): void {
    $first = ($this->make)();
    $second = ($this->make)();

    $response = ($this->bulk)([$first->id, $second->id], ['is_tax_exempt' => true])
        ->assertOk();

    expect($response->json('meta.changed_count'))->toBe(2)
        ->and($first->fresh()->is_tax_exempt)->toBeTrue()
        ->and($second->fresh()->is_tax_exempt)->toBeTrue();
});

it('leaves every column that was not sent alone', function (): void {
    $product = ($this->make)([
        'low_stock_threshold' => 7,
        'out_of_stock_behavior' => OutOfStockBehavior::Hide,
    ]);

    ($this->bulk)([$product->id], ['is_tax_exempt' => true])->assertOk();

    $fresh = $product->fresh();

    // فقط همان یک ستون عوض شده است.
    expect($fresh->is_tax_exempt)->toBeTrue()
        ->and($fresh->low_stock_threshold)->toBe(7)
        ->and($fresh->out_of_stock_behavior)->toBe(OutOfStockBehavior::Hide)
        ->and($fresh->base_price_rial)->toBe(5_000_000)
        ->and($fresh->status)->toBe(ProductStatus::Active);
});

it('does not touch a product that was not in the list', function (): void {
    $picked = ($this->make)();
    $other = ($this->make)();

    ($this->bulk)([$picked->id], ['is_tax_exempt' => true])->assertOk();

    expect($other->fresh()->is_tax_exempt)->toBeFalse();
});

it('changes the status of several products at once', function (): void {
    $first = ($this->make)();
    $second = ($this->make)();

    ($this->bulk)([$first->id, $second->id], ['status' => 'hidden'])->assertOk();

    expect($first->fresh()->status)->toBe(ProductStatus::Hidden)
        ->and($second->fresh()->status)->toBe(ProductStatus::Hidden);
});

it('refuses to publish a draft that has no price, and says which one', function (): void {
    /*
     | انتشار گروهی نباید پیش‌نویس ناقص را به فروشگاه بفرستد؛ همان چهار
     | فیلد اجباری فرم اینجا هم لازم‌اند.
     */
    $ready = ($this->make)(['status' => ProductStatus::Draft]);
    $incomplete = ($this->make)([
        'name' => 'پیش‌نویس بی‌قیمت',
        'status' => ProductStatus::Draft,
        'base_price_rial' => 0,
    ]);

    $response = ($this->bulk)([$ready->id, $incomplete->id], ['status' => 'active'])
        ->assertOk();

    expect($response->json('data.changed'))->toBe([$ready->id])
        ->and($response->json('data.skipped'))->toHaveCount(1)
        ->and($response->json('data.skipped.0.name'))->toBe('پیش‌نویس بی‌قیمت')
        ->and($response->json('data.skipped.0.reason'))->toContain('قیمت پایه')
        // و محصول ناقص واقعاً دست‌نخورده مانده است.
        ->and($incomplete->fresh()->status)->toBe(ProductStatus::Draft)
        ->and($ready->fresh()->status)->toBe(ProductStatus::Active);
});

it('moves products to another category', function (): void {
    $target = Category::factory()->create(['name' => 'تجهیزات سرمایه‌ای']);
    $product = ($this->make)();

    ($this->bulk)([$product->id], ['category_id' => $target->id])->assertOk();

    expect($product->fresh()->category_id)->toBe($target->id);
});

it('skips a product whose new category demands an attribute it lacks', function (): void {
    /*
     | دسته تازه مشخصه اجباری دارد و محصول مقدارش را ندارد. نیمه‌اعمال
     | کردن یعنی محصول فعالِ ناقص در فروشگاه.
     */
    $target = Category::factory()->create(['name' => 'دستگاه برقی']);

    AttributeDefinition::query()->create([
        'category_id' => $target->id,
        'name' => 'ولتاژ',
        'key' => 'voltage',
        'type' => 'text',
        'is_required' => true,
    ]);

    $product = ($this->make)(['name' => 'کالای بی‌ولتاژ']);

    $response = ($this->bulk)([$product->id], ['category_id' => $target->id])->assertOk();

    expect($response->json('data.changed'))->toBe([])
        ->and($response->json('data.skipped.0.name'))->toBe('کالای بی‌ولتاژ')
        ->and($product->fresh()->category_id)->toBe($this->category->id);
});

it('lets a draft move to a demanding category, because a draft may be incomplete', function (): void {
    $target = Category::factory()->create();

    AttributeDefinition::query()->create([
        'category_id' => $target->id,
        'name' => 'ولتاژ',
        'key' => 'voltage',
        'type' => 'text',
        'is_required' => true,
    ]);

    $product = ($this->make)(['status' => ProductStatus::Draft]);

    ($this->bulk)([$product->id], ['category_id' => $target->id])->assertOk();

    expect($product->fresh()->category_id)->toBe($target->id);
});

it('replaces the visible groups rather than adding to them', function (): void {
    $groups = CustomerGroup::query()->orderBy('id')->take(2)->pluck('id')->all();

    $product = ($this->make)();
    $product->visibilityRules()->create(['group_id' => $groups[0]]);

    ($this->bulk)([$product->id], ['visible_group_ids' => [$groups[1]]])->assertOk();

    expect($product->visibilityRules()->pluck('group_id')->all())->toBe([$groups[1]]);
});

it('opens an item to every group with an empty list', function (): void {
    $group = CustomerGroup::query()->value('id');

    $product = ($this->make)();
    $product->visibilityRules()->create(['group_id' => $group]);

    ($this->bulk)([$product->id], ['visible_group_ids' => []])->assertOk();

    // فهرست خالی یعنی همه گروه‌ها.
    expect($product->visibilityRules()->count())->toBe(0);
});

it('refuses a request that changes nothing', function (): void {
    $product = ($this->make)();

    ($this->bulk)([$product->id], [])->assertStatus(422);
});

it('refuses an unknown column', function (): void {
    $product = ($this->make)();

    // ستونی که در فهرست مجاز نیست باید رد شود، نه بی‌صدا نادیده گرفته شود.
    ($this->bulk)([$product->id], ['base_price_rial' => 1])->assertStatus(422);
});

it('refuses more ids than the cap', function (): void {
    ($this->bulk)(range(1, 501), ['is_tax_exempt' => true])->assertStatus(422);
});

it('keeps bulk editing behind the catalog edit permission', function (): void {
    $product = ($this->make)();

    $clerk = User::factory()->staff()->create();
    $clerk->assignRole(Roles::SHIPPING_CLERK);
    $this->actingAs($clerk);

    ($this->bulk)([$product->id], ['is_tax_exempt' => true])->assertForbidden();
});

it('accepts any of the four real allocation strategies', function (): void {
    $product = ($this->make)();

    ($this->bulk)([$product->id], ['allocation_strategy' => 'priority'])->assertOk();

    expect($product->fresh()->allocation_strategy)->toBe(AllocationStrategyType::Priority);
});

it('refuses an allocation strategy that is not one of the real four', function (): void {
    /*
     | این سه نام زمانی در تنظیمات بودند ولی هیچ‌وقت با SPEC بخش ۱۰
     | یکی نبودند (تصمیم ۱۴۴). اینجا تثبیت می‌شود که دیگر پذیرفته
     | نمی‌شوند، نه اینکه بی‌صدا به یک رفتار ناشناخته منجر شوند.
     */
    $product = ($this->make)();

    ($this->bulk)([$product->id], ['allocation_strategy' => 'largest_stock_first'])
        ->assertStatus(422);

    expect($product->fresh()->allocation_strategy)->toBe(AllocationStrategyType::EqualRoundRobin);
});

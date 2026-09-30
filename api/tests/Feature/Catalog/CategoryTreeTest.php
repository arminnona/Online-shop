<?php

declare(strict_types=1);

use App\Models\AttributeDefinition;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\QueryException;

it('builds a slug from the Persian name', function (): void {
    $category = Category::factory()->create(['name' => 'تجهیزات تشخیصی']);

    expect($category->slug)->toBe('تجهیزات-تشخیصی');
});

it('does not let two categories share a slug', function (): void {
    Category::factory()->create(['name' => 'باند و گاز']);
    $second = Category::factory()->create(['name' => 'باند و گاز']);

    expect($second->slug)->toBe('باند-و-گاز-2');
});

it('walks up the tree to the root in one query', function (): void {
    $root = Category::factory()->create();
    $mid = Category::factory()->under($root)->create();
    $leaf = Category::factory()->under($mid)->create();

    // ترتیب از ریشه به پایین است تا در فرم، مشخصه‌های عمومی‌تر بالا بیایند.
    expect($leaf->ancestorIds())->toBe([$root->id, $mid->id, $leaf->id]);
    expect($root->ancestorIds())->toBe([$root->id]);
});

it('collects the whole subtree, however deep', function (): void {
    $root = Category::factory()->create();
    $a = Category::factory()->under($root)->create();
    $b = Category::factory()->under($root)->create();
    $deep = Category::factory()->under($a)->create();
    $deeper = Category::factory()->under($deep)->create();
    $unrelated = Category::factory()->create();

    expect($root->descendantIds())
        ->toContain($root->id, $a->id, $b->id, $deep->id, $deeper->id)
        ->not->toContain($unrelated->id);
});

it('refuses to move a category under its own descendant', function (): void {
    // این کار آن شاخه را از درخت جدا می‌کند و دیگر در هیچ پرسشی
    // دیده نمی‌شود.
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();
    $grandchild = Category::factory()->under($child)->create();

    expect($root->canMoveUnder($grandchild->id))->toBeFalse();
    expect($root->canMoveUnder($root->id))->toBeFalse();
    expect($root->canMoveUnder(null))->toBeTrue();
    expect($child->canMoveUnder(null))->toBeTrue();
});

it('will not delete a category that still has children', function (): void {
    $root = Category::factory()->create();
    Category::factory()->under($root)->create();

    expect(fn () => $root->delete())->toThrow(QueryException::class);
});

it('will not delete a category that still has products', function (): void {
    $category = Category::factory()->create();
    Product::factory()->inCategory($category)->create();

    expect(fn () => $category->delete())->toThrow(QueryException::class);
});

it('inherits the attributes a parent category defined', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();

    AttributeDefinition::factory()->for($root)->create(['name' => 'برند', 'key' => 'brand']);
    AttributeDefinition::factory()->for($child)->create(['name' => 'اندازه', 'key' => 'size']);

    $inherited = $child->inheritedAttributeDefinitions()->pluck('key')->all();

    // خود دسته در ancestorIds هست، پس مشخصه خودش هم می‌آید.
    expect($inherited)->toBe(['brand', 'size']);
});

it('lets a child override an inherited attribute with the same key', function (): void {
    $root = Category::factory()->create();
    $child = Category::factory()->under($root)->create();

    AttributeDefinition::factory()->for($root)->create([
        'name' => 'برند سطح بالا',
        'key' => 'brand',
    ]);
    AttributeDefinition::factory()->for($child)->create([
        'name' => 'برند این دسته',
        'key' => 'brand',
    ]);

    $definitions = $child->inheritedAttributeDefinitions();

    // تعریف نزدیک‌تر برنده است، و کلید تکراری نمی‌ماند.
    expect($definitions)->toHaveCount(1);
    expect($definitions->first()->name)->toBe('برند این دسته');
});

it('orders inherited attributes from the root downwards', function (): void {
    $root = Category::factory()->create();
    $mid = Category::factory()->under($root)->create();
    $leaf = Category::factory()->under($mid)->create();

    AttributeDefinition::factory()->for($leaf)->create(['key' => 'c']);
    AttributeDefinition::factory()->for($root)->create(['key' => 'a']);
    AttributeDefinition::factory()->for($mid)->create(['key' => 'b']);

    expect($leaf->inheritedAttributeDefinitions()->pluck('key')->all())
        ->toBe(['a', 'b', 'c']);
});

it('deletes the attributes of a category when it goes', function (): void {
    $category = Category::factory()->create();
    AttributeDefinition::factory()->for($category)->create();

    $category->delete();

    expect(AttributeDefinition::query()->count())->toBe(0);
});

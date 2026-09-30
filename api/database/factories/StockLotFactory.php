<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockLot>
 */
class StockLotFactory extends Factory
{
    protected $model = StockLot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'owner_id' => Owner::factory(),
            'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id')
                ?? Warehouse::factory(),
            'unit_cost_rial' => 800_000,
            'qty_on_hand' => 0,
            'qty_reserved' => 0,
        ];
    }

    /** موجودی و رزرو این دسته. */
    public function holding(int $onHand, int $reserved = 0): static
    {
        return $this->state(fn (): array => [
            'qty_on_hand' => $onHand,
            'qty_reserved' => $reserved,
        ]);
    }

    public function of(Product $product): static
    {
        return $this->state(fn (): array => ['product_id' => $product->id]);
    }

    public function ownedBy(Owner $owner): static
    {
        return $this->state(fn (): array => ['owner_id' => $owner->id]);
    }
}

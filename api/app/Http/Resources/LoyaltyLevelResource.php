<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\LoyaltyLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoyaltyLevel
 */
class LoyaltyLevelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var LoyaltyLevel $level */
        $level = $this->resource;

        return [
            'id' => $level->id,
            'name' => $level->name,
            'min_points' => $level->min_points,
            'cheque_limit_rial' => $level->cheque_limit_rial,
            'ship_before_cheque_clears' => $level->ship_before_cheque_clears,
            'sort' => $level->sort,
            'is_base' => $level->isBase(),
            'customers_count' => $this->whenCounted('customers'),
        ];
    }
}

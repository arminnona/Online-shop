<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * واحدهای فروش. فهرست کوتاهی است و بین محصول‌ها مشترک.
 *
 * @see docs/SPEC.md بخش ۴
 */
class UnitController extends Controller
{
    public function index(): JsonResponse
    {
        $units = Unit::query()->orderBy('sort')->orderBy('id')->get();

        return ApiResponse::ok(
            $units->map(fn (Unit $unit): array => [
                'id' => $unit->id,
                'name' => $unit->name,
                'symbol' => $unit->symbol,
                'sort' => $unit->sort,
            ])->all(),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validateUnit($request, null);

        $unit = Unit::query()->create($validated);

        return ApiResponse::created(['unit' => $unit->only(['id', 'name', 'symbol', 'sort'])]);
    }

    public function update(Request $request, Unit $unit): JsonResponse
    {
        $validated = $this->validateUnit($request, $unit);

        $unit->update($validated);

        return ApiResponse::ok(['unit' => $unit->only(['id', 'name', 'symbol', 'sort'])]);
    }

    public function destroy(Unit $unit): JsonResponse
    {
        // پیام روشن بهتر از خطای کلید خارجی است.
        if ($unit->products()->exists() || $unit->productUnits()->exists()) {
            throw ApiException::conflict(
                'این واحد در محصول‌ها استفاده شده و حذف نمی‌شود.',
                ErrorCode::CONFLICT,
            );
        }

        $unit->delete();

        return ApiResponse::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateUnit(Request $request, ?Unit $existing): array
    {
        return $request->validate([
            'name' => [
                'required', 'string', 'max:64',
                Rule::unique('units', 'name')->ignore($existing?->id),
            ],
            'symbol' => ['nullable', 'string', 'max:16'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ], [
            'name.required' => 'نام واحد را وارد کنید.',
            'name.unique' => 'این واحد از قبل تعریف شده است.',
        ]);
    }
}

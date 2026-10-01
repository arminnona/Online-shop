<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Pricing\DiscountType;
use App\Domain\Pricing\ResolvePrice;
use App\Domain\Pricing\SavePriceRows;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingRequest;
use App\Http\Resources\PricingResource;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * قیمت، جشنواره و سقف خرید — برای محصول و پکیج.
 *
 * یک کنترلر برای هر دو: قیمت پکیج مستقل از اجزای آن است و دقیقاً همین
 * ساختار را دارد. نوع کالا در مسیر می‌آید (`products` یا `packages`) و
 * به مدل تبدیل می‌شود.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
class PricingController extends Controller
{
    public function __construct(
        private readonly SavePriceRows $saver,
        private readonly ResolvePrice $resolver,
    ) {}

    /**
     * فهرست کالاها با قیمت و وضعیت جشنواره و سقف.
     *
     * همان صفحه «قیمت‌ها» است: ادمین باید در یک نگاه ببیند کدام کالا
     * پله دارد، کدام جشنواره دارد و کدام سقف خورده — نه این‌که برای هر
     * کالا یک صفحه باز کند.
     */
    public function index(Request $request): JsonResponse
    {
        $type = $this->typeFrom($request->query('type', 'products'));

        $query = $type === 'packages'
            ? Package::query()->notArchived()
            : Product::query()->notArchived();

        $search = $request->query('search');

        if (is_string($search) && $search !== '' && $type === 'products') {
            $query->search($search);
        } elseif (is_string($search) && $search !== '') {
            $query->where('name', 'ILIKE', '%'.$search.'%');
        }

        $items = $query
            ->with(['priceRows', 'festival', 'purchaseLimits'])
            ->orderBy('name')
            ->paginate(perPage: 20);

        /** @var Collection<int, Model> $collection */
        $collection = $items->getCollection();

        $prices = $this->resolver->forMany($collection, null, 1);

        $items->setCollection($collection->map(function (Model $item) use ($prices): array {
            /** @var int $id */
            $id = $item->getKey();
            $price = $prices[$id];

            return [
                'id' => $id,
                'type' => $item->getMorphClass(),
                'name' => $item->getAttribute('name'),
                'sku' => $item->getAttribute('sku'),
                'status' => $item->getAttribute('status'),
                'base_price_rial' => (int) $item->getAttribute('base_price_rial'),
                'public_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'price_source' => $price->source->value,
                'tier_count' => $item->getRelation('priceRows')->count(),
                'limit_count' => $item->getRelation('purchaseLimits')->count(),
                'has_festival' => $item->getRelation('festival') !== null,
            ];
        }));

        return ApiResponse::paginated($items, ['sources' => PricingResource::sources()]);
    }

    public function show(Request $request, string $type, int $id): JsonResponse
    {
        $item = $this->findItem($type, $id);

        $item->load(['priceRows', 'festival', 'purchaseLimits']);

        return ApiResponse::resource(new PricingResource($item));
    }

    /**
     * ذخیره قیمت پایه، پله‌ها، جشنواره و سقف‌ها — همه در یک تراکنش.
     *
     * نیمه‌کاره ماندن اینجا بدترین حالت است: کالایی با قیمت تازه و سقف
     * قدیمی، یا جشنواره‌ای که روی قیمت قبلی حساب می‌شود.
     */
    public function update(PricingRequest $request, string $type, int $id): JsonResponse
    {
        $item = $this->findItem($type, $id);

        DB::transaction(function () use ($request, $item): void {
            $this->saveBasePrice($item, (int) $request->validated('base_price_rial'));
            $this->saveTiers($item, $request->validated('groups', []));
            $this->saveFestival($item, $request->validated('festival'));
            $this->saveLimits($item, $request->validated('limits', []));
        });

        $item->load(['priceRows', 'festival', 'purchaseLimits']);

        return ApiResponse::resource(new PricingResource($item));
    }

    private function saveBasePrice(Model $item, int $newPrice): void
    {
        $old = (int) $item->getAttribute('base_price_rial');

        if ($old === $newPrice) {
            return;
        }

        $item->forceFill(['base_price_rial' => $newPrice])->save();

        $this->saver->recordBaseChange($item, $old, $newPrice);
    }

    /**
     * @param  array<int, array<string, mixed>>  $groups
     */
    private function saveTiers(Model $item, array $groups): void
    {
        foreach ($groups as $group) {
            /** @var list<array{min_qty: int, price_rial: int}> $rows */
            $rows = array_map(
                static fn (array $row): array => [
                    'min_qty' => (int) $row['min_qty'],
                    'price_rial' => (int) $row['price_rial'],
                ],
                $group['rows'] ?? [],
            );

            $this->saver->save($item, (int) $group['group_id'], $rows);
        }
    }

    /**
     * @param  array<string, mixed>|null  $festival
     */
    private function saveFestival(Model $item, ?array $festival): void
    {
        // نرسیدن کلید یعنی «جشنواره‌ای نیست»، پس اگر بود حذف می‌شود.
        if ($festival === null || $festival === []) {
            $item->festival()->delete(); // @phpstan-ignore method.notFound

            return;
        }

        $type = DiscountType::from((string) $festival['discount_type']);

        /*
         | ستون نوعِ دیگر صریحاً null می‌شود. بدون آن، جشنواره‌ای که از
         | «درصدی» به «مبلغ ثابت» عوض شده هر دو ستون را پر داشت و قاعده
         | CHECK دیتابیس آن را رد می‌کرد.
         */
        $item->festival()->updateOrCreate([], [ // @phpstan-ignore method.notFound
            'discount_type' => $type,
            'percent_bp' => $type === DiscountType::Percent ? (int) $festival['percent_bp'] : null,
            'amount_rial' => $type === DiscountType::Fixed ? (int) $festival['amount_rial'] : null,
            'starts_at' => $festival['starts_at'] ?? null,
            'ends_at' => $festival['ends_at'] ?? null,
            'is_active' => $festival['is_active'] ?? true,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $limits
     */
    private function saveLimits(Model $item, array $limits): void
    {
        foreach ($limits as $limit) {
            $values = [
                'min_qty' => $limit['min_qty'] ?? null,
                'max_per_order' => $limit['max_per_order'] ?? null,
                'max_per_month' => $limit['max_per_month'] ?? null,
                'step' => $limit['step'] ?? null,
            ];

            $groupId = (int) $limit['group_id'];

            // ردیفی که همه ستون‌هایش خالی است، ردیف نگه نمی‌داریم.
            if (array_filter($values, static fn (mixed $value): bool => $value !== null) === []) {
                $item->purchaseLimits()->where('group_id', $groupId)->delete(); // @phpstan-ignore method.notFound

                continue;
            }

            $item->purchaseLimits()->updateOrCreate(['group_id' => $groupId], $values); // @phpstan-ignore method.notFound
        }
    }

    /**
     * @throws ApiException
     */
    private function findItem(string $type, int $id): Model
    {
        $type = $this->typeFrom($type);

        $item = $type === 'packages'
            ? Package::query()->find($id)
            : Product::query()->find($id);

        if ($item === null) {
            throw new ApiException(ErrorCode::NOT_FOUND, 'کالا پیدا نشد.', 404);
        }

        return $item;
    }

    /**
     * نوع کالا از مسیر.
     *
     * بررسی صریح و نه تبدیل مستقیم به نام کلاس: مقدار از URL می‌آید و
     * نباید بتواند هر مدلی را صدا بزند.
     *
     * @throws ApiException
     */
    private function typeFrom(mixed $type): string
    {
        return match ($type) {
            'products', 'product' => 'products',
            'packages', 'package' => 'packages',
            default => throw new ApiException(
                ErrorCode::VALIDATION_FAILED,
                'نوع کالا باید products یا packages باشد.',
                422,
            ),
        };
    }
}

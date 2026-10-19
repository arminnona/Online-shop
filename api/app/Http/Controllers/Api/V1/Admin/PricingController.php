<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Pricing\DiscountType;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvePrice;
use App\Domain\Pricing\SavePriceRows;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PricingRequest;
use App\Http\Resources\PricingResource;
use App\Models\Festival;
use App\Models\Package;
use App\Models\PriceRow;
use App\Models\Product;
use App\Models\PurchaseLimit;
use App\Models\User;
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
                'base_cheque_price_rial' => $item->getAttribute('base_cheque_price_rial'),
                'base_cheque_max_days' => $item->getAttribute('base_cheque_max_days'),
                'credit_cap_per_unit_rial' => $item->getAttribute('credit_cap_per_unit_rial'),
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
        $item->load(['priceRows', 'festival', 'purchaseLimits']);

        /** @var User $user */
        $user = $request->user();
        $payload = $request->validated();

        $canPrices = $user->can('prices.edit');
        $canFestival = $user->can('festivals.edit');
        $canLimits = $user->can('limits.edit');

        /*
         | مسیر فقط «یکی از این سه» را می‌خواهد؛ هر بخش جدا اینجا بررسی
         | می‌شود. بخشی که دسترسی‌اش نیست و مقدارش عوض شده رد می‌شود (۴۰۳)؛
         | اگر همان مقدار فعلی را فرستاده، بی‌اثر است و نادیده گرفته می‌شود.
         */
        if (! $canPrices && (
            $this->baseChanged($item, $payload)
            || $this->chequeBaseChanged($item, $payload)
            || $this->tiersChanged($item, $payload['groups'] ?? [])
        )) {
            throw ApiException::forbidden('اجازه ویرایش قیمت را ندارید.');
        }

        if (! $canFestival && $this->festivalChanged($item, $request, $payload)) {
            throw ApiException::forbidden('اجازه ویرایش جشنواره را ندارید.');
        }

        if (! $canLimits && ($this->capChanged($item, $payload) || $this->limitsChanged($item, $payload['limits'] ?? []))) {
            throw ApiException::forbidden('اجازه ویرایش سقف خرید و اعتبار را ندارید.');
        }

        DB::transaction(function () use ($payload, $item, $canPrices, $canFestival, $canLimits): void {
            if ($canPrices) {
                if (array_key_exists('base_price_rial', $payload)) {
                    $this->saveBasePrice($item, (int) $payload['base_price_rial']);
                }

                if (array_key_exists('base_cheque_price_rial', $payload)) {
                    $this->saveChequeBase(
                        $item,
                        $payload['base_cheque_price_rial'] === null ? null : (int) $payload['base_cheque_price_rial'],
                        ($payload['base_cheque_max_days'] ?? null) === null ? null : (int) $payload['base_cheque_max_days'],
                    );
                }

                $this->saveTiers($item, $payload['groups'] ?? []);
            }

            if ($canLimits) {
                /** @var string|int|null $cap */
                $cap = $payload['credit_cap_per_unit_rial'] ?? null;
                $this->saveCreditCap($item, $cap === null ? null : (int) $cap);
                $this->saveLimits($item, $payload['limits'] ?? []);
            }

            if ($canFestival) {
                $this->saveFestival($item, $payload['festival'] ?? null);
            }
        });

        $item->load(['priceRows', 'festival', 'purchaseLimits']);

        return ApiResponse::resource(new PricingResource($item));
    }

    /** @param array<string, mixed> $payload */
    private function baseChanged(Model $item, array $payload): bool
    {
        return array_key_exists('base_price_rial', $payload)
            && (int) $payload['base_price_rial'] !== (int) $item->getAttribute('base_price_rial');
    }

    /** @param array<string, mixed> $payload */
    private function chequeBaseChanged(Model $item, array $payload): bool
    {
        if (! array_key_exists('base_cheque_price_rial', $payload) && ! array_key_exists('base_cheque_max_days', $payload)) {
            return false;
        }

        $int = static fn (mixed $value): ?int => $value === null ? null : (int) $value;

        return $int($payload['base_cheque_price_rial'] ?? null) !== $int($item->getAttribute('base_cheque_price_rial'))
            || $int($payload['base_cheque_max_days'] ?? null) !== $int($item->getAttribute('base_cheque_max_days'));
    }

    /** @param array<string, mixed> $payload */
    private function capChanged(Model $item, array $payload): bool
    {
        if (! array_key_exists('credit_cap_per_unit_rial', $payload)) {
            return false;
        }

        $new = $payload['credit_cap_per_unit_rial'];
        $old = $item->getAttribute('credit_cap_per_unit_rial');

        return ($new === null ? null : (int) $new) !== ($old === null ? null : (int) $old);
    }

    /** @param array<int, array<string, mixed>> $groups */
    private function tiersChanged(Model $item, array $groups): bool
    {
        foreach ($groups as $group) {
            $groupId = (int) $group['group_id'];

            $new = collect($group['rows'] ?? [])
                ->map(fn (array $row): string => (int) $row['min_qty'].':'.(int) $row['price_rial'])
                ->sort()->values()->all();

            $old = $item->getRelation('priceRows')
                ->where('group_id', $groupId)
                ->where('payment_type', PaymentType::Cash)
                ->map(fn (PriceRow $row): string => $row->min_qty.':'.$row->price_rial)
                ->sort()->values()->all();

            if ($new !== $old) {
                return true;
            }

            // ردیف چکی فقط وقتی سنجیده می‌شود که کلیدش فرستاده شده باشد.
            if (array_key_exists('cheque_rows', $group)) {
                $newCheque = collect($group['cheque_rows'] ?? [])
                    ->map(fn (array $row): string => (int) $row['min_qty'].':'.(int) $row['price_rial'].':'.(int) $row['max_cheque_days'])
                    ->sort()->values()->all();

                $oldCheque = $item->getRelation('priceRows')
                    ->where('group_id', $groupId)
                    ->where('payment_type', PaymentType::Cheque)
                    ->map(fn (PriceRow $row): string => $row->min_qty.':'.$row->price_rial.':'.$row->max_cheque_days)
                    ->sort()->values()->all();

                if ($newCheque !== $oldCheque) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param array<int, array<string, mixed>> $limits */
    private function limitsChanged(Model $item, array $limits): bool
    {
        $normalize = static fn (array $values): array => array_map(
            static fn (mixed $value): ?int => $value === null ? null : (int) $value,
            $values,
        );

        foreach ($limits as $limit) {
            $groupId = (int) $limit['group_id'];

            $new = [
                'min_qty' => $limit['min_qty'] ?? null,
                'max_per_order' => $limit['max_per_order'] ?? null,
                'max_per_month' => $limit['max_per_month'] ?? null,
                'step' => $limit['step'] ?? null,
            ];

            /** @var PurchaseLimit|null $existing */
            $existing = $item->getRelation('purchaseLimits')->firstWhere('group_id', $groupId);

            $old = [
                'min_qty' => $existing?->min_qty,
                'max_per_order' => $existing?->max_per_order,
                'max_per_month' => $existing?->max_per_month,
                'step' => $existing?->step,
            ];

            if ($normalize($new) !== $normalize($old)) {
                return true;
            }
        }

        return false;
    }

    /**
     * بدون کلید `festival` برای کاربر بی‌دسترسی یعنی «دست نزده»، نه «حذف».
     *
     * @param  array<string, mixed>  $payload
     */
    private function festivalChanged(Model $item, PricingRequest $request, array $payload): bool
    {
        if (! array_key_exists('festival', $request->all())) {
            return false;
        }

        /** @var Festival|null $existing */
        $existing = $item->getRelation('festival');
        $new = $payload['festival'] ?? null;

        if ($new === null || $new === []) {
            return $existing !== null;
        }

        if ($existing === null) {
            return true;
        }

        $time = static fn (mixed $value): ?int => $value === null || $value === '' ? null : strtotime((string) $value);

        return $existing->discount_type->value !== (string) $new['discount_type']
            || $existing->percent_bp !== (isset($new['percent_bp']) ? (int) $new['percent_bp'] : null)
            || $existing->amount_rial !== (isset($new['amount_rial']) ? (int) $new['amount_rial'] : null)
            || (bool) $existing->is_active !== (bool) ($new['is_active'] ?? true)
            || $time($existing->starts_at) !== $time($new['starts_at'] ?? null)
            || $time($existing->ends_at) !== $time($new['ends_at'] ?? null);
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
     * قیمت پایه چکی و مدتش؛ هر دو خالی یعنی کالا قیمت چکی ندارد.
     *
     * تاریخچه‌اش مثل قیمت پایه نقدی در `price_changes` می‌آید (با نوع چکی).
     */
    private function saveChequeBase(Model $item, ?int $price, ?int $days): void
    {
        /** @var int|null $old */
        $old = $item->getAttribute('base_cheque_price_rial');
        /** @var int|null $oldDays */
        $oldDays = $item->getAttribute('base_cheque_max_days');

        if ($old === $price && $oldDays === $days) {
            return;
        }

        $item->forceFill(['base_cheque_price_rial' => $price, 'base_cheque_max_days' => $days])->save();

        $this->saver->recordChequeBaseChange($item, $old, $price);
    }

    /**
     * سقف اعتبار هر واحد — یک عدد مشترک برای همه گروه‌ها.
     *
     * خالی یعنی این کالا اعتبار نمی‌دهد؛ تاریخچه جدا ندارد چون خودِ
     * مدل (`Product`/`Package`) این ستون را در `logOnly` فعالیتش دارد.
     */
    private function saveCreditCap(Model $item, ?int $cap): void
    {
        /** @var int|null $old */
        $old = $item->getAttribute('credit_cap_per_unit_rial');

        if ($old === $cap) {
            return;
        }

        $item->forceFill(['credit_cap_per_unit_rial' => $cap])->save();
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

            // بدون کلید `cheque_rows` یعنی «دست نزن»؛ آرایه خالی یعنی «پله‌های چکی را پاک کن».
            if (array_key_exists('cheque_rows', $group) && is_array($group['cheque_rows'])) {
                /** @var list<array{min_qty: int, price_rial: int, max_cheque_days: int}> $chequeRows */
                $chequeRows = array_map(
                    static fn (array $row): array => [
                        'min_qty' => (int) $row['min_qty'],
                        'price_rial' => (int) $row['price_rial'],
                        'max_cheque_days' => (int) $row['max_cheque_days'],
                    ],
                    $group['cheque_rows'],
                );

                $this->saver->save($item, (int) $group['group_id'], $chequeRows, PaymentType::Cheque);
            }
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

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\PackageCapacity;
use App\Domain\Catalog\PackageShareMode;
use App\Domain\Catalog\PackageShares;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\SavePackage;
use App\Domain\Pricing\SavePriceRows;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PackageRequest;
use App\Http\Resources\PackageResource;
use App\Models\CustomerGroup;
use App\Models\Package;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * مدیریت پکیج‌ها.
 *
 * ظرفیت هر پکیج در پاسخ می‌آید ولی در دیتابیس نیست: هر بار از موجودی
 * آزاد اجزا حساب می‌شود.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۲ و ۳
 */
class PackageController extends Controller
{
    public function __construct(
        private readonly SavePackage $savePackage,
        private readonly PackageCapacity $capacity,
        private readonly PackageShares $shares,
        private readonly SavePriceRows $priceHistory,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Package::query()->with(['items.product', 'primaryImage']);

        if ($request->filled('q')) {
            $query->where('name', 'ILIKE', Like::contains(mb_substr($request->string('q')->toString(), 0, 100)));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        } else {
            $query->notArchived();
        }

        $packages = $query->orderByDesc('id')->paginate($this->perPage($request));

        // یک پرسش موجودی برای کل صفحه، نه یکی به ازای هر پکیج.
        $capacities = $this->capacity->forMany($packages->getCollection());

        return ApiResponse::paginated(
            $packages->setCollection(
                $packages->getCollection()->map(
                    fn (Package $package): array => (new PackageResource($package))->resolve()
                        + ['capacity' => $capacities[$package->id] ?? 0],
                ),
            ),
        );
    }

    public function show(Package $package): JsonResponse
    {
        $package->load(['items.product', 'visibilityRules', 'media']);

        return ApiResponse::ok([
            'package' => new PackageResource($package),
            'capacity' => $this->capacity->for($package),
            // پیش‌نمایش سهم اجزا: ادمین قبل از ذخیره می‌بیند قیمت چطور
            // بین اجزا پخش می‌شود.
            'share_preview' => $this->sharePreview($package),
        ]);
    }

    public function store(PackageRequest $request): JsonResponse
    {
        $package = DB::transaction(function () use ($request): Package {
            $created = $this->savePackage->create(
                $request->packageAttributes(),
                $request->packageItems(),
                $request->has('visible_group_ids')
                    ? array_map('intval', $request->input('visible_group_ids') ?? [])
                    : null,
            );

            $this->priceHistory->recordInitialBase($created, (int) $created->base_price_rial);
            $this->priceHistory->recordChequeBaseChange($created, null, $created->base_cheque_price_rial);

            return $created;
        });

        $package->load(['items.product', 'visibilityRules']);

        return ApiResponse::created([
            'package' => new PackageResource($package),
            'capacity' => $this->capacity->for($package),
        ]);
    }

    public function update(PackageRequest $request, Package $package): JsonResponse
    {
        // دسترسی تغییر قیمت در `PackageRequest::authorize` سنجیده شده.
        $oldPrice = (int) $package->base_price_rial;
        $oldChequePrice = $package->base_cheque_price_rial;

        $package = DB::transaction(function () use ($request, $package, $oldPrice, $oldChequePrice): Package {
            $saved = $this->savePackage->update(
                $package,
                $request->packageAttributes(),
                $request->packageItems(),
                $request->has('visible_group_ids')
                    ? array_map('intval', $request->input('visible_group_ids') ?? [])
                    : null,
            );

            $this->priceHistory->recordBaseChange($saved, $oldPrice, (int) $saved->base_price_rial);
            $this->priceHistory->recordChequeBaseChange($saved, $oldChequePrice, $saved->base_cheque_price_rial);

            return $saved;
        });

        $package->load(['items.product', 'visibilityRules']);

        return ApiResponse::ok([
            'package' => new PackageResource($package),
            'capacity' => $this->capacity->for($package),
        ]);
    }

    /** بایگانی، نه حذف: فاکتورهای قبلی به پکیج ارجاع دارند. */
    public function destroy(Package $package): JsonResponse
    {
        if ($package->status === ProductStatus::Archived) {
            throw ApiException::conflict('این پکیج از قبل بایگانی شده است.', ErrorCode::CONFLICT);
        }

        $package->update(['status' => ProductStatus::Archived]);

        return ApiResponse::ok(['package' => new PackageResource($package->fresh())]);
    }

    /** داده‌های لازم برای ساختن فرم پکیج. */
    public function formOptions(): JsonResponse
    {
        return ApiResponse::ok([
            'statuses' => array_map(
                static fn (ProductStatus $status): array => [
                    'value' => $status->value,
                    'label' => $status->label(),
                ],
                ProductStatus::cases(),
            ),
            'share_modes' => array_map(
                static fn (PackageShareMode $mode): array => [
                    'value' => $mode->value,
                    'label' => $mode->label(),
                ],
                PackageShareMode::cases(),
            ),

            /*
             | گروه‌های مشتری، برای فیلد «گروه‌های مجاز برای دیدن».
             |
             | فهرست **خالی** در آن فیلد یعنی «همه گروه‌ها»، نه «هیچ
             | گروه» (SPEC بخش ۴). همین معنا در فرم هم نوشته می‌شود،
             | وگرنه ادمین فکر می‌کند کالا را مخفی کرده است.
             */
            'customer_groups' => CustomerGroup::query()
                ->orderBy('sort')
                ->orderBy('id')
                ->get()
                ->map(static fn (CustomerGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                ])
                ->all(),
        ]);
    }

    /**
     * سهم هر جزء از قیمت یک پکیج، برای نمایش در فرم.
     *
     * @return list<array<string, mixed>>
     */
    private function sharePreview(Package $package): array
    {
        if ($package->items->isEmpty() || $package->base_price_rial <= 0) {
            return [];
        }

        $split = $this->shares->split(
            $package,
            lineGrossRial: $package->base_price_rial,
            packageQty: 1,
            vatRateBp: (int) config('shop.default_vat_rate_bp'),
        );

        return array_map(
            static fn (array $component): array => [
                'product_id' => $component['product_id'],
                'gross_rial' => $component['gross_rial'],
                'net_rial' => $component['net_rial'],
                'vat_rial' => $component['vat_rial'],
                'is_tax_exempt' => $component['is_tax_exempt'],
            ],
            $split,
        );
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\PriceSource;
use App\Domain\Pricing\ResolvePrice;
use App\Models\CustomerGroup;
use App\Models\Festival;
use App\Models\PriceChange;
use App\Models\PriceRow;
use App\Models\PurchaseLimit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * قیمت و جشنواره و سقف یک کالا، همه در یک پاسخ.
 *
 * فرم «قیمت و سقف» یک صفحه است و با سه درخواست جدا، سه حالت بارگذاری و
 * سه حالت خطا داشت.
 *
 * `preview` قیمت محاسبه‌شده برای هر گروه است: ادمین باید **پیش از
 * ذخیره** ببیند قاعده SPEC بخش ۶ چه عددی می‌دهد، وگرنه باید در ذهنش
 * پله و جشنواره و قیمت پایه را مقایسه می‌کرد.
 *
 * @mixin Model
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
class PricingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Model $item */
        $item = $this->resource;

        $groups = CustomerGroup::query()->orderBy('sort')->orderBy('id')->get();
        $resolver = app(ResolvePrice::class);

        return [
            'id' => $item->getKey(),
            'type' => $item->getMorphClass(),
            'name' => $item->getAttribute('name'),
            'sku' => $item->getAttribute('sku'),
            'base_price_rial' => (int) $item->getAttribute('base_price_rial'),

            // قیمت پایه چکی و مدتش؛ هر دو خالی یعنی قیمت چکی ندارد.
            'base_cheque_price_rial' => $item->getAttribute('base_cheque_price_rial'),
            'base_cheque_max_days' => $item->getAttribute('base_cheque_max_days'),

            // خالی یعنی این کالا اعتبار نمی‌دهد؛ یک عدد مشترک برای همه گروه‌هاست.
            'credit_cap_per_unit_rial' => $item->getAttribute('credit_cap_per_unit_rial'),
            /*
             | پکیج ستون معافیت ندارد و `null` می‌گیرد، نه false.
             |
             | مالیات پکیج از **هر جزء جداگانه** حساب می‌شود: پکیجی
             | می‌تواند هم جزء مشمول داشته باشد و هم معاف (لانست در مثال
             | ACCOUNTING). یک پرچم روی خود پکیج، آن حالت را نمایندگی
             | نمی‌کند و false نشان دادنش به ادمین دروغ می‌گفت.
             |
             | @see docs/ACCOUNTING.md بخش ۴
             */
            'is_tax_exempt' => array_key_exists('is_tax_exempt', $item->getAttributes())
                ? (bool) $item->getAttribute('is_tax_exempt')
                : null,

            'groups' => $groups->map(fn (CustomerGroup $group): array => [
                'group_id' => $group->id,
                'group_name' => $group->name,
                'is_default' => $group->is_default,
                // `rows` همان پله‌های نقدی است تا کلاینت‌های قبلی کار کنند؛ چکی جداست.
                'rows' => $this->rowsFor($item, $group->id),
                'cheque_rows' => $this->rowsFor($item, $group->id, PaymentType::Cheque),
                'limit' => $this->limitFor($item, $group->id),
                'preview' => $this->previewFor($resolver, $item, $group),
                'cheque_preview' => $this->chequePreviewFor($resolver, $item, $group),
            ])->all(),

            'festival' => $this->festivalFor($item),
            'history' => $this->historyFor($item),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsFor(Model $item, int $groupId, PaymentType $paymentType = PaymentType::Cash): array
    {
        /** @var iterable<PriceRow> $rows */
        $rows = $item->priceRows; // @phpstan-ignore property.notFound

        $matching = [];

        foreach ($rows as $row) {
            if ($row->group_id !== $groupId || $row->payment_type !== $paymentType) {
                continue;
            }

            $matching[] = [
                'min_qty' => $row->min_qty,
                'price_rial' => $row->price_rial,
                ...($paymentType === PaymentType::Cheque ? ['max_cheque_days' => $row->max_cheque_days] : []),
            ];
        }

        // صعودی برای نمایش: پله‌ها در فرم از کم به زیاد خوانده می‌شوند.
        usort($matching, static fn (array $a, array $b): int => $a['min_qty'] <=> $b['min_qty']);

        return $matching;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function limitFor(Model $item, int $groupId): ?array
    {
        /** @var iterable<PurchaseLimit> $limits */
        $limits = $item->purchaseLimits; // @phpstan-ignore property.notFound

        foreach ($limits as $limit) {
            if ($limit->group_id !== $groupId) {
                continue;
            }

            return [
                'min_qty' => $limit->min_qty,
                'max_per_order' => $limit->max_per_order,
                'max_per_month' => $limit->max_per_month,
                'step' => $limit->step,
            ];
        }

        return null;
    }

    /**
     * قیمت محاسبه‌شده برای چند تعداد نمونه.
     *
     * تعدادها از خود پله‌های همان گروه می‌آیند، به اضافه ۱: ادمینی که
     * پله ۱۰ و ۵۰ ساخته، می‌خواهد همان سه عدد را ببیند، نه عددهای ثابتی
     * که به کالایش ربطی ندارند.
     *
     * @return list<array<string, mixed>>
     */
    private function previewFor(ResolvePrice $resolver, Model $item, CustomerGroup $group): array
    {
        $quantities = array_map(
            static fn (array $row): int => $row['min_qty'],
            $this->rowsFor($item, $group->id),
        );

        $quantities = array_values(array_unique([1, ...$quantities]));
        sort($quantities);

        return array_map(function (int $qty) use ($resolver, $item, $group): array {
            $price = $resolver->for($item, $group->id, $qty);

            return [
                'qty' => $qty,
                'unit_price_rial' => $price->unitPriceRial,
                'compare_at_rial' => $price->compareAtRial(),
                'source' => $price->source->value,
                'source_label' => $price->source->label(),
            ];
        }, $quantities);
    }

    /**
     * پیش‌نمایش قیمت چکی؛ `unit_price_rial` خالی یعنی این تعداد قیمت چکی ندارد.
     *
     * @return list<array<string, mixed>>
     */
    private function chequePreviewFor(ResolvePrice $resolver, Model $item, CustomerGroup $group): array
    {
        $quantities = array_map(
            static fn (array $row): int => $row['min_qty'],
            $this->rowsFor($item, $group->id, PaymentType::Cheque),
        );

        $quantities = array_values(array_unique([1, ...$quantities]));
        sort($quantities);

        return array_map(function (int $qty) use ($resolver, $item, $group): array {
            $price = $resolver->for($item, $group->id, $qty, PaymentType::Cheque);

            return [
                'qty' => $qty,
                'unit_price_rial' => $price?->unitPriceRial,
                'max_cheque_days' => $price?->maxChequeDays,
                'source' => $price?->source->value,
                'source_label' => $price?->source->label(),
            ];
        }, $quantities);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function festivalFor(Model $item): ?array
    {
        $festival = $item->festival; // @phpstan-ignore property.notFound

        if (! $festival instanceof Festival) {
            return null;
        }

        return [
            'discount_type' => $festival->discount_type->value,
            'percent_bp' => $festival->percent_bp,
            'amount_rial' => $festival->amount_rial,
            'starts_at' => $festival->starts_at?->toIso8601String(),
            'ends_at' => $festival->ends_at?->toIso8601String(),
            'is_active' => $festival->is_active,

            // «فعال است» و «در جریان است» دو چیزند: جشنواره‌ای که فردا
            // شروع می‌شود فعال است ولی روی قیمت امروز اثر ندارد.
            'is_running' => $festival->isRunningAt(),
            'price_rial' => $festival->priceFrom((int) $item->getAttribute('base_price_rial')),
        ];
    }

    /**
     * تاریخچه، فقط ۲۰ ردیف آخر.
     *
     * تاریخچه کامل می‌تواند صدها ردیف باشد و فرم به آن نیازی ندارد؛
     * گزارش کامل کار فاز ۲ است.
     *
     * @return list<array<string, mixed>>
     */
    private function historyFor(Model $item): array
    {
        /** @var iterable<PriceChange> $changes */
        $changes = $item->priceChanges()->with('user:id,name')->limit(20)->get(); // @phpstan-ignore method.notFound

        $history = [];

        foreach ($changes as $change) {
            $history[] = [
                'id' => $change->id,
                'group_id' => $change->group_id,
                'payment_type' => $change->payment_type->value,
                'min_qty' => $change->min_qty,
                'old_price_rial' => $change->old_price_rial,
                'new_price_rial' => $change->new_price_rial,
                'user_name' => $change->user?->displayName(),
                'created_at' => $change->created_at->toIso8601String(),
            ];
        }

        return $history;
    }

    /**
     * منبع‌های قیمت، برای برچسب‌های فرانت.
     *
     * @return list<array<string, string>>
     */
    public static function sources(): array
    {
        return array_map(
            static fn (PriceSource $source): array => [
                'value' => $source->value,
                'label' => $source->label(),
            ],
            PriceSource::cases(),
        );
    }
}

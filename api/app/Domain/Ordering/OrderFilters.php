<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Support\Digits;
use App\Support\JalaliDateRange;
use App\Support\Like;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * فیلترهای فهرست سفارش‌ها — یک تعریف برای فهرست، کانبان و عملیات گروهی.
 *
 * فهرست، کانبان، «انتخاب همه»ی خروجی‌های PDF و تغییر مرحلهٔ گروهی همه
 * باید **دقیقاً یک مجموعه** سفارش را ببینند. اگر هر کدام فیلتر را
 * جداگانه می‌نوشتند، ادمین «۱۲ سفارش معوق» را روی صفحه می‌دید و
 * خروجی PDFِ «همه‌شان» ۱۵ برگه می‌داد.
 *
 * ورودی آرایهٔ ساده است (نه Request) تا همان فیلتر هم از query-string
 * فهرست بیاید و هم از بدنهٔ JSON عملیات گروهی.
 *
 * @see docs/SPEC.md بخش ۱۳
 */
final class OrderFilters
{
    /**
     * قواعد اعتبارسنجی؛ `$prefix` برای وقتی که فیلترها زیر کلید
     * `filters.` در بدنهٔ درخواست‌اند.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        $rules = [
            'q' => ['nullable', 'string', 'max:100'],
            'stage' => ['nullable', Rule::enum(OrderStage::class)],
            'stages' => ['nullable', 'array', 'max:10'],
            'stages.*' => [Rule::enum(OrderStage::class)],
            'overdue' => ['nullable', 'boolean'],
            'uncleared_cheque' => ['nullable', 'boolean'],
            'cheque_due_soon' => ['nullable', 'boolean'],
            'awaiting_cheque_settlement' => ['nullable', 'boolean'],
            'payment_mode' => ['nullable', Rule::in(['cash', 'cheque'])],
            'payment_state' => ['nullable', Rule::in(['unpaid', 'partial', 'paid', 'outstanding'])],
            'group_id' => ['nullable', 'integer', 'min:1'],
            'province' => ['nullable', 'string', 'max:60'],
            'city' => ['nullable', 'string', 'max:60'],
            'from' => ['nullable', 'string', 'max:20'],
            'to' => ['nullable', 'string', 'max:20'],
            'min_total_rial' => ['nullable', 'integer', 'min:0'],
            'max_total_rial' => ['nullable', 'integer', 'min:0'],
            'has_note' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(['newest', 'oldest', 'total_desc', 'total_asc'])],
        ];

        if ($prefix === '') {
            return $rules;
        }

        $prefixed = [];

        foreach ($rules as $key => $rule) {
            $prefixed[$prefix.$key] = $rule;
        }

        return $prefixed;
    }

    /**
     * فیلترها را روی پرس‌وجوی سفارش می‌نشاند.
     *
     * @param  Builder<Order>  $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Order>
     */
    public static function apply(Builder $query, array $filters, bool $withSort = true): Builder
    {
        if (self::filled($filters, 'q')) {
            $term = Like::contains(Digits::toLatin(trim((string) $filters['q'])));

            $query->where(function (Builder $inner) use ($term): void {
                $inner->where('number', 'ilike', $term)
                    ->orWhere('ship_to_name', 'ilike', $term)
                    ->orWhere('ship_to_phone', 'ilike', $term)
                    ->orWhereHas('customer.user', fn ($user) => $user
                        ->where('name', 'ilike', $term)
                        ->orWhere('mobile', 'ilike', $term));
            });
        }

        $stages = self::stages($filters);

        if ($stages !== []) {
            $query->whereIn('stage', $stages);
        }

        if (self::flag($filters, 'overdue')) {
            $query->overdue();
        }

        if (self::flag($filters, 'uncleared_cheque')) {
            $query->whereHas('payments', fn ($payment) => $payment
                ->where('method', 'cheque')
                ->where('status', 'approved')
                ->whereNot('cheque_status', 'cleared'));
        }

        /*
         | چک نقدنشده‌ای که سررسیدش نزدیک است (`cheque.due_soon_days`) یا گذشته.
         | چکی که تا سررسیدش راه زیادی مانده کاری روی میز نیست؛ فقط وقتی
         | نزدیک شد باید به بانک برود یا پیگیری شود.
         */
        if (self::flag($filters, 'cheque_due_soon')) {
            $until = now((string) config('shop.timezone', 'Asia/Tehran'))
                ->addDays(app(Settings::class)->int('cheque.due_soon_days'))
                ->toDateString();

            $query->whereHas('payments', fn ($payment) => $payment
                ->where('method', 'cheque')
                ->where('status', 'approved')
                ->whereNot('cheque_status', 'cleared')
                ->whereDate('cheque_due_date', '<=', $until));
        }

        if (self::flag($filters, 'awaiting_cheque_settlement')) {
            $query->awaitingChequeSettlement();
        }

        if (self::filled($filters, 'payment_mode')) {
            $query->where('payment_mode', (string) $filters['payment_mode']);
        }

        match ($filters['payment_state'] ?? null) {
            'unpaid' => $query->where('paid_rial', '<=', 0),
            'partial' => $query->where('paid_rial', '>', 0)->whereColumn('paid_rial', '<', 'total_rial'),
            'paid' => $query->whereColumn('paid_rial', '>=', 'total_rial'),
            'outstanding' => $query->whereColumn('paid_rial', '<', 'total_rial'),
            default => null,
        };

        if (self::filled($filters, 'group_id')) {
            $query->where('group_id', (int) $filters['group_id']);
        }

        if (self::filled($filters, 'province')) {
            $query->where('ship_to_province', 'ilike', Like::contains(trim((string) $filters['province'])));
        }

        if (self::filled($filters, 'city')) {
            $query->where('ship_to_city', 'ilike', Like::contains(trim((string) $filters['city'])));
        }

        if (self::filled($filters, 'from') || self::filled($filters, 'to')) {
            $range = JalaliDateRange::fromRequest(
                self::filled($filters, 'from') ? (string) $filters['from'] : null,
                self::filled($filters, 'to') ? (string) $filters['to'] : null,
            );

            if ($range->from !== null) {
                $query->where('placed_at', '>=', $range->from);
            }

            if ($range->to !== null) {
                $query->where('placed_at', '<', $range->to);
            }
        }

        if (self::filled($filters, 'min_total_rial')) {
            $query->where('total_rial', '>=', (int) $filters['min_total_rial']);
        }

        if (self::filled($filters, 'max_total_rial')) {
            $query->where('total_rial', '<=', (int) $filters['max_total_rial']);
        }

        if (self::flag($filters, 'has_note')) {
            $query->whereNotNull('customer_note')->where('customer_note', '<>', '');
        }

        if ($withSort) {
            match ($filters['sort'] ?? 'newest') {
                'oldest' => $query->orderBy('placed_at')->orderBy('id'),
                'total_desc' => $query->orderByDesc('total_rial')->orderByDesc('id'),
                'total_asc' => $query->orderBy('total_rial')->orderByDesc('id'),
                default => $query->orderByDesc('placed_at')->orderByDesc('id'),
            };
        }

        return $query;
    }

    /**
     * مرحله‌های فیلتر: `stage` تکی و `stages` چندتایی با هم ترکیب می‌شوند.
     *
     * @param  array<string, mixed>  $filters
     * @return list<string>
     */
    private static function stages(array $filters): array
    {
        $stages = [];

        if (self::filled($filters, 'stage')) {
            $stages[] = (string) $filters['stage'];
        }

        foreach ((array) ($filters['stages'] ?? []) as $stage) {
            $stages[] = (string) $stage;
        }

        return array_values(array_unique($stages));
    }

    /** @param  array<string, mixed>  $filters */
    private static function filled(array $filters, string $key): bool
    {
        $value = $filters[$key] ?? null;

        return $value !== null && $value !== '';
    }

    /** @param  array<string, mixed>  $filters */
    private static function flag(array $filters, string $key): bool
    {
        return filter_var($filters[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
    }
}

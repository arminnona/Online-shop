<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Inventory\AllocationStrategyType;
use Illuminate\Validation\Rule;

/**
 * قاعده اعتبارسنجی هر تنظیم، به تفکیک کلید.
 *
 * مقدار قبل از اعتبارسنجی به نوع پیش‌فرضش درمی‌آید (`normalize`)، چون
 * فرم HTML همه چیز را رشته می‌فرستد.
 */
final class SettingRules
{
    private const MAX_RIAL = 1_000_000_000_000;

    /**
     * @return array<int, mixed>
     */
    public static function for(string $key): array
    {
        if (str_starts_with($key, 'pages.')) {
            return ['nullable', 'string', 'max:'.ShopPages::MAX_LENGTH];
        }

        if (str_starts_with($key, 'payment.instructions.')) {
            return ['nullable', 'string', 'max:500'];
        }

        return match ($key) {
            'limits.count_package_components' => ['required', 'boolean'],
            'catalog.default_out_of_stock_behavior' => ['required', Rule::enum(OutOfStockBehavior::class)],
            'catalog.default_low_stock_threshold' => ['required', 'integer', 'min:0', 'max:1000000'],
            'inventory.default_allocation_strategy' => ['required', Rule::enum(AllocationStrategyType::class)],
            'tax.vat_rate_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'shipping.flat_rial', 'orders.min_total_rial' => ['required', 'integer', 'min:0', 'max:'.self::MAX_RIAL],
            // سقف، جلوی تایپ اشتباه صفرهای اضافه را می‌گیرد.
            'loyalty.points_per_million_rial', 'loyalty.penalty_points_per_day' => ['required', 'integer', 'min:0', 'max:1000000'],
            'brand.name' => ['nullable', 'string', 'max:60'],
            'brand.tagline' => ['nullable', 'string', 'max:120'],
            'brand.primary_color', 'theme.shop_color', 'theme.admin_color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand.national_id', 'brand.economic_code' => ['nullable', 'string', 'max:20'],
            'brand.address' => ['nullable', 'string', 'max:500'],
            'brand.phone' => ['nullable', 'string', 'max:20'],
            'brand.postal_code' => ['nullable', 'string', 'max:20'],
            'brand.website' => ['nullable', 'string', 'max:120'],
            'brand.email' => ['nullable', 'email', 'max:120'],
            'invoice.stamp_path' => ['nullable', 'string', 'max:200'],
            'invoice.footer_note' => ['nullable', 'string', 'max:500'],
            'payment.bank_name' => ['nullable', 'string', 'max:60'],
            'payment.account_number' => ['nullable', 'string', 'regex:/^[0-9.\-]{5,32}$/'],
            'payment.sheba' => ['nullable', 'string', 'regex:/^IR\d{24}$/'],
            'post.sender_name' => ['nullable', 'string', 'max:80'],
            'post.sender_address' => ['nullable', 'string', 'max:300'],
            // تلفن فرستنده می‌تواند چند شماره و پیش‌شماره باشد: «۷۲۸۶۹۳۰۱-۷۲۸۶۹۳۱۱ (۰۲۱)».
            'post.sender_phone' => ['nullable', 'string', 'max:60'],
            'post.sender_postal_code', 'post.sender_national_id' => ['nullable', 'string', 'max:20'],
            'post.sender_website' => ['nullable', 'string', 'max:120'],
            'post.shipping_method' => ['nullable', 'string', 'max:60'],
            'post.logo_path' => ['nullable', 'string', 'max:200'],
            'payment.card_number' => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'payment.card_holder', 'payment.cheque_payee' => ['nullable', 'string', 'max:100'],
            'payment.cheque_note', 'payment.receipt_note' => ['nullable', 'string', 'max:500'],
            'cheque.default_monthly_bp' => ['required', 'integer', 'min:0', 'max:10000'],
            'cheque.default_max_days', 'cheque.single_max_days' => ['required', 'integer', 'min:1', 'max:365'],
            'cheque.default_step' => ['required', 'integer', 'in:1,10,15,30'],
            'cheque.single_max_mode' => ['required', 'string', 'in:cart,fixed'],
            'cheque.max_count' => ['required', 'integer', 'min:0', 'max:100'],
            'cheque.due_soon_days' => ['required', 'integer', 'min:0', 'max:90'],
            'cheque.min_amount_rial' => ['required', 'integer', 'min:0', 'max:'.self::MAX_RIAL],
            'cheque.approve_at' => ['required', 'string', 'in:terms,sayad,received'],
            'cheque.price_visibility' => ['required', 'string', 'in:public,login,eligible'],
            default => ['nullable'],
        };
    }

    public static function normalize(string $key, mixed $default, mixed $value): mixed
    {
        if (is_bool($default)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        if (is_int($default)) {
            if (is_string($value)) {
                $value = Digits::toLatin(trim($value));
            }

            return is_int($value) || (is_string($value) && preg_match('/^-?\d+$/', $value) === 1)
                ? (int) $value
                : $value; // رد می‌شود: integer نیست
        }

        if ($value === null) {
            return '';
        }

        if (! is_string($value)) {
            return $value; // رد می‌شود: string نیست
        }

        $value = trim($value);

        if ($key === 'payment.sheba') {
            // «IR» و ۲۴ رقم؛ فاصله‌ها و رقم فارسی پاک می‌شوند.
            $value = strtoupper(preg_replace('/[\s\-]/', '', Digits::toLatin($value)) ?? $value);
        }

        if (in_array($key, ['payment.account_number', 'brand.postal_code'], true)) {
            $value = Digits::toLatin($value);
        }

        if (in_array($key, ['payment.card_number', 'brand.phone', 'brand.national_id', 'brand.economic_code', 'post.sender_phone', 'post.sender_postal_code', 'post.sender_national_id'], true)) {
            $value = Digits::toLatin($value);
        }

        if ($key === 'payment.card_number') {
            $value = preg_replace('/[\s\-]/', '', $value) ?? $value;
        }

        return $value;
    }
}

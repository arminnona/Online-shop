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
            'post.sender_name' => ['nullable', 'string', 'max:80'],
            'post.sender_address' => ['nullable', 'string', 'max:300'],
            'post.sender_phone', 'post.sender_postal_code', 'post.sender_national_id' => ['nullable', 'string', 'max:20'],
            'post.logo_path' => ['nullable', 'string', 'max:200'],
            'payment.card_number' => ['nullable', 'string', 'regex:/^\d{16}$/'],
            'payment.card_holder', 'payment.cheque_payee' => ['nullable', 'string', 'max:100'],
            'payment.cheque_note', 'payment.receipt_note' => ['nullable', 'string', 'max:500'],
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

        if (in_array($key, ['payment.card_number', 'brand.phone', 'brand.national_id', 'brand.economic_code', 'post.sender_phone', 'post.sender_postal_code', 'post.sender_national_id'], true)) {
            $value = Digits::toLatin($value);
        }

        if ($key === 'payment.card_number') {
            $value = preg_replace('/[\s\-]/', '', $value) ?? $value;
        }

        return $value;
    }
}

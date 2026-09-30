<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * نام نقش‌های پیش‌فرض.
 *
 * نام‌ها انگلیسی‌اند چون در کد و دیتابیس استفاده می‌شوند؛ برچسب فارسی
 * برای نمایش در پنل است.
 *
 * @see docs/SPEC.md بخش ۱۷
 */
final class Roles
{
    public const SUPER_ADMIN = 'super-admin';

    public const SALES_MANAGER = 'sales-manager';

    public const ACCOUNTANT = 'accountant';

    public const WAREHOUSE_KEEPER = 'warehouse-keeper';

    public const SHIPPING_CLERK = 'shipping-clerk';

    public const PRODUCT_OPERATOR = 'product-operator';

    public const PARTNER = 'partner';

    public const CUSTOMER = 'customer';

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::SUPER_ADMIN => 'مدیر کل',
            self::SALES_MANAGER => 'مدیر فروش',
            self::ACCOUNTANT => 'حسابدار',
            self::WAREHOUSE_KEEPER => 'انباردار',
            self::SHIPPING_CLERK => 'مسئول ارسال',
            self::PRODUCT_OPERATOR => 'اپراتور محصولات',
            self::PARTNER => 'شریک',
            self::CUSTOMER => 'مشتری',
        ];
    }

    public static function label(string $role): string
    {
        return self::labels()[$role] ?? $role;
    }
}

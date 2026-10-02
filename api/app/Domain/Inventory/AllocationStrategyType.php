<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * روش کسر موجودی بین مالک‌ها، برای یک محصول (SPEC بخش ۱۰).
 *
 * فرم ثبت محصول این را نمی‌پرسد — کالای تازه مقدار پیش‌فرض سراسری را
 * می‌گیرد (`CatalogDefaults`) و فقط با ویرایش گروهی عوض می‌شود
 * (تصمیم ۶۷). چهار مقدار اینجا دقیقاً همان چهار روشی‌اند که SPEC
 * فهرست کرده؛ جای دومی برای این فهرست نیست — پیش از این، یک فهرست
 * جدا در `config/shop.php` بود که با SPEC نمی‌خواند (تصمیم ۱۴۴).
 *
 * @see docs/SPEC.md بخش ۱۰
 */
enum AllocationStrategyType: string
{
    case EqualRoundRobin = 'equal_round_robin';

    case ProportionalToStock = 'proportional_to_stock';

    case Priority = 'priority';

    case FirstInFirstOut = 'first_in_first_out';

    public function label(): string
    {
        return match ($this) {
            self::EqualRoundRobin => 'مساوی با چرخش',
            self::ProportionalToStock => 'به نسبت موجودی',
            self::Priority => 'اولویت‌دار',
            self::FirstInFirstOut => 'اول‌ورود (FIFO)',
        };
    }
}

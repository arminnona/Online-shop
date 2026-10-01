<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

/**
 * نتیجه تقسیم یک تعداد بین مالک‌ها.
 *
 * `shortfall` صفر نبودن یعنی موجودی کافی نبود. خود الگوریتم خطا
 * نمی‌دهد و کمبود را **برمی‌گرداند**: تصمیم اینکه سفارش رد شود یا تا
 * همان حد پذیرفته شود، کار لایه بالاتر است، نه کار تقسیم‌کننده.
 *
 * @see docs/SPEC.md بخش ۱۰
 */
final readonly class Allocation
{
    /**
     * @param  array<int, int>  $perOwner  شناسه مالک ← تعداد (فقط مالک‌هایی که سهم گرفتند)
     * @param  int  $shortfall  تعدادی که هیچ مالکی نداشت
     * @param  int|null  $lastOwnerId  آخرین مالکی که واحد باقیمانده گرفت؛ برای نوبت بعد
     */
    public function __construct(
        public array $perOwner,
        public int $shortfall,
        public ?int $lastOwnerId,
    ) {}

    public function isComplete(): bool
    {
        return $this->shortfall === 0;
    }

    public function total(): int
    {
        return array_sum($this->perOwner);
    }
}

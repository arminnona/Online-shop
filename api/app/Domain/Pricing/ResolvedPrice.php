<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

/**
 * نتیجه قیمت‌گذاری یک کالا برای یک مشتری و یک تعداد.
 *
 * @see docs/SPEC.md بخش ۶
 */
final readonly class ResolvedPrice
{
    /**
     * @param  int  $unitPriceRial  قیمت نهایی هر واحد، شامل مالیات
     * @param  int  $basePriceRial  قیمت پایه کالا، برای نمایش خط‌خورده
     * @param  PriceSource  $source  قیمت از کجا آمد
     * @param  PaymentType  $paymentType  نقدی یا چکی
     * @param  int|null  $maxChequeDays  حداکثر مدت چکِ قیمت برنده؛ فقط برای قیمت چکی
     */
    private function __construct(
        public int $unitPriceRial,
        public int $basePriceRial,
        public PriceSource $source,
        public PaymentType $paymentType,
        public ?int $maxChequeDays,
    ) {}

    public static function make(
        int $unitPriceRial,
        int $basePriceRial,
        PriceSource $source,
        PaymentType $paymentType = PaymentType::Cash,
        ?int $maxChequeDays = null,
    ): self {
        return new self($unitPriceRial, $basePriceRial, $source, $paymentType, $maxChequeDays);
    }

    /**
     * قیمت خط‌خورده، یا null اگر چیزی برای خط زدن نیست.
     *
     * SPEC: «اگر قیمت نهایی کمتر از قیمت پایه باشد، قیمت پایه خط‌خورده
     * کنارش نمایش داده می‌شود.» پس شرط، کمتر بودن است نه وجود جشنواره —
     * قیمت پله‌ای هم قیمت پایه را خط می‌زند.
     */
    public function compareAtRial(): ?int
    {
        return $this->unitPriceRial < $this->basePriceRial ? $this->basePriceRial : null;
    }

    /** مبلغ کل این ردیف. */
    public function totalRial(int $qty): int
    {
        return $this->unitPriceRial * $qty;
    }

    public function hasDiscount(): bool
    {
        return $this->compareAtRial() !== null;
    }
}

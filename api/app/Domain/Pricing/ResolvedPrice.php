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
     * @param  int|null  $maxChequeDays  سقف مدت طرح چک کالا؛ فقط برای قیمت چکی
     * @param  int|null  $chequeDays  روزی که قیمت چکی برایش حساب شد
     * @param  float|null  $chequePercent  درصدی که روی قیمت نقد نشست (پس از سهم پوشش)
     * @param  int|null  $cashUnitRial  قیمت نقدیِ پایهٔ همین قیمت چکی (بدون جشنواره)
     * @param  int|null  $chequeStep  گام انتخاب مدت طرح چک
     */
    private function __construct(
        public int $unitPriceRial,
        public int $basePriceRial,
        public PriceSource $source,
        public PaymentType $paymentType,
        public ?int $maxChequeDays,
        public ?int $chequeDays,
        public ?float $chequePercent,
        public ?int $cashUnitRial,
        public ?int $chequeStep,
    ) {}

    public static function make(
        int $unitPriceRial,
        int $basePriceRial,
        PriceSource $source,
        PaymentType $paymentType = PaymentType::Cash,
        ?int $maxChequeDays = null,
        ?int $chequeDays = null,
        ?float $chequePercent = null,
        ?int $cashUnitRial = null,
        ?int $chequeStep = null,
    ): self {
        return new self($unitPriceRial, $basePriceRial, $source, $paymentType, $maxChequeDays, $chequeDays, $chequePercent, $cashUnitRial, $chequeStep);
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

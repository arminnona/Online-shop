<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvedPrice;
use Illuminate\Database\Eloquent\Model;

/**
 * یک ردیف سبد، قیمت‌گذاری‌شده.
 *
 * مبلغ‌ها اینجا **حساب می‌شوند، نه ذخیره**: سبد قیمت را نگه نمی‌دارد و
 * هر بار از `ResolvePrice` می‌خواندش. دلیلش در migration ردیف سبد
 * نوشته شده.
 *
 * دو تعداد داریم و قاطی کردنشان حساب را خراب می‌کند:
 *   • `qty` به **واحد انتخابی** مشتری است (مثلاً ۳ جعبه)
 *   • `baseQty` به **واحد پایه** محصول است (۳ × ۱۲ = ۳۶ عدد)
 *
 * قیمت پله‌ای، سقف خرید و موجودی همه با `baseQty` سنجیده می‌شوند.
 *
 * @see docs/SPEC.md بخش ۱۲ — docs/ACCOUNTING.md بخش ۴
 */
final readonly class CartLine
{
    /**
     * @param  Model  $item  محصول یا پکیج
     * @param  int  $factor  ضریب تبدیل واحد انتخابی به واحد پایه
     * @param  int|null  $available  موجودی قابل خرید؛ null یعنی محدودیتی نیست
     * @param  string|null  $problem  دلیل اینکه این ردیف قابل خرید نیست
     * @param  ResolvedPrice|null  $chequePrice  قیمت چکی برای نمایش؛ فقط برای مشتری گروه `allow_cheque` و کالایی که قیمت چکی دارد (حساب سبد همچنان نقدی است)
     * @param  string|null  $choice  حالتی که مشتری برای این ردیف انتخاب کرده (`cash` یا `cheque`)؛ null یعنی سبد یک‌حالته (ثبت کارمند)
     * @param  string|null  $chequeNotice  چرا ردیفِ چکی نقدی حساب شد (گروه، چک برگشتی، بی‌اعتباری، طرح خاموش)
     */
    public function __construct(
        public int $cartItemId,
        public Model $item,
        public string $itemType,
        public int $qty,
        public int $baseQty,
        public int $factor,
        public ?int $unitId,
        public ?string $unitName,
        public ResolvedPrice $price,
        public int $grossRial,
        public int $netRial,
        public int $vatRial,
        public ?int $available,
        public ?string $problem,
        public ?ResolvedPrice $chequePrice = null,
        public ?string $choice = null,
        public ?string $chequeNotice = null,
    ) {}

    /** این ردیف با قیمت چکی حساب شده است؟ */
    public function isCheque(): bool
    {
        return $this->price->paymentType === PaymentType::Cheque;
    }

    public function isBuyable(): bool
    {
        return $this->problem === null;
    }

    /** قیمت هر **واحد انتخابی** — همان عددی که مشتری می‌بیند. */
    public function unitPriceRial(): int
    {
        return $this->price->unitPriceRial * $this->factor;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

/**
 * نتیجهٔ `ChequeEligibility`.
 */
final readonly class ChequeEligibilityResult
{
    /**
     * @param  int  $availableLimitRial  سقف باقی‌مانده (≥ ۰)، حتی وقتی مشتری به دلیل دیگری مجاز نیست
     * @param  int  $limitRial  سقف مؤثر
     * @param  int  $usedRial  مصرف فعلی
     */
    public function __construct(
        public bool $eligible,
        public int $availableLimitRial,
        public ?ChequeBlockReason $reason,
        public int $limitRial,
        public int $usedRial,
    ) {}
}

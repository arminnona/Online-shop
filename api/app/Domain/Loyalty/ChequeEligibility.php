<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Models\Customer;
use App\Support\Settings;

/**
 * آیا مشتری می‌تواند چکی بخرد، و تا چه مبلغ؟
 *
 * قاعده (LOYALTY_PLAN تصمیم ۴): گروه اجازه دهد، **و** چک برگشتیِ
 * تسویه‌نشده نداشته باشد، **و** سقف باقی‌مانده مثبت باشد. سقف باقی‌مانده =
 * سقف مؤثر (`ChequeLimit`) منهای مصرف (`ChequeExposure`).
 *
 * فقط می‌خواند؛ قفل نمی‌گیرد. ثبت سفارش خودش قبل از صدا زدن این کلاس
 * ردیف مشتری را قفل می‌کند.
 */
final class ChequeEligibility
{
    public function __construct(
        private readonly ChequeExposure $exposure,
        private readonly Settings $settings,
    ) {}

    public function for(Customer $customer): ChequeEligibilityResult
    {
        $customer->loadMissing('group');

        $limit = ChequeLimit::for($customer);
        $used = $this->exposure->forCustomer($customer);
        $available = max(0, $limit - $used);

        $reason = match (true) {
            ! $customer->group->allow_cheque => ChequeBlockReason::GroupNotAllowed,
            $this->exposure->hasUnsettledBounce($customer) => ChequeBlockReason::BouncedUnsettled,
            $available <= 0 => ChequeBlockReason::NoLimit,
            default => null,
        };

        return new ChequeEligibilityResult($reason === null, $available, $reason, $limit, $used);
    }

    /**
     * قیمت چکی در فروشگاه نشان داده شود؟ گروه مجاز و بدون چک برگشتی
     * (سقف پر، قیمت را پنهان نمی‌کند؛ فقط خرید را می‌بندد).
     */
    public function canSeeChequePrices(?Customer $customer): bool
    {
        if ($customer === null) {
            return false;
        }

        $customer->loadMissing('group');

        return $customer->group->allow_cheque
            && ! $this->exposure->hasUnsettledBounce($customer);
    }

    /**
     * قیمت چکی در **فهرست‌ها و صفحهٔ کالا** نشان داده شود؟
     *
     * جدا از `canSeeChequePrices` است که شرط خریدِ چکی است. دیدن قیمت با تنظیم
     * `cheque.price_visibility` تعیین می‌شود (همه، هر واردشده، یا فقط مجازها)؛
     * خریدن همیشه فقط برای مجازهاست و ثبت سفارش خودش می‌سنجد. سبد و پرداخت
     * همچنان از `canSeeChequePrices` استفاده می‌کنند.
     */
    public function canViewChequePrices(?Customer $customer): bool
    {
        return match ((string) $this->settings->get('cheque.price_visibility')) {
            'eligible' => $this->canSeeChequePrices($customer),
            'login' => $customer !== null,
            default => true,
        };
    }
}

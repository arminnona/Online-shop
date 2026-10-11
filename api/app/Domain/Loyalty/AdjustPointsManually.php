<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\PointsEntry;
use App\Support\ErrorCode;

/**
 * تغییر دستی امتیاز توسط ادمین.
 *
 * مانده ویرایش نمی‌شود: یک ردیف `manual` با **دلیل و نام ادمین** ثبت
 * می‌شود (علامت‌دار؛ منفی یعنی کسر). هر دو در دیتابیس هم CHECK‌اند،
 * ولی پیام فارسی درست از همین‌جا می‌آید. ثبت و محاسبه‌ی سطح را
 * `RecordPoints` انجام می‌دهد.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۲ — docs/SPEC.md بخش ۱۵
 */
final readonly class AdjustPointsManually
{
    public function __construct(private RecordPoints $recordPoints) {}

    /**
     * @throws ApiException
     */
    public function __invoke(Customer $customer, int $points, string $reason, int $userId): PointsEntry
    {
        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'برای تغییر دستی امتیاز دلیل اجباری است.',
                ['reason' => ['دلیل را بنویسید.']],
            );
        }

        return ($this->recordPoints)(
            customer: $customer,
            points: $points,
            type: PointsType::Manual,
            reason: trim($reason),
            userId: $userId,
        );
    }
}

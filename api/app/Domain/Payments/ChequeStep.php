<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Identity\Permissions;
use App\Support\Settings;

/**
 * مرحلهٔ بررسی یک چک، پیش از آنکه سرنوشت بانکی‌اش (`ChequeStatus`) شروع شود.
 *
 *   ثبت‌شده ← تأیید مبلغ و تاریخ ← تأیید صیادی ← دریافت اصل چک
 *
 * مشتری چک را در صفحهٔ پرداخت با مبلغ، تاریخ و شناسهٔ صیاد ثبت می‌کند و
 * کار دیگری ندارد؛ بقیهٔ مراحل کار ادمین است و هر تصمیم با نام تصمیم‌گیرنده
 * در `payment_cheque_events` می‌ماند.
 *
 * اینکه چک در کدام مرحله «پرداخت تأییدشده» شمرده شود (و سفارش وارد مراحل
 * پردازش شود) تنظیم `cheque.approve_at` است (`approvalStep`).
 *
 * چک‌های پیش از این طرح مرحله ندارند (`cheque_step` خالی) و مثل قبل
 * مستقیم «دریافت‌شده»‌اند.
 *
 * @see docs/CHEQUE_PLAN.md
 */
enum ChequeStep: string
{
    case Submitted = 'submitted';

    case TermsApproved = 'terms_approved';

    case SayadVerified = 'sayad_verified';

    case Received = 'received';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => 'ثبت‌شده، در انتظار بررسی',
            self::TermsApproved => 'مبلغ و تاریخ تأیید شد',
            self::SayadVerified => 'صیادی تأیید شد',
            self::Received => 'اصل چک دریافت شد',
        };
    }

    /** نام کاری که این مرحله را می‌سازد؛ روی دکمه‌ی پنل ادمین. */
    public function actionLabel(): string
    {
        return match ($this) {
            self::Submitted => 'ثبت چک',
            self::TermsApproved => 'تأیید مبلغ و تاریخ',
            self::SayadVerified => 'تأیید صیادی',
            self::Received => 'دریافت اصل چک',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Submitted => 0,
            self::TermsApproved => 1,
            self::SayadVerified => 2,
            self::Received => 3,
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Submitted => self::TermsApproved,
            self::TermsApproved => self::SayadVerified,
            self::SayadVerified => self::Received,
            self::Received => null,
        };
    }

    public function isAtLeast(self $other): bool
    {
        return $this->rank() >= $other->rank();
    }

    /** دسترسیِ رسیدن به این مرحله؛ صیادی دسترسی جدای مالی را می‌خواهد. */
    public function permission(): string
    {
        return $this === self::SayadVerified
            ? Permissions::CHEQUES_VERIFY_SAYAD
            : Permissions::PAYMENTS_REVIEW;
    }

    /** مرحله‌ای که در آن چک «پرداخت تأییدشده» می‌شود. */
    public static function approvalStep(Settings $settings): self
    {
        return match ($settings->get('cheque.approve_at')) {
            'terms' => self::TermsApproved,
            'received' => self::Received,
            default => self::SayadVerified,
        };
    }
}

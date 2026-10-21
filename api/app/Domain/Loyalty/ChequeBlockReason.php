<?php

declare(strict_types=1);

namespace App\Domain\Loyalty;

/**
 * دلیل اینکه مشتری نمی‌تواند خرید اعتباری کند.
 *
 * مقدارها برای API و فرانت ثابت‌اند (machine-readable)؛ ترتیب بررسی
 * در `ChequeEligibility` همین ترتیب تعریف است.
 *
 * @see docs/LOYALTY_PLAN.md تصمیم ۴ و ۵
 */
enum ChequeBlockReason: string
{
    /** گروه مشتری `allow_cheque` ندارد. */
    case GroupNotAllowed = 'group_not_allowed';

    /** چک برگشتیِ تسویه‌نشده دارد. */
    case BouncedUnsettled = 'bounced_unsettled';

    /** سقف باقی‌مانده صفر (یا منفی) است. */
    case NoLimit = 'no_limit';

    /** یک جملهٔ کوتاه: چه چیزی بسته است. */
    public function label(): string
    {
        return match ($this) {
            self::GroupNotAllowed => 'گروه شما اجازه خرید اعتباری ندارد.',
            self::BouncedUnsettled => 'به‌دلیل چک برگشتیِ تسویه‌نشده، خرید اعتباری برای شما بسته است.',
            self::NoLimit => 'سقف چک شما پر است یا صفر است.',
        };
    }

    /**
     * کارِ بعدی: چه چیزی این در را باز می‌کند.
     *
     * **کنار `label` می‌آید و جایش را نمی‌گیرد.** «نمی‌توانید» بدون
     * «چه کنید» مشتری را به پشتیبانی می‌فرستد یا — بدتر — به رقیب. هر
     * سه دلیل راه‌حل متفاوتی دارند و تا امروز هر سه یک متن می‌گرفتند.
     */
    public function hint(): string
    {
        return match ($this) {
            self::GroupNotAllowed => 'خرید اعتباری به گروه مشتری بستگی دارد و با خرید بیشتر یا تماس با پشتیبانی تغییر می‌کند.',
            self::BouncedUnsettled => 'پس از تسویهٔ چک برگشتی، خرید اعتباری و قیمت‌های چکی دوباره فعال می‌شوند.',
            self::NoLimit => 'با تسویه شدن چک‌های در جریان، همان مبلغ از سقف آزاد می‌شود؛ رسیدن به پلهٔ بعد هم سقف را بالا می‌برد.',
        };
    }

    /**
     * آیا صفحهٔ «شرایط خرید اعتباری» این یکی را حل می‌کند؟
     *
     * چک برگشتی را نه — آنجا پله و محاسبه است و مشتریِ چک‌برگشتی با
     * خرید بیشتر مشکلش حل نمی‌شود. فرستادنش به آن صفحه یعنی وقتش را
     * بگیریم و جواب نگیرد.
     */
    public function termsHelp(): bool
    {
        return $this !== self::BouncedUnsettled;
    }
}

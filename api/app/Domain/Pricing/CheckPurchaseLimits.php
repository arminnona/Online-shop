<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Exceptions\ApiException;
use App\Models\CustomerGroup;
use App\Models\PurchaseLimit;
use App\Support\ErrorCode;
use App\Support\JalaliMonth;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * بررسی سقف خرید یک کالا.
 *
 * چهار قاعده، به همین ترتیب:
 *
 *   ۱. **حداقل تعداد** در هر سفارش
 *   ۲. **مضرب خرید** — پیش از سقف‌ها، چون تعداد غلط را اصلاح می‌کند
 *   ۳. **حداکثر در هر سفارش**
 *   ۴. **حداکثر در ماه شمسی**، با احتساب خریدهای قبلی همان ماه
 *
 * پیام خطا همیشه **عدد مجاز باقیمانده** را می‌گوید، نه فقط «بیش از حد
 * مجاز». SPEC همین را خواسته و دلیلش روشن است: مشتری عمده‌فروش باید
 * بداند چند تا می‌تواند بردارد، وگرنه با آزمون‌وخطا عدد را پیدا می‌کند.
 *
 * این بررسی **دو بار** انجام می‌شود: هنگام افزودن به سبد و دوباره هنگام
 * ثبت سفارش. بین آن دو، هم سقف می‌تواند عوض شود و هم خرید دیگری در
 * همان ماه ثبت شود.
 *
 * @see docs/SPEC.md بخش ۸
 */
final readonly class CheckPurchaseLimits
{
    public function __construct(
        private MonthlyPurchaseTally $tally,
        private Settings $settings,
    ) {}

    /**
     * @param  Model  $item  محصول یا پکیج
     * @param  int|null  $groupId  گروه مشتری؛ null یعنی گروه پیش‌فرض
     * @param  int|null  $customerId  برای سقف ماهانه؛ null یعنی مهمان، که سابقه ماهانه ندارد
     *
     * @throws ApiException اگر تعداد مجاز نباشد
     */
    public function check(Model $item, int $qty, ?int $groupId, ?int $customerId = null): void
    {
        $limit = $this->limitFor($item, $groupId);

        if ($limit === null) {
            return;
        }

        $this->checkMinimum($limit, $qty);
        $this->checkStep($limit, $qty);
        $this->checkPerOrder($limit, $qty);
        $this->checkMonthly($item, $limit, $qty, $customerId);
    }

    /**
     * تعداد مجاز باقیمانده برای این مشتری، یا null اگر محدودیتی نیست.
     *
     * فروشگاه این عدد را پیش از خطا نشان می‌دهد: «حداکثر ۴۰ عدد در این
     * ماه». بدون آن، تنها راه فهمیدن سقف، خوردن به خطا بود.
     */
    public function remainingFor(Model $item, ?int $groupId, ?int $customerId = null): ?int
    {
        $limit = $this->limitFor($item, $groupId);

        if ($limit === null) {
            return null;
        }

        $caps = array_values(array_filter([
            $limit->max_per_order,
            $this->monthlyRemaining($item, $limit, $customerId),
        ], fn (?int $value): bool => $value !== null));

        return $caps === [] ? null : min($caps);
    }

    /**
     * @throws ApiException
     */
    private function checkMinimum(PurchaseLimit $limit, int $qty): void
    {
        if ($limit->min_qty === null || $qty >= $limit->min_qty) {
            return;
        }

        throw new ApiException(
            ErrorCode::LIMIT_MIN_QTY,
            "حداقل تعداد خرید این کالا {$limit->min_qty} عدد است.",
            422,
        );
    }

    /**
     * @throws ApiException
     */
    private function checkStep(PurchaseLimit $limit, int $qty): void
    {
        if ($limit->step === null || $qty % $limit->step === 0) {
            return;
        }

        /*
         | نزدیک‌ترین مضربِ مجاز هم گفته می‌شود. «فقط مضرب ۱۲» برای
         | کسی که ۲۰ زده، جواب نمی‌دهد؛ «۱۲ یا ۲۴» جواب می‌دهد.
         */
        $lower = intdiv($qty, $limit->step) * $limit->step;
        $upper = $lower + $limit->step;

        $suggestion = $lower >= $limit->step ? "{$lower} یا {$upper}" : (string) $upper;

        throw new ApiException(
            ErrorCode::LIMIT_STEP_MISMATCH,
            "تعداد این کالا باید مضرب {$limit->step} باشد؛ مثلاً {$suggestion} عدد.",
            422,
        );
    }

    /**
     * @throws ApiException
     */
    private function checkPerOrder(PurchaseLimit $limit, int $qty): void
    {
        if ($limit->max_per_order === null || $qty <= $limit->max_per_order) {
            return;
        }

        throw new ApiException(
            ErrorCode::LIMIT_PER_ORDER_EXCEEDED,
            "حداکثر {$limit->max_per_order} عدد از این کالا در هر سفارش قابل خرید است.",
            422,
        );
    }

    /**
     * @throws ApiException
     */
    private function checkMonthly(Model $item, PurchaseLimit $limit, int $qty, ?int $customerId): void
    {
        $remaining = $this->monthlyRemaining($item, $limit, $customerId);

        if ($remaining === null || $qty <= $remaining) {
            return;
        }

        $month = JalaliMonth::containing()->label();

        $message = $remaining === 0
            ? "سهمیه خرید این کالا در {$month} تمام شده است."
            : "در {$month} فقط {$remaining} عدد دیگر از این کالا می‌توانید بخرید.";

        throw new ApiException(ErrorCode::LIMIT_MONTHLY_EXCEEDED, $message, 422);
    }

    /**
     * باقیمانده سهمیه ماهانه، یا null اگر سقف ماهانه ندارد.
     *
     * مهمان سابقه ماهانه ندارد، ولی سقف ماهانه‌اش هم بی‌معنا نیست: تا
     * وقتی حساب نساخته، هر سفارشش از صفر شروع می‌شود. پس برای او سقف
     * ماهانه همان سقف است، نه بی‌نهایت.
     */
    private function monthlyRemaining(Model $item, PurchaseLimit $limit, ?int $customerId): ?int
    {
        if ($limit->max_per_month === null) {
            return null;
        }

        if ($customerId === null) {
            return $limit->max_per_month;
        }

        $alreadyBought = $this->tally->quantityFor(
            $item,
            $customerId,
            JalaliMonth::containing(),
        );

        return max(0, $limit->max_per_month - $alreadyBought);
    }

    /**
     * ردیف سقف این کالا برای این گروه.
     *
     * ردیفی که همه ستون‌هایش خالی است با نبودن ردیف یکی است، پس همان
     * null برمی‌گردد و فراخوان شرط اضافه لازم ندارد.
     */
    private function limitFor(Model $item, ?int $groupId): ?PurchaseLimit
    {
        $groupId ??= CustomerGroup::default()->id;

        /** @var PurchaseLimit|null $limit */
        $limit = $item->purchaseLimits() // @phpstan-ignore method.notFound
            ->where('group_id', $groupId)
            ->first();

        if ($limit === null || $limit->isEmpty()) {
            return null;
        }

        return $limit;
    }

    /**
     * اجزای پکیج در سقف خود محصول هم شمرده شوند.
     *
     * پیش‌فرض خاموش است. بخش سفارش این را می‌خواند تا بداند هنگام خرید
     * پکیج، سقف محصولات داخلش را هم بررسی کند یا نه.
     */
    public function countsPackageComponents(): bool
    {
        return $this->settings->bool('limits.count_package_components');
    }
}

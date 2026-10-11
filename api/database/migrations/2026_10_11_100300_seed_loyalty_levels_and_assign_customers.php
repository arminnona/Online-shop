<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * مایگریشن داده: سطح پایه، و سطح اولیه‌ی چکی برای مشتری‌های فعلی.
 *
 * ۱. سطح پایه (`min_points = 0`، سقف چک صفر) ساخته می‌شود و همه‌ی
 *    مشتری‌های موجود روی آن می‌روند.
 *
 * ۲. تا اینجا اجازه‌ی چک فقط روی **گروه** (`allow_cheque`) بود. فاز ۳
 *    به‌جای آن سقف سطح را می‌خواند؛ اگر مشتری‌های چکی فعلی روی سطح
 *    پایه (سقف صفر) بمانند، یک‌شبه چک را از دست می‌دهند. برای همین
 *    **یک** سطح اضافه «پایه چکی» ساخته می‌شود و مشتری‌هایی که گروهشان
 *    `allow_cheque = true` است با `level_locked = true` در آن می‌نشینند
 *    (قفل: امتیاز صفر آن‌ها را به سطح پایه برنگرداند).
 *
 * **عددهای این سطح حدس‌اند، نه تصمیم کسب‌وکار.** سقف چک جایگزین
 * `STARTER_CHEQUE_LIMIT_RIAL` است؛ ادمین باید بعد از اجرا از پنل
 * درستش کند. `ship_before_cheque_clears` فقط وقتی true است که **همه**‌ی
 * گروه‌های چکی true باشند، تا ارسال زودتر از قبل ناخواسته باز نشود.
 *
 * امتیاز از تاریخچه‌ی سفارش‌ها پر **نمی‌شود** (TODO فاز ۴ در
 * docs/LOYALTY_PLAN.md): قاعده‌ی کسب امتیاز («بعد از تسویه») هنوز
 * پیاده نشده و پر کردن زودتر از آن، دو قاعده می‌سازد.
 *
 * بارها اجرا شدنش بی‌خطر است: سطحی که هست دوباره ساخته نمی‌شود.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۱
 */
return new class extends Migration
{
    /** نام سطح اولیه برای مشتری‌های چکیِ فعلی. */
    private const STARTER_CHEQUE_NAME = 'پایه چکی';

    /**
     * حداقل امتیاز سطح چکی؛ فقط باید از صفر بیشتر باشد (یکتایی). این
     * مشتری‌ها قفل‌اند و امتیازشان در جای‌گیری‌شان نقشی ندارد.
     */
    private const STARTER_CHEQUE_MIN_POINTS = 100;

    /** سقف چک جایگزین: ۵۰۰ میلیون ریال. **باید** ادمین درستش کند. */
    private const STARTER_CHEQUE_LIMIT_RIAL = 500_000_000;

    public function up(): void
    {
        $now = now();

        $baseId = DB::table('loyalty_levels')->where('min_points', 0)->value('id');

        if ($baseId === null) {
            $baseId = DB::table('loyalty_levels')->insertGetId([
                'name' => 'پایه',
                'min_points' => 0,
                'cheque_limit_rial' => 0,
                'ship_before_cheque_clears' => false,
                'sort' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('customers')->whereNull('level_id')->update(['level_id' => $baseId]);

        $chequeGroups = DB::table('customer_groups')->where('allow_cheque', true)->get();

        if ($chequeGroups->isEmpty()) {
            return;
        }

        $chequeCustomers = DB::table('customers')
            ->whereIn('group_id', $chequeGroups->pluck('id'))
            ->where('level_id', $baseId);

        if (! $chequeCustomers->exists()) {
            return;
        }

        $starterId = DB::table('loyalty_levels')
            ->where('name', self::STARTER_CHEQUE_NAME)
            ->value('id');

        $starterId ??= DB::table('loyalty_levels')->insertGetId([
            'name' => self::STARTER_CHEQUE_NAME,
            'min_points' => self::STARTER_CHEQUE_MIN_POINTS,
            'cheque_limit_rial' => self::STARTER_CHEQUE_LIMIT_RIAL,
            'ship_before_cheque_clears' => $chequeGroups->every(
                fn (object $group): bool => (bool) $group->ship_before_cheque_clears
            ),
            'sort' => 10,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $chequeCustomers->update(['level_id' => $starterId, 'level_locked' => true]);
    }

    public function down(): void
    {
        // سطح‌ها و جایگاه مشتری‌ها با حذف جدول و ستون در مایگریشن‌های
        // قبلی برمی‌گردد؛ چیزی برای وارونه کردن اینجا نمانده.
    }
};

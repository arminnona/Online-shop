<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * طرح چکِ یک کالا یا پکیج: «چند روز ← چند درصد روی قیمت نقد».
 *
 * طرح یک خط شکسته است که از (روز ۰، ۰٪) شروع می‌شود و تا آخرین نقطه
 * (= سقف مدت) می‌رود. بین دو نقطه **روزشمار** است: درصد به نسبت روز
 * بالا می‌رود. پس «روز ۰: ۱۰ میلیون، روز ۳۰: ۱۱ میلیون» در روز ۱۵ می‌شود
 * ۱۰٫۵ میلیون.
 *
 *   • **پیش‌فرض** (`cheque_mode = default`): یک خط راست با سود ماهانهٔ
 *     تنظیمات (۳٪ ماهانه = ۰٫۱٪ هر روز) تا سقف مدت تنظیمات. با عوض شدن
 *     تنظیمات، همهٔ کالاهای پیش‌فرض با هم عوض می‌شوند.
 *   • **دستی** (`cheque_mode = manual`): نقطه‌های خود کالا. ادمین هر نقطه
 *     را با درصد یا با قیمت وارد می‌کند، ولی ذخیره همیشه درصد است تا روی
 *     همهٔ گروه‌ها و پله‌های قیمت بنشیند.
 *   • **خاموش** (`cheque_mode = off`): با چک فروخته نمی‌شود.
 *   • **قدیمی** (`cheque_mode` خالی): کالایی که هنوز فقط «قیمت پایه چکی» دارد (پیش از این
 *     طرح) یک طرح دستی تک‌نقطه می‌گیرد که در روز سقف، همان قیمت را می‌دهد.
 *
 * درصد عدد اعشاری است، نه صدم درصد: تبدیل قیمت دستی به درصد نباید آن
 * قیمت را چند تومان جابه‌جا کند.
 *
 * @see docs/CHEQUE_PLAN.md
 */
final readonly class ChequePlan
{
    public const MODE_DEFAULT = 'default';

    public const MODE_MANUAL = 'manual';

    /** خاموش، صریح: قیمت چکی قدیمیِ کالا هم دیگر خوانده نمی‌شود. */
    public const MODE_OFF = 'off';

    /** سقف مطلق هر طرح؛ همان سقف قدیم مدت چک. */
    public const MAX_DAYS = 365;

    /**
     * @param  list<array{day: int, percent: float}>  $points  مرتب بر اساس روز، بدون نقطهٔ روز صفر
     */
    private function __construct(
        public string $mode,
        public array $points,
        public int $step = 1,
    ) {}

    /** گام‌های مجاز انتخاب مدت. */
    public const STEPS = [1, 10, 15, 30];

    /** همین طرح با گام دیگر. */
    public function withStep(int $step): self
    {
        return new self($this->mode, $this->points, in_array($step, self::STEPS, true) ? $step : 1);
    }

    /** گام این کالا: گام خودش، وگرنه گام تنظیمات. */
    public static function stepFor(Model $item, Settings $settings): int
    {
        $own = $item->getAttribute('cheque_step');
        $step = $own === null ? $settings->int('cheque.default_step') : (int) $own;

        return in_array($step, self::STEPS, true) ? $step : 1;
    }

    /**
     * روزهای قابل انتخاب: مضرب‌های گام تا سقف، به‌علاوه‌ی خود سقف.
     *
     * سقف همیشه قابل انتخاب است حتی اگر مضرب گام نباشد (مثلاً گام ماهانه با
     * سقف ۴۵ روز): «بیشترین مهلت» نباید به خاطر گام از دست برود.
     */
    public static function allowsDay(int $day, int $step, int $limit): bool
    {
        if ($day < 0 || $day > $limit) {
            return false;
        }

        return $day === $limit || $day % max(1, $step) === 0;
    }

    /** نزدیک‌ترین روز مجاز. */
    public static function snap(int $day, int $step, int $limit): int
    {
        $day = max(0, min($limit, $day));
        $stepped = min($limit, (int) round($day / max(1, $step)) * max(1, $step));

        return abs($limit - $day) < abs($stepped - $day) ? $limit : $stepped;
    }

    /** طرح این کالا، یا null اگر کالا با چک فروخته نمی‌شود. */
    public static function for(Model $item, Settings $settings): ?self
    {
        $mode = $item->getAttribute('cheque_mode');

        if ($mode === self::MODE_OFF) {
            return null;
        }

        $step = self::stepFor($item, $settings);

        if ($mode === self::MODE_DEFAULT) {
            return self::default($settings)->withStep($step);
        }

        if ($mode === self::MODE_MANUAL) {
            /** @var mixed $points */
            $points = $item->getAttribute('cheque_points');

            return self::manual(is_array($points) ? $points : [])?->withStep($step);
        }

        return self::legacy($item)?->withStep($step);
    }

    public static function default(Settings $settings): self
    {
        $days = max(1, min(self::MAX_DAYS, $settings->int('cheque.default_max_days')));
        $monthly = $settings->int('cheque.default_monthly_bp') / 100;

        return new self(self::MODE_DEFAULT, [
            ['day' => $days, 'percent' => round($monthly * $days / 30, 6)],
        ]);
    }

    /**
     * @param  array<int, mixed>  $points
     */
    public static function manual(array $points): ?self
    {
        $clean = [];

        foreach ($points as $point) {
            if (! is_array($point)) {
                continue;
            }

            $day = (int) ($point['day'] ?? 0);

            if ($day < 1 || $day > self::MAX_DAYS) {
                continue;
            }

            $clean[$day] = ['day' => $day, 'percent' => max(0.0, (float) ($point['percent'] ?? 0))];
        }

        if ($clean === []) {
            return null;
        }

        ksort($clean);

        return new self(self::MODE_MANUAL, array_values($clean));
    }

    /** قیمت چکی ثابتِ پیش از طرح ← تک‌نقطه در روز سقف. */
    private static function legacy(Model $item): ?self
    {
        $cheque = $item->getAttribute('base_cheque_price_rial');
        $base = (int) $item->getAttribute('base_price_rial');

        if ($cheque === null || $base <= 0) {
            return null;
        }

        $days = (int) ($item->getAttribute('base_cheque_max_days') ?? 30);

        return new self(self::MODE_MANUAL, [[
            'day' => max(1, min(self::MAX_DAYS, $days)),
            'percent' => max(0.0, ((int) $cheque - $base) / $base * 100),
        ]]);
    }

    /** سقف مدت: روزِ آخرین نقطه. */
    public function maxDays(): int
    {
        return $this->points[array_key_last($this->points)]['day'];
    }

    /**
     * درصد افزوده در این روز؛ روز بیرون از بازه به ۰ یا سقف می‌چسبد.
     *
     * فرانت (`web/src/lib/cheque-math.ts`) همین را خط به خط دارد تا
     * نمودار حین کشیدن، بدون درخواست، همان عدد سرور را نشان بدهد.
     */
    public function percentAt(int $day): float
    {
        $day = max(0, min($this->maxDays(), $day));

        $previousDay = 0;
        $previousPercent = 0.0;

        foreach ($this->points as $point) {
            if ($day <= $point['day']) {
                $span = $point['day'] - $previousDay;

                return $span <= 0
                    ? $point['percent']
                    : $previousPercent + ($point['percent'] - $previousPercent) * ($day - $previousDay) / $span;
            }

            $previousDay = $point['day'];
            $previousPercent = $point['percent'];
        }

        return $previousPercent;
    }

    /**
     * قیمت چکی یک واحد.
     *
     * @param  float  $coverage  سهمی از سود که گرفته می‌شود (۰ تا ۱)؛ وقتی سقف
     *                           اعتبار چکی مشتری فقط بخشی از سفارش را پوشش
     *                           می‌دهد، سود فقط روی همان بخش است.
     */
    public static function unitPrice(int $cashUnitRial, float $percent, float $coverage = 1.0): int
    {
        return (int) round($cashUnitRial * (1 + $percent * $coverage / 100));
    }

    /**
     * @return array{mode: string, max_days: int, step: int, points: list<array{day: int, percent: float}>}
     */
    public function toArray(): array
    {
        return [
            'mode' => $this->mode,
            'max_days' => $this->maxDays(),
            'step' => $this->step,
            'points' => $this->points,
        ];
    }
}

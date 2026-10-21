<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Pricing\ChequePlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * قاعده‌های «طرح چک» در فرم محصول و پکیج — یک جا، برای هر دو.
 *
 *   • `cheque_mode`: off | default | manual
 *   • `cheque_points`: نقطه‌های روز ← درصد (فقط حالت دستی)؛ درصد اعشاری است
 *     چون ادمین ممکن است «قیمت» زده باشد و فرم آن را به درصد تبدیل کرده.
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class ChequePlanRules
{
    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'cheque_mode' => ['nullable', Rule::in([ChequePlan::MODE_OFF, ChequePlan::MODE_DEFAULT, ChequePlan::MODE_MANUAL])],
            'cheque_points' => ['nullable', 'array', 'max:20'],
            'cheque_step' => ['nullable', 'integer', Rule::in(ChequePlan::STEPS)],
            'cheque_points.*.day' => ['required', 'integer', 'min:1', 'max:'.ChequePlan::MAX_DAYS],
            'cheque_points.*.percent' => ['required', 'numeric', 'min:0', 'max:1000'],
        ];
    }

    /** حالت دستی دست‌کم یک نقطه می‌خواهد و روز تکراری نمی‌پذیرد. */
    public static function after(Request $request, Validator $validator, ?Model $current): void
    {
        $mode = $request->input('cheque_mode', $current?->getAttribute('cheque_mode'));

        if ($mode !== ChequePlan::MODE_MANUAL) {
            return;
        }

        $points = $request->has('cheque_points')
            ? $request->input('cheque_points')
            : $current?->getAttribute('cheque_points');

        if (! is_array($points) || $points === []) {
            $validator->errors()->add('cheque_points', 'برای طرح دستی دست‌کم یک نقطه (روز و درصد یا قیمت) وارد کنید.');

            return;
        }

        $days = array_map(fn (mixed $p): int => is_array($p) ? (int) ($p['day'] ?? 0) : 0, $points);

        if (count($days) !== count(array_unique($days))) {
            $validator->errors()->add('cheque_points', 'هر روز فقط یک بار می‌تواند در طرح بیاید.');
        }
    }

    /**
     * نقطه‌ها مرتب و تمیز، برای ذخیره.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function normalize(array $data): array
    {
        if (! array_key_exists('cheque_points', $data)) {
            return $data;
        }

        $points = is_array($data['cheque_points']) ? $data['cheque_points'] : [];
        $plan = ChequePlan::manual($points);

        $data['cheque_points'] = $plan === null ? null : array_map(
            fn (array $p): array => ['day' => $p['day'], 'percent' => round($p['percent'], 4)],
            $plan->points,
        );

        return $data;
    }

    /** طرح چک هم قیمت است: تغییرش `prices.edit` می‌خواهد. */
    public static function changes(Request $request, Model $current): bool
    {
        if ($request->has('cheque_mode') && $request->input('cheque_mode') !== $current->getAttribute('cheque_mode')) {
            return true;
        }

        if ($request->has('cheque_step') && $request->input('cheque_step') !== null
            && (int) $request->input('cheque_step') !== $current->getAttribute('cheque_step')) {
            return true;
        }

        if (! $request->has('cheque_points')) {
            return false;
        }

        $sent = self::normalize(['cheque_points' => $request->input('cheque_points')])['cheque_points'];

        return json_encode($sent) !== json_encode(self::normalize(['cheque_points' => $current->getAttribute('cheque_points')])['cheque_points']);
    }
}

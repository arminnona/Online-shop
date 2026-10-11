<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Models\LoyaltyLevel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ساخت و ویرایش سطح مشتری.
 *
 * `min_points` یکتاست و سطح پایه (صفر) ساخته‌شدنی نیست و عوض هم
 * نمی‌شود: بدون سطحی در صفر، مشتری تازه بی‌سطح می‌ماند.
 */
class LoyaltyLevelRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $level = $this->route('level');
        $id = $level instanceof LoyaltyLevel ? $level->id : null;

        return [
            'name' => ['required', 'string', 'max:150'],
            'min_points' => [
                'required', 'integer', 'min:0', 'max:2000000000',
                Rule::unique('loyalty_levels', 'min_points')->ignore($id),
            ],
            'cheque_limit_rial' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'ship_before_cheque_clears' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:32767'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'نام سطح را وارد کنید.',
            'min_points.required' => 'حداقل امتیاز سطح را وارد کنید.',
            'min_points.unique' => 'سطح دیگری با همین حداقل امتیاز وجود دارد.',
            'min_points.min' => 'حداقل امتیاز نمی‌تواند منفی باشد.',
            'cheque_limit_rial.required' => 'سقف چک را وارد کنید (صفر یعنی بدون چک).',
            'cheque_limit_rial.min' => 'سقف چک نمی‌تواند منفی باشد.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $level = $this->route('level');

                if ($level instanceof LoyaltyLevel
                    && $level->isBase()
                    && (int) $this->input('min_points') !== 0) {
                    $validator->errors()->add(
                        'min_points',
                        'حداقل امتیاز سطح پایه همیشه صفر است.'
                    );
                }

                // سطح پایه با ساخت سطح تازه تکرار نمی‌شود (ایندکس یکتا هم دارد).
                if (! $level instanceof LoyaltyLevel && (int) $this->input('min_points') === 0) {
                    $validator->errors()->add(
                        'min_points',
                        'سطح پایه از قبل وجود دارد؛ حداقل امتیاز سطح تازه باید بیشتر از صفر باشد.'
                    );
                }
            },
        ];
    }
}

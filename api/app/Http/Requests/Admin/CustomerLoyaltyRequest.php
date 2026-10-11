<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * قفل سطح، سطح دستی و override سقف چک یک مشتری.
 *
 * هر سه اختیاری‌اند و فقط کلیدهای فرستاده‌شده عوض می‌شوند.
 * `cheque_limit_override_rial: null` یعنی «override را بردار».
 */
class CustomerLoyaltyRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'level_id' => ['sometimes', 'integer', 'exists:loyalty_levels,id'],
            'level_locked' => ['sometimes', 'boolean'],
            'cheque_limit_override_rial' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:999999999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'level_id.exists' => 'سطح پیدا نشد.',
            'cheque_limit_override_rial.min' => 'سقف چک نمی‌تواند منفی باشد.',
        ];
    }
}

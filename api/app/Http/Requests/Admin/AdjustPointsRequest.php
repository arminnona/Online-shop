<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * تغییر دستی امتیاز: عدد علامت‌دار غیرصفر و دلیل اجباری.
 */
class AdjustPointsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'points' => ['required', 'integer', 'not_in:0', 'between:-1000000000,1000000000'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'points.required' => 'مقدار امتیاز را وارد کنید (منفی یعنی کسر).',
            'points.not_in' => 'مقدار امتیاز نمی‌تواند صفر باشد.',
            'reason.required' => 'دلیل تغییر امتیاز را بنویسید.',
        ];
    }
}

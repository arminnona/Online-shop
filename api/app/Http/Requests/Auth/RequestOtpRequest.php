<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Domain\Identity\Mobile;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RequestOtpRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.required' => 'شماره موبایل را وارد کنید.',
        ];
    }

    /**
     * شماره قبل از اعتبارسنجی یکسان می‌شود، تا «۰۹۱۲…» و «+98912…» هم
     * قبول شوند و همان شکل یکسان به منطق برسد.
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->normalizedMobile() === null) {
                    $validator->errors()->add(
                        'mobile',
                        'شماره موبایل درست نیست. نمونه درست: ۰۹۱۲۳۴۵۶۷۸۹'
                    );
                }
            },
        ];
    }

    public function normalizedMobile(): ?string
    {
        return Mobile::normalize($this->string('mobile')->toString());
    }
}

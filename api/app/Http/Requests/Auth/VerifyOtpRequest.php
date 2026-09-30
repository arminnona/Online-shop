<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Domain\Identity\Mobile;
use App\Support\Digits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class VerifyOtpRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mobile' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'max:10'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mobile.required' => 'شماره موبایل را وارد کنید.',
            'code.required' => 'کد را وارد کنید.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->normalizedMobile() === null) {
                    $validator->errors()->add('mobile', 'شماره موبایل درست نیست.');
                }

                // کد ممکن است با ارقام فارسی وارد شود.
                if (preg_match('/^\d+$/', $this->normalizedCode()) !== 1) {
                    $validator->errors()->add('code', 'کد باید فقط رقم باشد.');
                }
            },
        ];
    }

    public function normalizedMobile(): ?string
    {
        return Mobile::normalize($this->string('mobile')->toString());
    }

    public function normalizedCode(): string
    {
        return Digits::toLatin(trim($this->string('code')->toString()));
    }
}

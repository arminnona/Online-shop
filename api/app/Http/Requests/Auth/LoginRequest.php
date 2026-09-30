<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // نام کاربری یا شماره موبایل؛ سرویس خودش تشخیص می‌دهد کدام است.
            'identifier' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifier.required' => 'شماره موبایل یا نام کاربری را وارد کنید.',
            'password.required' => 'رمز را وارد کنید.',
        ];
    }
}

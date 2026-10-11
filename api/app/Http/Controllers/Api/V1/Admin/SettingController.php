<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * تنظیم‌های سراسری.
 *
 * در فاز ۱ فقط یک تنظیم دارد: شمردن اجزای پکیج در سقف محصول. با آمدن
 * ارسال و مالیات و پیامک، همین endpoint رشد می‌کند و شکل پاسخ عوض
 * نمی‌شود، چون کلیدها از `config('shop.setting_defaults')` می‌آیند نه
 * از فهرست دستی.
 *
 * @see docs/SPEC.md بخش ۸
 */
class SettingController extends Controller
{
    /** سقف تنظیم‌های `loyalty.*`؛ جلوی تایپ اشتباه صفرهای اضافه را می‌گیرد. */
    private const LOYALTY_SETTING_MAX = 1_000_000;

    public function __construct(private readonly Settings $settings) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }

    public function update(Request $request): JsonResponse
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config('shop.setting_defaults', []);

        $validated = $request->validate([
            'settings' => ['required', 'array'],
            // کلید ناشناخته رد می‌شود، وگرنه پنل می‌توانست کلید دلخواه
            // بسازد و تنظیم واقعی را با غلط تایپی خاموش بگذارد.
            'settings.*' => ['present'],
        ]);

        /** @var array<string, mixed> $incoming */
        $incoming = $validated['settings'];

        foreach ($incoming as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                return ApiResponse::error(
                    'VALIDATION_FAILED',
                    "تنظیم ناشناخته: {$key}",
                    422,
                );
            }

            // تنظیم‌های امتیاز: عدد صحیح غیرمنفی و معقول؛ مقدار منفی
            // یا غیرعددی «امتیاز خرید» را وارونه یا نامعلوم می‌کرد.
            if (str_starts_with($key, 'loyalty.')
                && (filter_var($value, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 0, 'max_range' => self::LOYALTY_SETTING_MAX],
                ]) === false)) {
                return ApiResponse::error(
                    'VALIDATION_FAILED',
                    "مقدار «{$key}» باید عدد صحیح بین ۰ و ".self::LOYALTY_SETTING_MAX.' باشد.',
                    422,
                );
            }

            $this->settings->set($key, $this->coerce($defaults[$key], $value));
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }

    /**
     * مقدار ورودی را به نوع پیش‌فرض همان کلید درمی‌آورد.
     *
     * فرم HTML همه چیز را رشته می‌فرستد. بدون این، «false» رشته‌ای در
     * JSON ذخیره می‌شد و هر بار **true** خوانده می‌شد، و «0» رشته‌ای
     * در مقایسه عددی جای ناجور می‌افتاد.
     */
    private function coerce(mixed $default, mixed $value): mixed
    {
        return match (true) {
            is_bool($default) => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            is_int($default) => (int) $value,
            default => $value,
        };
    }
}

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

            // نوع از پیش‌فرض گرفته می‌شود: بولی باید بولی بماند، وگرنه
            // «false» رشته‌ای در JSON ذخیره می‌شد و همیشه true می‌خواند.
            $this->settings->set($key, is_bool($defaults[$key]) ? (bool) $value : $value);
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }
}

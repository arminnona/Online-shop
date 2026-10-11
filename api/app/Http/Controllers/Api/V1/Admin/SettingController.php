<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\SettingRules;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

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

        $values = [];
        $errors = [];

        foreach ($incoming as $key => $value) {
            if (! array_key_exists($key, $defaults)) {
                return ApiResponse::error(
                    'VALIDATION_FAILED',
                    "تنظیم ناشناخته: {$key}",
                    422,
                );
            }

            $normalized = SettingRules::normalize($key, $defaults[$key], $value);

            $validator = Validator::make(
                ['value' => $normalized],
                ['value' => SettingRules::for($key)],
                [],
                ['value' => $key],
            );

            if ($validator->fails()) {
                $errors["settings.{$key}"] = $validator->errors()->all();

                continue;
            }

            $values[$key] = $normalized;
        }

        if ($errors !== []) {
            return ApiResponse::error('VALIDATION_FAILED', 'مقدار برخی تنظیم‌ها معتبر نیست.', 422, $errors);
        }

        // همه یا هیچ: یک مقدار بد نباید نیمی از تنظیم‌ها را ذخیره کند.
        foreach ($values as $key => $value) {
            $old = $this->settings->get($key);

            if ($old === $value) {
                continue;
            }

            $this->settings->set($key, $value);

            // کلید تنظیم رشته است و با subject_id عددی لاگ نمی‌خواند؛ پس
            // بدون subject و با کلید در properties ثبت می‌شود.
            activity('setting')
                ->causedBy($request->user())
                ->event('updated')
                ->withProperties(['key' => $key, 'old' => $old, 'new' => $value])
                ->log('updated');
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Media\ImageStore;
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
    public function __construct(
        private readonly Settings $settings,
        private readonly ImageStore $images,
    ) {}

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

            // مسیر لوگو فقط با آپلود عوض می‌شود؛ فرم تنظیم‌ها مقدار کهنه‌اش را
            // نباید روی فایل تازه بنویسد.
            if (in_array($key, ['post.logo_path', 'invoice.stamp_path'], true)) {
                continue;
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

    /**
     * لوگوی برچسب پست.
     *
     * آپلود جدا از ذخیرهٔ عادی تنظیم‌هاست: فایل است و نه متن، و ذخیرهٔ
     * فرم نباید مسیر فایل را با مقدار کهنهٔ صفحه بازنویسی کند.
     */
    public function uploadPostLogo(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048'],
        ], [
            'file.required' => 'فایل لوگو را انتخاب کنید.',
            'file.max' => 'حجم لوگو بیش از ۲ مگابایت است.',
        ]);

        $stored = $this->images->store($request->file('file'), 'settings');

        $old = trim((string) $this->settings->get('post.logo_path'));
        $this->settings->set('post.logo_path', $stored->path);

        if ($old !== '') {
            $this->images->forget($old);
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }

    /**
     * عکس برای متن صفحه‌های اطلاعاتی (درباره ما، …). فقط ذخیره می‌شود و مسیرش
     * برمی‌گردد؛ پنل آن را به شکل `![توضیح](مسیر)` در متن صفحه می‌گذارد.
     */
    public function uploadPageImage(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:4096'],
        ], [
            'file.required' => 'فایل عکس را انتخاب کنید.',
            'file.max' => 'حجم عکس بیش از ۴ مگابایت است.',
        ]);

        $stored = $this->images->store($request->file('file'), 'pages');

        return ApiResponse::created(['path' => $stored->path]);
    }

    /**
     * مهر فروشنده روی فاکتور؛ مثل لوگوی پست فقط با آپلود عوض می‌شود.
     */
    public function uploadInvoiceStamp(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:2048'],
        ], [
            'file.required' => 'فایل مهر را انتخاب کنید.',
            'file.max' => 'حجم مهر بیش از ۲ مگابایت است.',
        ]);

        $stored = $this->images->store($request->file('file'), 'settings');

        $old = trim((string) $this->settings->get('invoice.stamp_path'));
        $this->settings->set('invoice.stamp_path', $stored->path);

        if ($old !== '') {
            $this->images->forget($old);
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }

    public function deleteInvoiceStamp(): JsonResponse
    {
        $old = trim((string) $this->settings->get('invoice.stamp_path'));

        $this->settings->set('invoice.stamp_path', '');

        if ($old !== '') {
            $this->images->forget($old);
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }

    public function deletePostLogo(): JsonResponse
    {
        $old = trim((string) $this->settings->get('post.logo_path'));

        $this->settings->set('post.logo_path', '');

        if ($old !== '') {
            $this->images->forget($old);
        }

        return ApiResponse::ok(['settings' => $this->settings->all()]);
    }
}

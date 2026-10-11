<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\CustomerGroup;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * گروه‌های مشتری — SPEC بخش ۲.
 *
 * فهرست اولیه (عمومی، عمده سطح ۱ و ۲) فقط **داده نمونه** است
 * (`CustomerGroupSeeder`)؛ ادمین از همین صفحه هر تعداد گروه تازه که
 * بخواهد می‌سازد — قیمت پله‌ای و سقف خرید هر دو روی **هر** گروهی که
 * اینجا تعریف شود کار می‌کنند، نه فقط گروه‌های نمونه.
 *
 * گروه پیش‌فرض («عمومی») حذف نمی‌شود — مهمان و مشتری تازه به آن نیاز
 * دارند — ولی می‌شود پیش‌فرض بودن را به گروه دیگری داد.
 */
class CustomerGroupController extends Controller
{
    public function index(): JsonResponse
    {
        $groups = CustomerGroup::query()
            ->withCount('customers')
            ->orderBy('sort')
            ->orderBy('id')
            ->get();

        return ApiResponse::ok($groups->map(fn (CustomerGroup $group): array => $this->payload($group))->all());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validated($request, null);

        // پیش‌فرض قبلی باید **پیش از** ساخت گروه تازه خاموش شود، وگرنه
        // ایندکس یکتای شرطی `customer_groups_single_default` می‌شکند.
        $group = DB::transaction(function () use ($validated): CustomerGroup {
            $this->applyDefault(null, $validated);

            return CustomerGroup::query()->create($validated);
        });

        return ApiResponse::created(['group' => $this->payload($group->fresh())]);
    }

    public function update(Request $request, CustomerGroup $group): JsonResponse
    {
        $validated = $this->validated($request, $group);

        DB::transaction(function () use ($group, $validated): void {
            // قفل ردیف، تا دو ویرایش هم‌زمان پیش‌فرض را دوتا نکنند.
            $group = CustomerGroup::query()->lockForUpdate()->findOrFail($group->id);

            // تنها گروه پیش‌فرض را نمی‌شود خاموش کرد: مهمان و مشتری تازه
            // بدون آن گروهی ندارند. پیش‌فرض با پیش‌فرض‌کردنِ گروه دیگر
            // عوض می‌شود.
            if ($group->is_default && ($validated['is_default'] ?? true) === false) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'گروه پیش‌فرض را نمی‌شود خاموش کرد؛ گروه دیگری را پیش‌فرض کنید.',
                    ['is_default' => ['گروه پیش‌فرض را نمی‌شود خاموش کرد؛ گروه دیگری را پیش‌فرض کنید.']],
                );
            }

            $this->applyDefault($group, $validated);

            $group->update($validated);
        });

        return ApiResponse::ok(['group' => $this->payload($group->fresh())]);
    }

    public function destroy(CustomerGroup $group): JsonResponse
    {
        if ($group->is_default) {
            throw ApiException::conflict(
                'گروه پیش‌فرض حذف نمی‌شود؛ اول گروه دیگری را پیش‌فرض کنید.',
                ErrorCode::CONFLICT,
            );
        }

        if ($group->customers()->exists()) {
            throw ApiException::conflict(
                'این گروه مشتری دارد و حذف نمی‌شود؛ مشتری‌ها را به گروه دیگری ببرید.',
                ErrorCode::CONFLICT,
            );
        }

        $group->delete();

        return ApiResponse::noContent();
    }

    /**
     * «پیش‌فرض» یک ایندکس یکتای شرطی در دیتابیس دارد؛ برای تعویضش،
     * اول پیش‌فرض قبلی خاموش می‌شود. باید داخل تراکنش و پیش از
     * ساخت/ویرایش گروه صدا زده شود.
     *
     * @param  array<string, mixed>  $validated
     */
    private function applyDefault(?CustomerGroup $group, array $validated): void
    {
        if (($validated['is_default'] ?? false) !== true) {
            return;
        }

        $query = CustomerGroup::query()->where('is_default', true);

        if ($group !== null) {
            $query->whereKeyNot($group->id);
        }

        $query->update(['is_default' => false]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CustomerGroup $group): array
    {
        return [
            'id' => $group->id,
            'name' => $group->name,
            'is_default' => $group->is_default,
            'allow_cheque' => $group->allow_cheque,
            'ship_before_cheque_clears' => $group->ship_before_cheque_clears,
            'payment_deadline_hours' => $group->payment_deadline_hours,
            'default_credit_rate_bp' => $group->default_credit_rate_bp,
            'default_credit_expiry_days' => $group->default_credit_expiry_days,
            'sort' => $group->sort,
            'customers_count' => (int) ($group->customers_count ?? $group->customers()->count()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?CustomerGroup $existing): array
    {
        // ارقام فارسی و رشته عددی هم پذیرفته می‌شوند؛ نتیجه باید عدد صحیح باشد.
        $hours = $request->input('payment_deadline_hours');
        if (is_string($hours)) {
            $request->merge(['payment_deadline_hours' => Digits::toLatin(trim($hours))]);
        }

        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('customer_groups', 'name')->ignore($existing?->id),
            ],
            'is_default' => ['nullable', 'boolean'],
            'allow_cheque' => ['nullable', 'boolean'],
            'ship_before_cheque_clears' => ['nullable', 'boolean'],
            'payment_deadline_hours' => ['nullable', 'integer', 'min:1', 'max:8760'],
            'default_credit_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // خالی یعنی «بدون انقضا» — عمداً جزو فیلترشدن‌های null پایین نیست.
            'default_credit_expiry_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999999'],
        ], [
            'name.required' => 'نام گروه را وارد کنید.',
            'name.unique' => 'گروهی با این نام از قبل هست.',
        ]);

        // «۱» و «true» رشته‌ای هم از اعتبارسنجی boolean رد می‌شوند؛ مقایسه
        // سخت در `applyDefault` به bool واقعی نیاز دارد.
        foreach (['is_default', 'allow_cheque', 'ship_before_cheque_clears'] as $flag) {
            if (isset($data[$flag])) {
                $data[$flag] = filter_var($data[$flag], FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (isset($data['payment_deadline_hours'])) {
            $data['payment_deadline_hours'] = (int) $data['payment_deadline_hours'];
        }

        if (array_key_exists('default_credit_rate_percent', $data)) {
            $data['default_credit_rate_bp'] = (int) round(((float) $data['default_credit_rate_percent']) * 100);
            unset($data['default_credit_rate_percent']);
        }

        // «بدون انقضا» یعنی null صریح؛ باید از فیلتر پایین جان سالم به در ببرد.
        $hasExpiryDays = $request->has('default_credit_expiry_days');
        $expiryDays = $data['default_credit_expiry_days'] ?? null;
        unset($data['default_credit_expiry_days']);

        $filtered = array_filter($data, fn (mixed $value): bool => $value !== null);

        if ($hasExpiryDays) {
            $filtered['default_credit_expiry_days'] = $expiryDays;
        }

        return $filtered;
    }
}

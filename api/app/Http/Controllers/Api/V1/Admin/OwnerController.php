<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\SessionRevoker;
use App\Domain\Inventory\OwnerType;
use App\Domain\Ledger\LinkPartnerAccount;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * شرکا (مالک‌های کالا).
 *
 * فرم **دو فیلد اجباری** دارد: نام و نوع. درصد بسته به نوع یکی است —
 * کارمزد برای شریک عادی، سهم برای شریک اصلی — و آن یکی دیگر پرسیده
 * نمی‌شود، چون برای آن نوع معنا ندارد.
 *
 * **درصد سهم شرکای اصلی باید جمعاً ۱۰۰٪ باشد**، ولی ذخیره را متوقف
 * نمی‌کنیم: برای اضافه کردن شریک اصلی دوم باید یک لحظه جمع از ۱۰۰ رد
 * شود، و قاعده‌ای که کار درست را ناممکن کند، کاربر را وادار می‌کند
 * دورش بزند. در عوض جمع در `meta` برمی‌گردد و پنل هشدار می‌دهد. جایی
 * که این قاعده **باید** سخت باشد، لحظه ثبت سود است (فاز ۲).
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۷۲
 */
class OwnerController extends Controller
{
    public function index(): JsonResponse
    {
        $owners = Owner::query()->with('user')->orderBy('sort')->orderBy('id')->get();

        $coreTotal = (int) $owners
            ->where('type', OwnerType::Core)
            ->where('is_active', true)
            ->sum('core_share_bp');

        return ApiResponse::ok(
            $owners->map(fn (Owner $owner): array => $this->payload($owner))->all(),
            [
                'core_share_total_bp' => $coreTotal,
                // پنل با همین پرچم هشدار نشان می‌دهد.
                'core_share_balanced' => $coreTotal === 10_000,
            ],
        );
    }

    public function store(Request $request, LinkPartnerAccount $link): JsonResponse
    {
        $owner = DB::transaction(function () use ($request, $link): Owner {
            $owner = Owner::query()->create($this->validated($request, null));

            if ($request->has('account_mobile')) {
                $link($owner, $request->input('account_mobile'));
            }

            $this->setPassword($request, $owner);

            return $owner;
        });

        return ApiResponse::created(['owner' => $this->payload($owner)]);
    }

    public function update(Request $request, Owner $owner, LinkPartnerAccount $link): JsonResponse
    {
        DB::transaction(function () use ($request, $owner, $link): void {
            $owner->update($this->validated($request, $owner));

            // نیامدن فیلد یعنی دست نزن؛ رشتهٔ خالی یعنی حساب را جدا کن.
            if ($request->has('account_mobile')) {
                $link($owner, $request->input('account_mobile'));
            }

            $this->setPassword($request, $owner);
        });

        return ApiResponse::ok(['owner' => $this->payload($owner)]);
    }

    /**
     * رمز ورود شریک (اختیاری؛ کنار کد پیامکی). خالی یعنی رمز فعلی دست نخورد.
     * بی‌حساب، رمز معنی ندارد — اول باید موبایل ورود ثبت شود.
     */
    private function setPassword(Request $request, Owner $owner): void
    {
        $password = (string) $request->input('account_password', '');

        if ($password === '') {
            return;
        }

        $user = $owner->refresh()->user;

        if ($user === null) {
            $message = 'برای تعیین رمز، اول موبایل ورود را وارد کنید.';

            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, ['account_password' => [$message]]);
        }

        $user->update(['password' => $password]);
        SessionRevoker::revoke($user);

        // خود رمز هرگز لاگ نمی‌شود.
        activity('user')
            ->causedBy($request->user())
            ->performedOn($user)
            ->event('password_changed')
            ->log('password_changed');
    }

    /**
     * شریک حذف نمی‌شود، غیرفعال می‌شود.
     *
     * دسته‌های موجودی و سود و کارمزدِ گذشته به او ارجاع دارند. شریکی که
     * هیچ‌وقت موجودی نداشته، واقعاً حذف می‌شود — ردیفی که هیچ تاریخی
     * ندارد، نگه داشتنش فقط فهرست را شلوغ می‌کند.
     */
    public function destroy(Owner $owner): JsonResponse
    {
        if ($owner->stockLots()->exists()) {
            if (! $owner->is_active) {
                throw ApiException::conflict(
                    'این شریک موجودی دارد و حذف نمی‌شود؛ از قبل غیرفعال است.',
                    ErrorCode::CONFLICT,
                );
            }

            $owner->update(['is_active' => false]);

            return ApiResponse::ok(['owner' => $this->payload($owner)]);
        }

        $owner->delete();

        return ApiResponse::noContent();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Owner $owner): array
    {
        return [
            'id' => $owner->id,
            'name' => $owner->name,
            'type' => $owner->type->value,
            'type_label' => $owner->type->label(),
            'commission_rate_bp' => $owner->commission_rate_bp,
            'core_share_bp' => $owner->core_share_bp,
            'is_active' => $owner->is_active,
            'sort' => $owner->sort,
            // حساب ورود به پنل شریک؛ null یعنی ندارد.
            'account_mobile' => $owner->user?->mobile,
            'account_has_password' => $owner->user?->canLoginWithPassword() ?? false,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Owner $existing): array
    {
        $data = $request->validate([
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('owners', 'name')->ignore($existing?->id),
            ],
            'type' => ['required', Rule::enum(OwnerType::class)],

            // درصدها از پنل به **درصد** می‌آیند و اینجا به صدم درصد
            // تبدیل می‌شوند؛ ۱۲.۵٪ یعنی ۱۲۵۰.
            'commission_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'core_share_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],

            'is_active' => ['nullable', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'account_mobile' => ['nullable', 'string', 'max:20'],
            'account_password' => ['nullable', 'string', 'min:8', 'max:200'],
        ], [
            'account_password.min' => 'رمز باید حداقل ۸ کاراکتر باشد.',
            'name.required' => 'نام شریک را وارد کنید.',
            'name.unique' => 'شریکی با این نام از قبل هست.',
            'type.required' => 'نوع شریک را انتخاب کنید.',
        ]);

        $type = OwnerType::from($data['type']);

        return array_filter([
            'name' => $data['name'],
            'type' => $type->value,
            // درصدی که برای این نوع معنا ندارد صفر می‌شود، نه اینکه
            // مقدار قبلی‌اش بماند: شریکی که از اصلی به عادی تبدیل شود
            // نباید سهم قدیمش را در گزارش‌ها نگه دارد.
            'commission_rate_bp' => $type === OwnerType::Regular
                ? $this->toBasisPoints($data['commission_rate_percent'] ?? null)
                : 0,
            'core_share_bp' => $type === OwnerType::Core
                ? $this->toBasisPoints($data['core_share_percent'] ?? null)
                : 0,
            'is_active' => $data['is_active'] ?? true,
            'sort' => $data['sort'] ?? 0,
        ], fn (mixed $value): bool => $value !== null);
    }

    /** درصد ← صدم درصد. ارقام فارسی هم پذیرفته می‌شوند. */
    private function toBasisPoints(mixed $percent): int
    {
        if ($percent === null || $percent === '') {
            return 0;
        }

        return (int) round(((float) Digits::toLatin((string) $percent)) * 100);
    }
}

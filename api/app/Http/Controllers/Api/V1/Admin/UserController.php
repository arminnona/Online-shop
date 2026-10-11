<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\GrantGuard;
use App\Domain\Identity\Mobile;
use App\Domain\Identity\Roles;
use App\Domain\Identity\SessionRevoker;
use App\Domain\Identity\UserType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use App\Support\Like;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * کاربران کارمند — SPEC بخش ۱۷.
 *
 * فقط کاربران نوع «کارمند» اینجا مدیریت می‌شوند؛ مشتری و شریک حساب
 * کاربری‌شان با ثبت‌نام فروشگاه یا ساخت شریک خودش ساخته می‌شود، نه
 * از این صفحه.
 *
 * مرزهای امنیتی (چون `users.manage` خودش یک دسترسی قابل‌واگذاری است):
 *   • فقط مدیر کل می‌تواند نقش مدیر کل بدهد، یا کاربر مدیر کل را ویرایش،
 *     غیرفعال، حذف یا رمزش را عوض کند.
 *   • هیچ‌کس نقش‌های خودش را عوض یا خودش را غیرفعال نمی‌کند.
 *   • کارمند نقش شریک یا مشتری نمی‌گیرد.
 */
class UserController extends Controller
{
    /** نقش‌هایی که به کارمند داده نمی‌شوند: نوع حسابشان کارمند نیست. */
    private const NON_STAFF_ROLES = [Roles::PARTNER, Roles::CUSTOMER];

    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with('roles')->where('type', UserType::Staff);

        if ($request->filled('q')) {
            $like = Like::contains($request->string('q')->toString());
            $query->where(fn ($inner) => $inner
                ->where('name', 'ilike', $like)
                ->orWhere('mobile', 'ilike', $like)
                ->orWhere('username', 'ilike', $like));
        }

        $users = $query->orderBy('name')->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $users->setCollection($users->getCollection()->map(fn (User $user): array => $this->payload($user))),
        );
    }

    public function store(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $validated = $this->validated($request, null);

        $roles = $validated['roles'] ?? [];
        $this->guardRoleAssignment($actor, $roles);

        $user = DB::transaction(function () use ($validated, $roles): User {
            $user = User::query()->create([
                'name' => $validated['name'],
                'mobile' => $validated['mobile'],
                'username' => $validated['username'] ?? null,
                'password' => $validated['password'],
                'type' => UserType::Staff,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $user->syncRoles($roles);

            return $user;
        });

        $this->logEvent($actor, $user, 'created', ['roles' => $roles]);

        return ApiResponse::created(['user' => $this->payload($user->fresh('roles'))]);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $this->assertStaff($user);

        $actor = $this->actor($request);
        $this->guardSuperAdminTarget($actor, $user);

        $validated = $this->validated($request, $user);
        $isSelf = $user->id === $actor->id;

        // تغییر رمز، موبایل یا فعال‌بودن حسابی که دسترسی‌اش از دسترسی
        // خودت بیشتر است، راه ارتقاست (تصاحب حساب).
        $sensitive = ($validated['password'] ?? null) !== null
            || (array_key_exists('mobile', $validated) && $validated['mobile'] !== $user->mobile)
            || (array_key_exists('is_active', $validated) && $validated['is_active'] !== null
                && (bool) $validated['is_active'] !== $user->is_active)
            || array_key_exists('roles', $validated);

        if ($sensitive && ! $isSelf) {
            GrantGuard::assertCanManageTarget($actor, $user);
        }

        $data = array_filter([
            'name' => $validated['name'] ?? null,
            'mobile' => $validated['mobile'] ?? null,
        ], fn (mixed $value): bool => $value !== null);

        // خالی‌کردن نام کاربری معتبر است (null صریح)، پس با
        // array_key_exists می‌آید، نه با فیلتر null.
        if (array_key_exists('username', $validated)) {
            $data['username'] = $validated['username'];
        }

        $passwordChanged = ($validated['password'] ?? null) !== null;

        if ($passwordChanged) {
            $data['password'] = $validated['password'];
        }

        $deactivating = false;
        $reactivating = false;

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $isActive = (bool) $validated['is_active'];

            if (! $isActive && $isSelf) {
                throw ApiException::conflict('نمی‌توانید حساب خودتان را غیرفعال کنید.', ErrorCode::CONFLICT);
            }

            $deactivating = ! $isActive && $user->is_active;
            $reactivating = $isActive && ! $user->is_active;
            $data['is_active'] = $isActive;
        }

        $rolesChanged = false;
        $oldRoles = $user->roles->pluck('name')->sort()->values()->all();
        /** @var list<string> $newRoles */
        $newRoles = [];

        if (array_key_exists('roles', $validated)) {
            $newRoles = $validated['roles'] ?? [];
            $rolesChanged = collect($newRoles)->sort()->values()->all() !== $oldRoles;

            if ($rolesChanged) {
                if ($isSelf) {
                    throw ApiException::forbidden('نمی‌توانید نقش‌های خودتان را تغییر دهید.');
                }

                $this->guardRoleAssignment($actor, $newRoles);
            }
        }

        DB::transaction(function () use ($user, $data, $rolesChanged, $newRoles): void {
            $user->update($data);

            if ($rolesChanged) {
                $user->syncRoles($newRoles);
            }
        });

        if ($deactivating) {
            SessionRevoker::revoke($user);
            $this->logEvent($actor, $user, 'deactivated');
        }

        if ($reactivating) {
            $this->logEvent($actor, $user, 'reactivated');
        }

        if ($passwordChanged) {
            // نشست‌های قبلی با رمز قدیمی بی‌اعتبار می‌شوند؛ رمز لاگ نمی‌شود.
            if (! $isSelf) {
                SessionRevoker::revoke($user);
            }

            $this->logEvent($actor, $user, 'password_changed');
        }

        if ($rolesChanged) {
            $this->logEvent($actor, $user, 'roles_changed', ['old' => $oldRoles, 'new' => $newRoles]);
        }

        return ApiResponse::ok(['user' => $this->payload($user->fresh('roles'))]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->assertStaff($user);

        $actor = $this->actor($request);

        if ($user->id === $actor->id) {
            throw ApiException::conflict('نمی‌توانید حساب خودتان را غیرفعال کنید.', ErrorCode::CONFLICT);
        }

        $this->guardSuperAdminTarget($actor, $user);
        GrantGuard::assertCanManageTarget($actor, $user);

        $user->update(['is_active' => false]);

        SessionRevoker::revoke($user);
        $this->logEvent($actor, $user, 'deactivated');

        return ApiResponse::ok(['user' => $this->payload($user->fresh('roles'))]);
    }

    /** برای چک‌باکس‌های فرم کاربر. */
    public function roleOptions(Request $request): JsonResponse
    {
        $query = Role::query()->whereNotIn('name', self::NON_STAFF_ROLES)->orderBy('name');

        // نقش مدیر کل را فقط خودِ مدیر کل می‌تواند بدهد، پس به دیگران
        // نشان داده نمی‌شود.
        if (! $this->actor($request)->hasRole(Roles::SUPER_ADMIN)) {
            $query->where('name', '!=', Roles::SUPER_ADMIN);
        }

        return ApiResponse::ok($query->get(['id', 'name'])->all());
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }

    private function assertStaff(User $user): void
    {
        if ($user->type !== UserType::Staff) {
            throw ApiException::conflict('این کاربر کارمند نیست.', ErrorCode::CONFLICT);
        }
    }

    /**
     * کاربر مدیر کل را فقط مدیر کل ویرایش می‌کند، وگرنه هر کسی با
     * `users.manage` می‌توانست رمزش را عوض کند و مدیر کل شود.
     */
    private function guardSuperAdminTarget(User $actor, User $target): void
    {
        if ($target->hasRole(Roles::SUPER_ADMIN) && ! $actor->hasRole(Roles::SUPER_ADMIN)) {
            throw ApiException::forbidden('فقط مدیر کل می‌تواند حساب مدیر کل را تغییر دهد.');
        }
    }

    /**
     * @param  list<string>  $roles
     */
    private function guardRoleAssignment(User $actor, array $roles): void
    {
        if (in_array(Roles::SUPER_ADMIN, $roles, true) && ! $actor->hasRole(Roles::SUPER_ADMIN)) {
            throw ApiException::forbidden('فقط مدیر کل می‌تواند نقش مدیر کل بدهد.');
        }

        if (array_intersect($roles, self::NON_STAFF_ROLES) !== []) {
            throw ValidationException::withMessages([
                'roles' => ['نقش شریک یا مشتری به کارمند داده نمی‌شود.'],
            ]);
        }

        // اجتماع دسترسی‌های نقش‌های هدف باید زیرمجموعه دسترسی‌های خودِ
        // اعطاکننده باشد.
        GrantGuard::assertGrantable($actor, GrantGuard::permissionsOfRoles($roles));
    }

    /**
     * رویداد حساس در لاگ تغییرات. مقدار رمز هیچ‌وقت ثبت نمی‌شود.
     *
     * @param  array<string, mixed>  $properties
     */
    private function logEvent(User $actor, User $subject, string $event, array $properties = []): void
    {
        activity('user')
            ->causedBy($actor)
            ->performedOn($subject)
            ->event($event)
            ->withProperties($properties)
            ->log($event);
    }

    /** @return array<string, mixed> */
    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'username' => $user->username,
            'is_active' => $user->is_active,
            'roles' => $user->roles->pluck('name')->all(),
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?User $existing): array
    {
        // شماره پیش از بررسی یکتایی یکسان می‌شود، وگرنه «۰۹۱۲…» و
        // «+98912…» دو حساب برای یک شماره می‌ساختند.
        if ($request->has('mobile') && is_string($request->input('mobile'))) {
            $normalized = Mobile::normalize($request->input('mobile'));

            if ($normalized === null) {
                throw ValidationException::withMessages(['mobile' => ['شماره موبایل درست نیست.']]);
            }

            $request->merge(['mobile' => $normalized]);
        }

        return $request->validate([
            'name' => [$existing === null ? 'required' : 'sometimes', 'string', 'max:120'],
            'mobile' => [
                $existing === null ? 'required' : 'sometimes', 'string', 'max:20',
                Rule::unique('users', 'mobile')->ignore($existing?->id),
            ],
            'username' => [
                'nullable', 'string', 'max:60',
                Rule::unique('users', 'username')->ignore($existing?->id),
            ],
            // حساب کارمند به داده مالی دسترسی دارد؛ رمز کوتاه نمی‌شود.
            'password' => [$existing === null ? 'required' : 'nullable', 'string', 'min:12', 'max:200'],
            'is_active' => ['nullable', 'boolean'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
        ], [
            'name.required' => 'نام را وارد کنید.',
            'mobile.required' => 'شماره موبایل را وارد کنید.',
            'mobile.unique' => 'این شماره قبلاً ثبت شده است.',
            'username.unique' => 'این نام کاربری قبلاً گرفته شده است.',
            'password.required' => 'رمز عبور را وارد کنید.',
            'password.min' => 'رمز عبور باید حداقل ۱۲ کاراکتر باشد.',
        ]);
    }
}

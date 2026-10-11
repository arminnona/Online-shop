<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\GrantGuard;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\Roles;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * نقش‌ها و دسترسی‌های جزئی — SPEC بخش ۱۷.
 *
 * «مدیر کل» استثناست: فهرست دسترسی ندارد و با `Gate::before` همه چیز
 * را می‌گیرد (`RolesAndPermissionsSeeder`)؛ اینجا هم همان‌طور با
 * `all_permissions: true` نشان داده می‌شود و ویرایش دسترسی‌هایش بی‌اثر
 * است.
 */
class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Role::query()->with('permissions')->orderBy('name')->get();

        return ApiResponse::ok(
            $roles->map(fn (Role $role): array => $this->payload($role))->all(),
            ['all_permissions' => $this->groupedPermissions()],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('roles', 'name')],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ], [
            'name.required' => 'نام نقش را وارد کنید.',
            'name.alpha_dash' => 'نام نقش فقط حروف انگلیسی، عدد، خط تیره و زیرخط باشد.',
            'name.unique' => 'نقشی با این نام از قبل هست.',
        ]);

        $this->guardGrantable($this->actor($request), $validated['permissions'] ?? []);

        // guard خود دسترسی‌های ثبت‌شده، نه guard درخواست: زیر auth:sanctum
        // پیش‌فرضِ زمان اجرا 'sanctum' می‌شود، ولی RolesAndPermissionsSeeder
        // (خط فرمان) همه‌چیز را با guard پیش‌فرض آن زمان ساخته است.
        $guard = Permission::query()->value('guard_name') ?? config('auth.defaults.guard');
        $role = Role::findOrCreate($validated['name'], $guard);
        $role->syncPermissions($validated['permissions'] ?? []);

        $this->logEvent($request, $role, 'created', ['permissions' => $validated['permissions'] ?? []]);

        return ApiResponse::created(['role' => $this->payload($role->fresh('permissions'))]);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        if ($role->name === Roles::SUPER_ADMIN) {
            throw ApiException::conflict('دسترسی‌های مدیر کل ویرایش نمی‌شود؛ او همیشه همه را دارد.', ErrorCode::CONFLICT);
        }

        $actor = $this->actor($request);

        // نقشی که خودت داری را نمی‌شود ویرایش کرد: وگرنه کاربر با
        // `roles.manage` به نقش خودش هر دسترسی دلخواه می‌افزود.
        if ($actor->hasRole($role->name)) {
            throw ApiException::forbidden('نقشی را که خودتان دارید نمی‌توانید ویرایش کنید.');
        }

        $validated = $request->validate([
            'permissions' => ['required', 'array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);

        $old = $role->permissions->pluck('name')->sort()->values()->all();
        $new = collect($validated['permissions'])->unique()->sort()->values()->all();

        // هر دسترسی که اضافه یا کم می‌شود باید خودِ کاربر داشته باشد.
        $this->guardGrantable($actor, array_merge(array_diff($new, $old), array_diff($old, $new)));

        $role->syncPermissions($validated['permissions']);

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->logEvent($request, $role, 'permissions_changed', ['old' => $old, 'new' => $new]);

        return ApiResponse::ok(['role' => $this->payload($role->fresh('permissions'))]);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        if (array_key_exists($role->name, Roles::labels())) {
            throw ApiException::conflict('نقش‌های پیش‌فرض حذف نمی‌شوند.', ErrorCode::CONFLICT);
        }

        if ($role->users()->exists()) {
            throw ApiException::conflict('این نقش به کاربری داده شده و حذف نمی‌شود.', ErrorCode::CONFLICT);
        }

        $this->logEvent($request, $role, 'deleted', ['permissions' => $role->permissions->pluck('name')->all()]);

        $role->delete();

        return ApiResponse::noContent();
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function guardGrantable(User $actor, array $permissions): void
    {
        GrantGuard::assertGrantable($actor, $permissions);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function logEvent(Request $request, Role $role, string $event, array $properties): void
    {
        activity('role')
            ->causedBy($this->actor($request))
            ->performedOn($role)
            ->event($event)
            ->withProperties(['role' => $role->name, ...$properties])
            ->log($event);
    }

    /** @return array<string, mixed> */
    private function payload(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => Roles::label($role->name),
            'is_super_admin' => $role->name === Roles::SUPER_ADMIN,
            'permissions' => $role->name === Roles::SUPER_ADMIN
                ? array_keys(Permissions::all())
                : $role->permissions->pluck('name')->all(),
            'users_count' => $role->users()->count(),
        ];
    }

    /** @return array<string, array<string, string>> دسته‌بندی‌شده با پیشوند دسترسی، برای ماتریس پنل */
    private function groupedPermissions(): array
    {
        $grouped = [];

        foreach (Permissions::all() as $name => $label) {
            $prefix = explode('.', $name)[0];
            $grouped[$prefix][$name] = $label;
        }

        return $grouped;
    }
}

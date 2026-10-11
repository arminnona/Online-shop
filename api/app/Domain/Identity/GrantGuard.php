<?php

declare(strict_types=1);

namespace App\Domain\Identity;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Support\ErrorCode;
use Spatie\Permission\Models\Role;

/**
 * «فقط چیزی را می‌شود داد که خودت داری.»
 *
 * هم برای ساخت و ویرایش نقش و هم برای کاربران: اگر `users.manage`
 * بدون این قاعده کافی بود، کاربری با آن می‌توانست رمز یا نقش حساب
 * قدرتمندتر از خودش را عوض کند و ارتقا بگیرد. مدیر کل مستثناست.
 */
final class GrantGuard
{
    /**
     * @param  array<int, string>  $permissions
     *
     * @throws ApiException
     */
    public static function assertGrantable(User $actor, array $permissions): void
    {
        if ($permissions === [] || $actor->hasRole(Roles::SUPER_ADMIN)) {
            return;
        }

        $held = $actor->getAllPermissions()->pluck('name')->all();
        $missing = array_values(array_diff($permissions, $held));

        if ($missing !== []) {
            throw ApiException::forbidden(
                'نمی‌توانید دسترسی‌ای را بدهید که خودتان ندارید.',
                ErrorCode::FORBIDDEN,
                ['permissions' => $missing],
            );
        }
    }

    /**
     * اجتماع دسترسی‌های چند نقش.
     *
     * @param  array<int, string>  $roleNames
     * @return list<string>
     */
    public static function permissionsOfRoles(array $roleNames): array
    {
        if ($roleNames === []) {
            return [];
        }

        return Role::query()->whereIn('name', $roleNames)->with('permissions')->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('name'))
            ->unique()->values()->all();
    }

    /**
     * دسترسی‌های فعلی یک کاربر (از نقش‌هایش و مستقیم).
     *
     * @return list<string>
     */
    public static function permissionsOfUser(User $user): array
    {
        return $user->getAllPermissions()->pluck('name')->unique()->values()->all();
    }

    /**
     * اگر کاربر هدف مدیر کل باشد، فقط مدیر کل به او دست می‌زند (جای دیگری
     * بررسی می‌شود)، پس اینجا فهرست خالی است.
     */
    public static function assertCanManageTarget(User $actor, User $target): void
    {
        self::assertGrantable($actor, self::permissionsOfUser($target));
    }
}

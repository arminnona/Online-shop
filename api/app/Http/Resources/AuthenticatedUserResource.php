<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Identity\Permissions;
use App\Domain\Identity\Roles;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * کاربر وارد‌شده، همان‌طور که فرانت لازم دارد.
 *
 * دسترسی‌ها فرستاده می‌شوند تا فرانت دکمه‌های بی‌فایده را نشان ندهد —
 * ولی این فقط راحتی است: بررسی واقعی هر بار سمت API انجام می‌شود.
 *
 * @see docs/ARCHITECTURE.md بخش ۷
 *
 * @mixin User
 */
class AuthenticatedUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        return [
            'id' => $user->id,
            'name' => $user->name,
            'mobile' => $user->mobile,
            'username' => $user->username,
            'type' => $user->type->value,
            'type_label' => $user->type->label(),
            'has_password' => $user->canLoginWithPassword(),
            'roles' => $user->getRoleNames()->all(),
            'permissions' => $this->permissionsFor($user),
            'customer' => $this->whenLoaded('customer', fn (): ?array => $user->customer === null ? null : [
                'group_id' => $user->customer->group_id,
                'group_name' => $user->customer->group->name,
                'credit_rate_bp' => $user->customer->credit_rate_bp,
                'invoice_name' => $user->customer->invoice_name,
            ]),
        ];
    }

    /**
     * دسترسی‌های کاربر برای فرانت.
     *
     * «مدیر کل» فهرست دسترسی ندارد و همه را از Gate::before می‌گیرد، پس
     * `getAllPermissions` برایش خالی است. بدون این استثنا، پنل برای
     * مدیر کل همه دکمه‌ها را پنهان می‌کرد.
     *
     * @return list<string>
     */
    private function permissionsFor(User $user): array
    {
        if ($user->hasRole(Roles::SUPER_ADMIN)) {
            return array_keys(Permissions::all());
        }

        return $user->getAllPermissions()->pluck('name')->all();
    }
}

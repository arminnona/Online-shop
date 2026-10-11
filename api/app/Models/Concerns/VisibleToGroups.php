<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * فیلتر «دید گروه» برای محصول و پکیج.
 *
 * بدون قاعده یعنی همه گروه‌ها؛ با قاعده یعنی فقط گروه‌های فهرست‌شده.
 */
trait VisibleToGroups
{
    /** @param  Builder<static>  $query */
    public function scopeVisibleToGroup(Builder $query, ?int $groupId): void
    {
        $query->where(function (Builder $inner) use ($groupId): void {
            $inner->whereDoesntHave('visibilityRules');

            if ($groupId !== null) {
                $inner->orWhereHas(
                    'visibilityRules',
                    fn (Builder $rules) => $rules->where('group_id', $groupId),
                );
            }
        });
    }
}

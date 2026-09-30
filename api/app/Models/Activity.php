<?php

declare(strict_types=1);

namespace App\Models;

use Spatie\Activitylog\Models\Activity as SpatieActivity;

/**
 * ردیف لاگ تغییرات، با IP درخواست.
 *
 * IP اینجا پر می‌شود، نه در هر جای کد که چیزی لاگ می‌کند: اگر یادش
 * برود، ردیف بی‌IP ثبت می‌شد و صفحه لاگ ناقص می‌ماند.
 *
 * @see docs/SPEC.md بخش ۱۷
 *
 * @property string|null $request_ip
 */
class Activity extends SpatieActivity
{
    protected static function booted(): void
    {
        static::creating(function (self $activity): void {
            if ($activity->request_ip !== null) {
                return;
            }

            // کارهای صف و دستورهای کنسول درخواست HTTP ندارند، پس IP هم
            // ندارند و ستون خالی می‌ماند.
            $activity->request_ip = request()->ip();
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

/**
 * فرار از نویسه‌های ویژه LIKE/ILIKE.
 *
 * کاربر «%» یا «_» را عادی تایپ می‌کند (مثل «50%») و نباید جای
 * wildcard بنشیند: یا همه ردیف‌ها برمی‌گشت، یا فهرست بی‌دلیل کند می‌شد.
 * بک‌اسلش در PostgreSQL نویسه فرار پیش‌فرض LIKE است.
 */
final class Like
{
    public static function escape(string $term): string
    {
        return addcslashes($term, '%_\\');
    }

    /** الگوی «شامل» آماده برای ilike. */
    public static function contains(string $term): string
    {
        return '%'.self::escape($term).'%';
    }
}

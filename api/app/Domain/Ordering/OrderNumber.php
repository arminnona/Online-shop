<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use Morilog\Jalali\Jalalian;
use RuntimeException;

/**
 * شماره سفارشی که مشتری می‌بیند.
 *
 * شکلش `۱۴۰۵۰۷۰۹-A3K7Q` است: تاریخ شمسی روز، و پنج نویسه تصادفی.
 *
 * چرا نه شناسه ردیف و نه شماره ترتیبی:
 *
 *   • **شناسه ردیف** تعداد کل سفارش‌های سامانه را لو می‌دهد. مشتری با
 *     دو خرید می‌فهمد در این فاصله چند سفارش گرفته‌ایم.
 *   • **شماره ترتیبی روزانه** همان را برای یک روز لو می‌دهد و بدتر، در
 *     ثبت همزمان دو سفارش به قفل یا دنباله نیاز دارد.
 *
 * تاریخ می‌ماند چون پشتیبانی تلفنی با همان کار می‌کند: «سفارش نهم مهر».
 *
 * نویسه‌های گیج‌کننده (I، O، ۰، ۱) کنار گذاشته شده‌اند: این شماره روی
 * تلفن خوانده می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۲ — docs/DECISIONS.md تصمیم ۸۱
 */
final class OrderNumber
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    private const LENGTH = 5;

    /** تلاش‌های تکراری؛ با ۳۲^۵ حالت، رسیدن به اینجا یعنی مشکلی جدی‌تر هست. */
    private const MAX_TRIES = 10;

    public function next(): string
    {
        $date = Jalalian::fromCarbon(
            now()->toMutable()->setTimezone((string) config('shop.timezone', 'Asia/Tehran')),
        )->format('Ymd');

        for ($try = 0; $try < self::MAX_TRIES; $try++) {
            $number = $date.'-'.$this->randomPart();

            // یکتایی را دیتابیس هم تضمین می‌کند؛ این بررسی فقط برای
            // پیام روشن است، نه برای درستی.
            if (! Order::query()->where('number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('ساخت شماره یکتای سفارش ممکن نشد.');
    }

    private function randomPart(): string
    {
        $part = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $part .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $part;
    }
}

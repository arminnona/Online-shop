<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Exceptions\ApiException;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * اصلاح موجودی یک دسته — با **دلیل اجباری**.
 *
 * تنها راه درست کردن اشتباه است: رسید ویرایش نمی‌شود و حرکت‌ها حذف
 * نمی‌شوند. چیزی که اصلاح می‌شود عدد موجودی است و ردپای اشتباه و
 * دلیلش سر جایش می‌ماند.
 *
 * موجودی **رزروشده** کم نمی‌شود: کالایی که برای سفارشی کنار گذاشته شده
 * با شمارش انبار ناپدید نمی‌شود، و اگر کم آمده، تصمیمش لغو سفارش است
 * نه اصلاح موجودی.
 *
 * @see docs/SPEC.md بخش ۹ و ۱۱
 */
final class AdjustStock
{
    public function __construct(private readonly RecordMovement $record) {}

    /**
     * @param  int  $delta  علامت‌دار: مثبت یعنی پیدا شد، منفی یعنی کم آمد
     */
    public function __invoke(StockLot $lot, int $delta, string $reason, ?int $userId = null): StockMovement
    {
        return DB::transaction(function () use ($lot, $delta, $reason, $userId): StockMovement {
            $lot = StockLot::query()->whereKey($lot->id)->lockForUpdate()->firstOrFail();

            if ($delta < 0 && $lot->free() < -$delta) {
                throw ApiException::conflict(
                    sprintf(
                        'فقط %s عدد از این دسته رزرو نشده و قابل کسر است.',
                        $lot->free(),
                    ),
                    ErrorCode::INSUFFICIENT_STOCK,
                    ['free' => $lot->free()],
                );
            }

            return ($this->record)(
                lot: $lot,
                type: StockMovementType::Adjust,
                qty: $delta,
                reason: $reason,
                userId: $userId,
            );
        });
    }
}

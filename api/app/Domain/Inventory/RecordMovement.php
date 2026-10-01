<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Exceptions\ApiException;
use App\Models\StockLot;
use App\Models\StockMovement;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * **تنها** راه عوض شدن موجودی.
 *
 * هر تغییر عدد موجودی، همزمان یک حرکت تغییرناپذیر ثبت می‌کند. اگر
 * جایی مستقیم `$lot->qty_on_hand` را عوض کند، جمع حرکت‌ها با موجودی
 * اختلاف پیدا می‌کند و هیچ راهی برای فهمیدن اینکه کدام درست است
 * نمی‌ماند. برای همین هر دو کار اینجا و با هم انجام می‌شوند.
 *
 * فراخوان باید خودش در تراکنش باشد — این کلاس تراکنش باز نمی‌کند چون
 * یک رسید چند ردیفی یا یک سفارش چند قلمی باید همه‌یا‌هیچ باشد، و
 * تراکنش تو‌در‌تو آن تضمین را نمی‌دهد.
 *
 * @see docs/SPEC.md بخش ۹ — docs/ARCHITECTURE.md بخش ۶
 */
final class RecordMovement
{
    /**
     * @param  int  $qty  علامت‌دار: مثبت یعنی افزایش، منفی یعنی کاهش
     */
    public function __invoke(
        StockLot $lot,
        StockMovementType $type,
        int $qty,
        ?string $reason = null,
        ?Model $source = null,
        ?int $userId = null,
    ): StockMovement {
        if ($qty === 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'حرکت موجودی با تعداد صفر معنا ندارد.',
            );
        }

        if ($type->needsReason() && ($reason === null || trim($reason) === '')) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                sprintf('برای «%s» دلیل اجباری است.', $type->label()),
                ['reason' => ['دلیل را وارد کنید.']],
            );
        }

        $this->applyToLot($lot, $type, $qty);

        return StockMovement::query()->create([
            'stock_lot_id' => $lot->id,
            'product_id' => $lot->product_id,
            'owner_id' => $lot->owner_id,
            'warehouse_id' => $lot->warehouse_id,
            'type' => $type,
            'qty' => $qty,
            'unit_cost_rial' => $lot->unit_cost_rial,
            'reason' => $reason,
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'created_by' => $userId,
        ]);
    }

    /**
     * عدد دسته را عوض می‌کند.
     *
     * با `increment`/`decrement` و نه خواندن-و-نوشتن: دو درخواست همزمان
     * روی یک دسته نباید مقدار هم را پاک کنند. `CHECK` دیتابیس هم پشتش
     * است، پس رزرو بیشتر از موجودی در بدترین حالت خطا می‌دهد، نه
     * موجودی غلط.
     */
    private function applyToLot(StockLot $lot, StockMovementType $type, int $qty): void
    {
        $column = $type->movesOnHand() ? 'qty_on_hand' : 'qty_reserved';

        // رزرو با علامت منفی یعنی آزادسازی، پس ستون رزرو همان علامت را
        // می‌گیرد؛ معکوس کردنی لازم نیست.
        $affected = DB::table('stock_lots')
            ->where('id', $lot->id)
            ->where($column, '>=', $qty < 0 ? -$qty : 0)
            ->update([
                $column => DB::raw(sprintf('%s + %d', $column, $qty)),
                'updated_at' => now(),
            ]);

        if ($affected === 0) {
            throw ApiException::conflict(
                'موجودی این دسته برای این حرکت کافی نیست.',
                ErrorCode::INSUFFICIENT_STOCK,
            );
        }

        // مدل در حافظه باید با دیتابیس یکی باشد، وگرنه فراخوانی بعدی
        // روی همین شیء با عدد قدیمی تصمیم می‌گیرد.
        $lot->refresh();
    }
}

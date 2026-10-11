<?php

declare(strict_types=1);

namespace App\Domain\Inventory;

use App\Exceptions\ApiException;
use App\Models\Owner;
use App\Models\OwnershipTransfer;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * انتقال مالکیت مستقیم بین دو شریک — SPEC بخش ۱۱.
 *
 * تعداد مشخصی از **موجودی آزاد** یک مالک، با قیمت توافق‌شده، به دسته
 * تازه‌ای به نام مالک دیگر منتقل می‌شود. دسته مبدأ با قیمت خریدش فرقی
 * نمی‌کند؛ دسته مقصد همیشه با **قیمت انتقال** ساخته می‌شود — همان
 * قاعده‌ای که `ReceiveGoods` دارد: قیمت خرید هر دسته مبنای سود همان
 * دسته است.
 *
 * فقط موجودی **رزرونشده** قابل انتقال است: دسته‌ای که برای سفارشی کنار
 * گذاشته شده، مالکش عوض نمی‌شود — آن دفتر مالکیت سفارش است، نه این.
 *
 * مالک مقصد باید **فعال** باشد: موجودی به نام مالک غیرفعال، همان
 * جایی است که دیگر کسی نگاهش نمی‌کند.
 *
 * **پول این انتقال خارج از دامنه است:** `unit_price_rial` فقط قیمت خرید
 * دسته مقصد (مبنای سود فروش‌های بعدی) و یک سند در `ownership_transfers`
 * است؛ هیچ طلب/بدهی‌ای بین دو شریک در `OwnerBalance` یا `settlements`
 * ثبت نمی‌شود و تسویه‌اش بیرون از سامانه انجام می‌شود.
 */
final class TransferOwnership
{
    public function __construct(private readonly RecordMovement $record) {}

    public function __invoke(
        Product $product,
        StockLot $fromLot,
        Owner $toOwner,
        int $qty,
        int $unitPriceRial,
        string $reason,
        ?int $userId = null,
    ): OwnershipTransfer {
        if ($qty <= 0) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'تعداد انتقال باید بیشتر از صفر باشد.',
            );
        }

        if (! $toOwner->is_active) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مالک مقصد غیرفعال است.',
                ['to_owner_id' => ['مالک مقصد غیرفعال است.']],
            );
        }

        if ($fromLot->owner_id === $toOwner->id) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'مالک مقصد نمی‌تواند همان مالک مبدأ باشد.',
            );
        }

        if (trim($reason) === '') {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'دلیل انتقال را بنویسید.',
                ['reason' => ['دلیل را وارد کنید.']],
            );
        }

        return DB::transaction(function () use ($product, $fromLot, $toOwner, $qty, $unitPriceRial, $reason, $userId): OwnershipTransfer {
            $lot = StockLot::query()->whereKey($fromLot->id)->lockForUpdate()->firstOrFail();

            if ($lot->free() < $qty) {
                throw ApiException::conflict(
                    sprintf('فقط %s عدد از این دسته آزاد و قابل انتقال است.', $lot->free()),
                    ErrorCode::INSUFFICIENT_STOCK,
                    ['free' => $lot->free()],
                );
            }

            ($this->record)(
                lot: $lot,
                type: StockMovementType::Transfer,
                qty: -$qty,
                reason: $reason,
                userId: $userId,
            );

            $destination = StockLot::query()->create([
                'product_id' => $product->id,
                'owner_id' => $toOwner->id,
                'warehouse_id' => $lot->warehouse_id,
                'unit_cost_rial' => $unitPriceRial,
                'qty_on_hand' => 0,
            ]);

            ($this->record)(
                lot: $destination,
                type: StockMovementType::Transfer,
                qty: $qty,
                reason: $reason,
                userId: $userId,
            );

            return OwnershipTransfer::query()->create([
                'product_id' => $product->id,
                'from_owner_id' => $lot->owner_id,
                'to_owner_id' => $toOwner->id,
                'from_stock_lot_id' => $lot->id,
                'to_stock_lot_id' => $destination->id,
                'qty' => $qty,
                'unit_price_rial' => $unitPriceRial,
                'reason' => $reason,
                'created_by' => $userId,
            ]);
        });
    }
}

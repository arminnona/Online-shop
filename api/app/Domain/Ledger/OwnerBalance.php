<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Ordering\OrderStage;
use Illuminate\Support\Facades\DB;

/**
 * مانده طلب هر شریک — درآمدی که تا الان ساخته، منهای چیزی که تسویه
 * شده. ذخیره نمی‌شود، همیشه از جدول‌های فقط-درج جمع زده می‌شود.
 *
 * **«درآمد» (`earned`) یعنی چه:**
 *
 *   • جمع `final_profit_rial` همه ردیف‌های سهمِ مالک
 *     (`order_line_owner_shares`) — سود پس از کارمزد و هزینه اعتبار — به
 *     جز سهم‌های **سفارش‌های لغوشده**: سفارش لغو شده فروشی نبوده و
 *     سودش (که با ثبت سفارش نوشته شده بود) نباید قابل تسویه بماند.
 *     مرجوعی از قبل سهم را کم می‌کند (حساب مجدد ردیف)، پس نیازی به
 *     استثنای جدا ندارد.
 *   • به‌علاوه سودی که انقضای اعتبار مشتری به مالک برگرداند
 *     (`credit_expiry_refunds`).
 *
 * سود از لحظه **پرداخت کامل** سفارش شمرده می‌شود
 * (`orders.profit_recognized_at`، `RecognizeOrderEarnings`)، نه ثبت سفارش
 * و نه لزوماً ارسال یا تسویه؛ این مبلغ «قطعی‌شده» نیست بلکه «تا الان
 * حساب‌شده» است.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
final class OwnerBalance
{
    /**
     * @param  int|null  $ownerId  فقط یک شریک؛ خالی یعنی همه
     * @return array<int, array{earned_rial: int, settled_rial: int, balance_rial: int}> کلید owner_id
     */
    public static function all(?int $ownerId = null): array
    {
        $earned = DB::table('order_line_owner_shares AS s')
            ->join('order_lines AS l', 'l.id', '=', 's.order_line_id')
            ->join('orders AS o', 'o.id', '=', 'l.order_id')
            ->where('o.stage', '<>', OrderStage::Cancelled->value)
            // سود فقط برای سفارش کامل‌پرداخت‌شده شمرده می‌شود.
            ->whereNotNull('o.profit_recognized_at')
            ->when($ownerId !== null, fn ($query) => $query->where('s.owner_id', $ownerId))
            ->select('s.owner_id')
            ->selectRaw('SUM(s.final_profit_rial) AS earned_rial')
            ->groupBy('s.owner_id')
            ->pluck('earned_rial', 'owner_id');

        // سودی که انقضای اعتبار مشتری برگرداند — ACCOUNTING §۶.
        $refunded = DB::table('credit_expiry_refunds')
            ->when($ownerId !== null, fn ($query) => $query->where('owner_id', $ownerId))
            ->select('owner_id')
            ->selectRaw('SUM(amount_rial) AS refunded_rial')
            ->groupBy('owner_id')
            ->pluck('refunded_rial', 'owner_id');

        $settled = DB::table('settlements')
            ->when($ownerId !== null, fn ($query) => $query->where('owner_id', $ownerId))
            ->select('owner_id')
            ->selectRaw('SUM(amount_rial) AS settled_rial')
            ->groupBy('owner_id')
            ->pluck('settled_rial', 'owner_id');

        $ownerIds = collect($earned->keys())->merge($refunded->keys())->merge($settled->keys())->unique();

        $result = [];

        foreach ($ownerIds as $id) {
            $earnedRial = (int) ($earned[$id] ?? 0) + (int) ($refunded[$id] ?? 0);
            $settledRial = (int) ($settled[$id] ?? 0);

            $result[(int) $id] = [
                'earned_rial' => $earnedRial,
                'settled_rial' => $settledRial,
                'balance_rial' => $earnedRial - $settledRial,
            ];
        }

        return $result;
    }

    /** @return array{earned_rial: int, settled_rial: int, balance_rial: int} */
    public static function of(int $ownerId): array
    {
        return self::all($ownerId)[$ownerId] ?? ['earned_rial' => 0, 'settled_rial' => 0, 'balance_rial' => 0];
    }
}

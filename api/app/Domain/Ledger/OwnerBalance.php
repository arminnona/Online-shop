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
 * سود از لحظه‌ای شمرده می‌شود که پول سفارش **واقعاً رسیده**: پرداخت کامل و
 * هیچ چک پاس‌نشده‌ای (`orders.profit_recognized_at`، `RecognizeOrderEarnings`).
 * برگشت چک همان را پس می‌گیرد و تسویه هم از مانده بیشتر نمی‌شود
 * (`RecordSettlement`)، پس پولی که نرسیده هرگز به شریک داده نمی‌شود.
 *
 * **«در انتظار نقد شدن چک» (`pending_rial`)** سود سفارش‌هایی است که پولشان
 * کامل ثبت شده ولی هنوز چک پاس‌نشده دارند. جزء مانده نیست و قابل تسویه
 * نیست؛ فقط دیده می‌شود تا شریک بداند چه چیزی در راه است. چک که پاس شد،
 * خودکار به مانده می‌رود.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
final class OwnerBalance
{
    /**
     * @param  int|null  $ownerId  فقط یک شریک؛ خالی یعنی همه
     * @return array<int, array{earned_rial: int, settled_rial: int, balance_rial: int, pending_rial: int}> کلید owner_id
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

        // پول کامل ثبت شده، فقط چک‌ها هنوز پاس نشده‌اند.
        $pending = DB::table('order_line_owner_shares AS s')
            ->join('order_lines AS l', 'l.id', '=', 's.order_line_id')
            ->join('orders AS o', 'o.id', '=', 'l.order_id')
            ->where('o.stage', '<>', OrderStage::Cancelled->value)
            ->whereNull('o.profit_recognized_at')
            ->whereColumn('o.paid_rial', '>=', 'o.total_rial')
            ->when($ownerId !== null, fn ($query) => $query->where('s.owner_id', $ownerId))
            ->select('s.owner_id')
            ->selectRaw('SUM(s.final_profit_rial) AS pending_rial')
            ->groupBy('s.owner_id')
            ->pluck('pending_rial', 'owner_id');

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

        $ownerIds = collect($earned->keys())->merge($refunded->keys())->merge($settled->keys())
            ->merge($pending->keys())->unique();

        $result = [];

        foreach ($ownerIds as $id) {
            $earnedRial = (int) ($earned[$id] ?? 0) + (int) ($refunded[$id] ?? 0);
            $settledRial = (int) ($settled[$id] ?? 0);

            $result[(int) $id] = [
                'earned_rial' => $earnedRial,
                'settled_rial' => $settledRial,
                'balance_rial' => $earnedRial - $settledRial,
                'pending_rial' => (int) ($pending[$id] ?? 0),
            ];
        }

        return $result;
    }

    public const EMPTY = ['earned_rial' => 0, 'settled_rial' => 0, 'balance_rial' => 0, 'pending_rial' => 0];

    /** @return array{earned_rial: int, settled_rial: int, balance_rial: int, pending_rial: int} */
    public static function of(int $ownerId): array
    {
        return self::all($ownerId)[$ownerId] ?? self::EMPTY;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Models\Owner;
use App\Support\JalaliDateRange;
use Illuminate\Support\Facades\DB;

/**
 * صورت‌حساب یک شریک در یک بازه: فروش ردیف‌به‌ردیف، سود و کارمزد و هزینه
 * اعتبار، موجودی باقی‌مانده، و مانده طلب.
 *
 * یک جا ساخته می‌شود و دو جا خوانده: گزارش «سود و کارمزد شرکا» در پنل ادمین
 * و پنل خود شریک. دو نسخه از یک حساب یعنی روزی که دو عدد متفاوت ببینند.
 *
 * فقط سفارش‌هایی که سودشان به‌حساب آمده (پرداخت کامل، `profit_recognized_at`).
 *
 * @see docs/ACCOUNTING.md بخش ۸
 */
final class PartnerStatement
{
    /**
     * @return array{owner: array<string, mixed>, balance: array{earned_rial: int, settled_rial: int, balance_rial: int, pending_rial: int}, totals: array<string, int>, remaining_stock: list<array<string, mixed>>, invoices: list<array<string, mixed>>}
     */
    public function for(Owner $owner, JalaliDateRange $range): array
    {
        $query = DB::table('order_line_owner_shares AS s')
            ->join('order_lines AS l', 'l.id', '=', 's.order_line_id')
            ->join('orders AS o', 'o.id', '=', 'l.order_id')
            ->where('s.owner_id', $owner->id)
            ->whereNotIn('o.stage', ['placed', 'cancelled'])
            ->whereNotNull('o.profit_recognized_at');

        if ($range->from !== null) {
            $query->where('o.placed_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $query->where('o.placed_at', '<', $range->to);
        }

        $invoiceRows = (clone $query)
            ->selectRaw('o.id AS order_id, o.number AS order_number')
            ->selectRaw('to_char(o.placed_at, \'YYYY-MM-DD"T"HH24:MI:SS"Z"\') AS placed_at')
            ->selectRaw('l.item_name AS product_name')
            ->selectRaw('s.qty, s.profit_rial, s.commission_paid_rial, s.commission_share_rial, s.credit_cost_rial, s.final_profit_rial')
            ->orderByDesc('o.placed_at')
            ->get();

        $invoices = $invoiceRows->map(fn (object $row): array => [
            'order_id' => (int) $row->order_id,
            'order_number' => (string) $row->order_number,
            'placed_at' => $row->placed_at === null ? null : (string) $row->placed_at,
            'product_name' => (string) $row->product_name,
            'qty' => (int) $row->qty,
            'profit_rial' => (int) $row->profit_rial,
            'commission_paid_rial' => (int) $row->commission_paid_rial,
            'commission_share_rial' => (int) $row->commission_share_rial,
            'credit_cost_rial' => (int) $row->credit_cost_rial,
            'final_profit_rial' => (int) $row->final_profit_rial,
        ])->all();

        $totals = [
            'invoice_count' => $invoiceRows->pluck('order_id')->unique()->count(),
            'qty' => (int) $invoiceRows->sum('qty'),
            'profit_rial' => (int) $invoiceRows->sum('profit_rial'),
            'commission_paid_rial' => (int) $invoiceRows->sum('commission_paid_rial'),
            'commission_share_rial' => (int) $invoiceRows->sum('commission_share_rial'),
            'credit_cost_rial' => (int) $invoiceRows->sum('credit_cost_rial'),
            'final_profit_rial' => (int) $invoiceRows->sum('final_profit_rial'),
        ];

        // موجودی باقی‌مانده این مالک، به تفکیک کالا — بازه روی این اثر
        // ندارد، چون موجودی الان را نشان می‌دهد، نه موجودی آن بازه را.
        $remainingStock = DB::table('stock_lots AS sl')
            ->join('products AS p', 'p.id', '=', 'sl.product_id')
            ->where('sl.owner_id', $owner->id)
            ->groupBy('p.id', 'p.name')
            ->havingRaw('SUM(sl.qty_on_hand) > 0')
            ->select('p.id AS product_id', 'p.name AS product_name')
            ->selectRaw('SUM(sl.qty_on_hand) AS on_hand')
            ->selectRaw('SUM(sl.qty_reserved) AS reserved')
            ->selectRaw('SUM(sl.qty_on_hand * sl.unit_cost_rial) AS value_rial')
            ->orderByDesc('value_rial')
            ->get()
            ->map(fn (object $row): array => [
                'product_id' => (int) $row->product_id,
                'product_name' => (string) $row->product_name,
                'on_hand' => (int) $row->on_hand,
                'reserved' => (int) $row->reserved,
                'value_rial' => (int) $row->value_rial,
            ])
            ->all();

        return [
            'owner' => [
                'id' => $owner->id,
                'name' => $owner->name,
                'type' => $owner->type->value,
                'commission_rate_bp' => $owner->commission_rate_bp,
            ],
            'balance' => OwnerBalance::of($owner->id),
            'totals' => $totals,
            'remaining_stock' => $remainingStock,
            'invoices' => $invoices,
        ];
    }

    /**
     * ردیف‌های اکسل همان صورت‌حساب.
     *
     * @param  list<array<string, mixed>>  $invoices
     * @return array{0: list<string>, 1: list<list<mixed>>}
     */
    public static function sheet(array $invoices): array
    {
        return [
            ['شماره سفارش', 'تاریخ', 'کالا', 'تعداد', 'سود', 'کارمزد داده‌شده', 'سهم کارمزد', 'هزینه اعتبار', 'سود نهایی'],
            array_map(fn (array $row): array => [
                $row['order_number'], $row['placed_at'] ?? '', $row['product_name'], $row['qty'],
                $row['profit_rial'], $row['commission_paid_rial'], $row['commission_share_rial'],
                $row['credit_cost_rial'], $row['final_profit_rial'],
            ], $invoices),
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Excel\SpreadsheetIO;
use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ordering\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Owner;
use App\Support\ApiResponse;
use App\Support\JalaliDateRange;
use Carbon\Carbon;
use Generator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Morilog\Jalali\Jalalian;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * گزارش‌ها — SPEC بخش ۱۹.
 *
 * همه با بازه تاریخ شمسی (`from`، `to`) فیلتر می‌شوند و با `?export=1`
 * به‌جای JSON، اکسل می‌دهند — همان دو ستون جدول، فقط فایل.
 */
class ReportController extends Controller
{
    /** فروش به تفکیک روز، ماه، کالا، دسته یا گروه مشتری. */
    public function sales(Request $request): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());
        $groupBy = $request->string('group_by', 'day')->toString();

        $query = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->whereNotIn('orders.stage', ['placed', 'cancelled']);

        if ($range->from !== null) {
            $query->where('orders.placed_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $query->where('orders.placed_at', '<', $range->to);
        }

        $tz = (string) config('shop.timezone');

        // روز و ماه به **وقت تهران** گروه می‌شوند، نه UTC: سفارش ساعت ۰۱:۰۰
        // بامداد تهران در UTC روز قبل است و در گزارش روز اشتباه می‌افتاد.
        // ماه شمسی در PHP از روی همان روز تهران ساخته می‌شود (پایین‌تر).
        [$selectRaw, $selectBindings] = match ($groupBy) {
            'product' => ['order_lines.item_name AS bucket', []],
            'category' => ["COALESCE(categories.name, 'بدون دسته') AS bucket", []],
            'group' => ['customer_groups.name AS bucket', []],
            default => ["to_char(orders.placed_at AT TIME ZONE ?, 'YYYY-MM-DD') AS bucket", [$tz]],
        };

        if ($groupBy === 'category') {
            $query->leftJoin('products', function ($join): void {
                $join->on('products.id', '=', 'order_lines.item_id')
                    ->where('order_lines.item_type', '=', 'product');
            })->leftJoin('categories', 'categories.id', '=', 'products.category_id');
        }

        if ($groupBy === 'group') {
            $query->join('customer_groups', 'customer_groups.id', '=', 'orders.group_id');
        }

        $rows = $query
            ->selectRaw($selectRaw, $selectBindings)
            ->selectRaw('COUNT(DISTINCT orders.id) AS order_count')
            ->selectRaw('SUM(order_lines.qty) AS qty')
            ->selectRaw('SUM(order_lines.gross_rial) AS gross_rial')
            ->selectRaw('SUM(order_lines.vat_rial) AS vat_rial')
            ->groupBy('bucket')
            ->orderByDesc('gross_rial')
            ->get();

        if ($groupBy === 'month') {
            $rows = $this->bucketByJalaliMonth($rows);
        }

        $data = $rows->map(fn (object $row): array => [
            'label' => $this->salesLabel((string) $row->bucket, $groupBy),
            'order_count' => (int) $row->order_count,
            'qty' => (int) $row->qty,
            'gross_rial' => (int) $row->gross_rial,
            'vat_rial' => (int) $row->vat_rial,
        ])->all();

        $groupLabel = match ($groupBy) {
            'month' => 'ماه',
            'product' => 'کالا',
            'category' => 'دسته',
            'group' => 'گروه مشتری',
            default => 'روز',
        };

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'sales.xlsx',
                [$groupLabel, 'تعداد سفارش', 'تعداد کالا', 'مبلغ ناخالص', 'مالیات'],
                array_map(fn (array $row): array => array_values($row), $data),
            );
        }

        return ApiResponse::ok(['group_label' => $groupLabel, 'rows' => $data]);
    }

    /**
     * برچسب هر ردیف برای نمایش — سطرهای «روز» و «ماه» تاریخ میلادی
     * دیتابیس را دارند و اینجا به شمسی برمی‌گردند؛ بقیه عیناً همان نامی
     * هستند که از دیتابیس آمده‌اند.
     */
    private function salesLabel(string $bucket, string $groupBy): string
    {
        try {
            return match ($groupBy) {
                // bucket ماه از قبل «سال-ماه» شمسی است (bucketByJalaliMonth).
                'month' => str_replace('-', '/', $bucket),
                'product', 'category', 'group' => $bucket,
                // روز: bucket تاریخ میلادیِ **تهران** است و به شمسی برمی‌گردد.
                default => Jalalian::fromCarbon(Carbon::createFromFormat('Y-m-d', $bucket))->format('Y/m/d'),
            };
        } catch (Throwable) {
            return $bucket;
        }
    }

    /**
     * ردیف‌های روزانه (روز تهران) را در ماه **شمسی** جمع می‌کند.
     *
     * قبلاً ماه میلادی گروه می‌شد و برچسبش شمسی نشان داده می‌شد؛ پس
     * «۱۴۰۵/۰۷» در واقع جمع مهر-میلادی بود. جمع‌زدن ردیف‌ها درست است
     * چون هر سفارش یک `placed_at` دارد و فقط در یک روز می‌افتد.
     *
     * @param  Collection<int, object>  $rows
     * @return Collection<int, object>
     */
    private function bucketByJalaliMonth($rows)
    {
        $months = [];

        foreach ($rows as $row) {
            $jalali = Jalalian::fromCarbon(Carbon::createFromFormat('Y-m-d', (string) $row->bucket)->startOfDay());
            $key = sprintf('%04d-%02d', $jalali->getYear(), $jalali->getMonth());

            $months[$key] ??= (object) ['bucket' => $key, 'order_count' => 0, 'qty' => 0, 'gross_rial' => 0, 'vat_rial' => 0];

            foreach (['order_count', 'qty', 'gross_rial', 'vat_rial'] as $column) {
                $months[$key]->{$column} += (int) $row->{$column};
            }
        }

        return collect($months)->sortByDesc('gross_rial')->values();
    }

    /** سود و کارمزد هر شریک، در بازه. */
    public function partnerProfit(Request $request): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

        $query = DB::table('order_line_owner_shares')
            ->join('order_lines', 'order_lines.id', '=', 'order_line_owner_shares.order_line_id')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->join('owners', 'owners.id', '=', 'order_line_owner_shares.owner_id')
            ->whereNotIn('orders.stage', ['placed', 'cancelled'])
            // فقط سفارش کامل‌پرداخت‌شده (سود شناخته‌شده).
            ->whereNotNull('orders.profit_recognized_at');

        if ($range->from !== null) {
            $query->where('orders.placed_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $query->where('orders.placed_at', '<', $range->to);
        }

        $rows = $query
            ->selectRaw('owners.id AS owner_id, owners.name AS owner_name, owners.type AS owner_type')
            ->selectRaw('SUM(order_line_owner_shares.qty) AS qty')
            ->selectRaw('SUM(order_line_owner_shares.profit_rial) AS profit_rial')
            ->selectRaw('SUM(order_line_owner_shares.commission_paid_rial) AS commission_paid_rial')
            ->selectRaw('SUM(order_line_owner_shares.commission_share_rial) AS commission_share_rial')
            ->selectRaw('SUM(order_line_owner_shares.credit_cost_rial) AS credit_cost_rial')
            ->selectRaw('SUM(order_line_owner_shares.final_profit_rial) AS final_profit_rial')
            ->groupBy('owners.id', 'owners.name', 'owners.type')
            ->orderByDesc('final_profit_rial')
            ->get();

        $data = $rows->map(fn (object $row): array => [
            'owner_id' => (int) $row->owner_id,
            'owner_name' => (string) $row->owner_name,
            'owner_type' => (string) $row->owner_type,
            'qty' => (int) $row->qty,
            'profit_rial' => (int) $row->profit_rial,
            'commission_paid_rial' => (int) $row->commission_paid_rial,
            'commission_share_rial' => (int) $row->commission_share_rial,
            'credit_cost_rial' => (int) $row->credit_cost_rial,
            'final_profit_rial' => (int) $row->final_profit_rial,
        ])->all();

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'partner-profit.xlsx',
                ['شریک', 'نوع', 'تعداد', 'سود', 'کارمزد داده‌شده', 'سهم کارمزد', 'هزینه اعتبار', 'سود نهایی'],
                array_map(fn (array $row): array => [
                    $row['owner_name'], $row['owner_type'], $row['qty'], $row['profit_rial'],
                    $row['commission_paid_rial'], $row['commission_share_rial'],
                    $row['credit_cost_rial'], $row['final_profit_rial'],
                ], $data),
            );
        }

        return ApiResponse::ok($data);
    }

    /**
     * جزئیات یک شریک: کدام فاکتورها از جنسش فروخته، سود و کارمزد هر
     * کدام، موجودی باقی‌مانده به تفکیک کالا، و جمع‌های بازه — ریزتر از
     * ردیف تجمیعی `partnerProfit` (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
     */
    public function partnerProfitDetail(Request $request, Owner $owner): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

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

        $data = [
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

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'partner-'.$owner->id.'-invoices.xlsx',
                ['شماره سفارش', 'تاریخ', 'کالا', 'تعداد', 'سود', 'کارمزد داده‌شده', 'سهم کارمزد', 'هزینه اعتبار', 'سود نهایی'],
                array_map(fn (array $row): array => [
                    $row['order_number'], $row['placed_at'] ?? '', $row['product_name'], $row['qty'],
                    $row['profit_rial'], $row['commission_paid_rial'], $row['commission_share_rial'],
                    $row['credit_cost_rial'], $row['final_profit_rial'],
                ], $invoices),
            );
        }

        return ApiResponse::ok($data);
    }

    /** ارزش افزوده پرداختنی، به تفکیک روز. */
    public function vat(Request $request): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

        $query = DB::table('order_lines')
            ->join('orders', 'orders.id', '=', 'order_lines.order_id')
            ->whereNotIn('orders.stage', ['placed', 'cancelled']);

        if ($range->from !== null) {
            $query->where('orders.placed_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $query->where('orders.placed_at', '<', $range->to);
        }

        $rows = $query
            ->selectRaw("to_char(orders.placed_at AT TIME ZONE ?, 'YYYY-MM-DD') AS day", [(string) config('shop.timezone')])
            ->selectRaw('SUM(order_lines.net_rial) AS net_rial')
            ->selectRaw('SUM(order_lines.vat_rial) AS vat_rial')
            ->groupBy('day')
            ->orderBy('day')
            ->get();

        $data = $rows->map(fn (object $row): array => [
            'day' => $this->salesLabel((string) $row->day, 'day'),
            'net_rial' => (int) $row->net_rial,
            'vat_rial' => (int) $row->vat_rial,
        ])->all();

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'vat.xlsx',
                ['روز', 'جمع بدون مالیات', 'مالیات'],
                array_map(fn (array $row): array => array_values($row), $data),
            );
        }

        return ApiResponse::ok($data);
    }

    /** چک‌ها بر اساس سررسید. */
    public function cheques(Request $request): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

        $query = DB::table('payments')
            ->join('orders', 'orders.id', '=', 'payments.order_id')
            ->where('payments.method', 'cheque');

        // ستون سررسید «date» است؛ با رشته تاریخِ تهران مقایسه می‌شود، نه
        // با لحظه UTC (که روز را یک روز جابه‌جا می‌کرد).
        if ($range->fromDate() !== null) {
            $query->where('payments.cheque_due_date', '>=', $range->fromDate());
        }
        if ($range->toDateInclusive() !== null) {
            $query->where('payments.cheque_due_date', '<=', $range->toDateInclusive());
        }

        $rows = $query
            ->selectRaw('orders.number AS order_number')
            ->selectRaw('payments.cheque_bank, payments.cheque_number, payments.cheque_due_date, payments.cheque_status, payments.amount_rial')
            ->orderBy('payments.cheque_due_date')
            ->get();

        $data = $rows->map(fn (object $row): array => [
            'order_number' => (string) $row->order_number,
            'bank' => (string) ($row->cheque_bank ?? ''),
            'number' => (string) ($row->cheque_number ?? ''),
            'due_date' => (string) $row->cheque_due_date,
            'status' => (string) $row->cheque_status,
            'amount_rial' => (int) $row->amount_rial,
        ])->all();

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'cheques.xlsx',
                ['شماره سفارش', 'بانک', 'شماره چک', 'سررسید', 'وضعیت', 'مبلغ'],
                array_map(fn (array $row): array => array_values($row), $data),
            );
        }

        return ApiResponse::ok($data);
    }

    /** بدهی پرداخت‌نشده سفارش‌ها. */
    public function outstanding(Request $request): JsonResponse|StreamedResponse
    {
        $base = fn () => Order::query()
            ->with(['customer.user'])
            ->whereNotIn('stage', ['cancelled', 'closed'])
            ->whereColumn('total_rial', '>', 'paid_rial');

        $toRow = fn (Order $order): array => [
            'number' => $order->number,
            'customer_name' => $order->customer->user->displayName(),
            'total_rial' => $order->total_rial,
            'paid_rial' => $order->paid_rial,
            'outstanding_rial' => $order->outstandingRial(),
        ];

        if ($request->boolean('export')) {
            // خروجی کامل است ولی دسته‌دسته خوانده می‌شود، نه یک‌جا.
            $rows = (function () use ($base, $toRow): Generator {
                foreach ($base()->orderBy('id')->lazyById(500) as $order) {
                    yield array_values($toRow($order));
                }
            })();

            return SpreadsheetIO::download(
                'outstanding.xlsx',
                ['شماره سفارش', 'مشتری', 'مبلغ کل', 'پرداخت‌شده', 'مانده'],
                $rows,
            );
        }

        $page = $base()
            ->orderByRaw('(total_rial - paid_rial) DESC')
            ->orderBy('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $page->setCollection($page->getCollection()->map($toRow)),
        );
    }

    /** اعتبار: صادرشده، مصرف‌شده، مانده، و سودی که انقضا به مالکان برگرداند. */
    public function credit(Request $request): JsonResponse|StreamedResponse
    {
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

        $query = DB::table('credit_entries');

        if ($range->from !== null) {
            $query->where('created_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $query->where('created_at', '<', $range->to);
        }

        // PostgreSQL جمع را رشته برمی‌گرداند؛ بی تبدیل، `abs()` پایین با strict_types می‌شکند.
        $issued = (int) (clone $query)->where('amount_rial', '>', 0)->sum('amount_rial');
        $spent = (int) (clone $query)->where('amount_rial', '<', 0)
            ->where('status', CreditStatus::Available->value)
            ->sum('amount_rial');

        $balance = (int) DB::table('credit_entries')
            ->whereIn('status', [CreditStatus::Available->value, CreditStatus::Pending->value])
            ->sum('amount_rial');

        // اعتبار دستی حذف شده؛ تنها هزینه‌ای که باید برگردد همان بخش
        // منقضی‌شده اعتبار خرید است که انقضا به مالکش پس داده
        // (ACCOUNTING §۶ — credit_expiry_refunds).
        $refundQuery = DB::table('credit_expiry_refunds');

        if ($range->from !== null) {
            $refundQuery->where('created_at', '>=', $range->from);
        }
        if ($range->to !== null) {
            $refundQuery->where('created_at', '<', $range->to);
        }

        $refunded = (int) $refundQuery->sum('amount_rial');

        $data = [
            'issued_rial' => $issued,
            'spent_rial' => abs($spent),
            'balance_rial' => $balance,
            'refunded_rial' => $refunded,
        ];

        if ($request->boolean('export')) {
            return SpreadsheetIO::download(
                'credit.xlsx',
                ['صادرشده', 'مصرف‌شده', 'مانده کل', 'برگشتی به مالکان (انقضا)'],
                [[$data['issued_rial'], $data['spent_rial'], $data['balance_rial'], $data['refunded_rial']]],
            );
        }

        return ApiResponse::ok($data);
    }
}

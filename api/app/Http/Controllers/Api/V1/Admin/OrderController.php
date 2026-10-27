<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\InvoicePdf;
use App\Domain\Ordering\OrderFilters;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PickingListPdf;
use App\Domain\Ordering\PostLabelPdf;
use App\Domain\Ordering\ReturnOrderLine;
use App\Domain\Ordering\ReturnRefund;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Models\OrderLine;
use App\Models\OrderRefund;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * سفارش‌ها در پنل ادمین.
 *
 * **بررسی دسترسی گذار اینجا است و نه در مسیر:** یک مسیر، همه گذارها را
 * می‌گیرد و دسترسی لازم به **مرحله مقصد** بسته است (نگاشت SPEC بخش
 * ۱۷). نوشتن یک مسیر برای هر گذار، هفت مسیر تقریباً یکسان می‌ساخت و
 * اضافه شدن یک مرحله در آینده یعنی یادش رفتن یکی از آن‌ها.
 *
 * صفحه کانبان به فاز ۲ رفت (تصمیم کاربر)؛ فهرست با فیلتر مرحله همان
 * کار را می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۷
 */
class OrderController extends Controller
{
    /** سقف نمایش هر ستون کانبان؛ بیشترش «دیدن همه» را می‌زند. */
    private const BOARD_COLUMN_CAP = 20;

    /** سقف سفارش در یک خروجی PDF؛ بیشترش فیلتر را محدودتر کند. */
    private const EXPORT_CAP = 300;

    /** سقف سفارش در یک تغییر مرحلهٔ گروهی. */
    private const BULK_STAGE_CAP = 200;

    public function __construct(
        private readonly AdvanceStage $advanceStage,
        private readonly InvoicePdf $invoicePdf,
        private readonly PostLabelPdf $postLabelPdf,
        private readonly PickingListPdf $pickingListPdf,
        private readonly ReturnOrderLine $returnOrderLine,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(OrderFilters::rules());

        $query = OrderFilters::apply(
            Order::query()->with(['customer.user', 'group', 'payments']),
            $filters,
        );

        $orders = $query->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $orders->setCollection(
                $orders->getCollection()->map(
                    fn (Order $order): array => OrderResource::summary($order),
                ),
            ),
            ['stages' => $this->stages()],
        );
    }

    public function show(Order $order): JsonResponse
    {
        return ApiResponse::ok(['order' => OrderResource::full($order)]);
    }

    /**
     * نمای کانبان: همان فهرست، چیده‌شده در ستون هر مرحله.
     *
     * نمای دیگری از همان فهرست است، نه داده دیگر (تصمیم کاربر، ثبت‌شده
     * در ROADMAP). هر ستون **سقف دارد** — کانبان برای نگاه سریع است، نه
     * برای دیدن هزار سفارش بسته‌شده؛ کسی که بیشتر از سقف لازم دارد،
     * «دیدن همه» را می‌زند و همان فهرست فیلترشده صفحه‌بندی‌شده را باز
     * می‌کند. `total` واقعی هر ستون هم می‌آید تا این دکمه فقط وقتی باشد
     * که چیزی برای دیدن بیشتر هست.
     *
     * ترتیب داخل ستون **قدیمی‌ترین اول** است، برخلاف فهرست معمولی که
     * تازه‌ترین اول را نشان می‌دهد: کانبان صف کار است، و سفارشی که
     * زودتر به این مرحله رسیده، زودتر باید از آن بیرون برود.
     *
     * @see docs/SPEC.md بخش ۱۳
     */
    public function board(Request $request): JsonResponse
    {
        $filters = $request->validate(OrderFilters::rules());

        // هر ستون خودش مرحله دارد؛ فیلتر مرحله در تخته معنا ندارد.
        unset($filters['stage'], $filters['stages']);

        $columns = [];

        foreach (OrderStage::cases() as $stage) {
            $query = OrderFilters::apply(
                Order::query()
                    ->with(['customer.user', 'group', 'payments'])
                    ->where('stage', $stage->value),
                $filters,
                withSort: false,
            );

            // سفارش تحویل‌شده‌ای که فقط منتظر پاس شدن چک است کار صف نیست؛
            // دو ماه در ستون «تحویل‌شده» می‌ماند و آن را پر می‌کند. جایش
            // «میز چک» است و اینجا فقط شمارنده‌اش می‌آید.
            if ($stage === OrderStage::Delivered) {
                $query->whereDoesntHave('payments', fn ($payment) => $payment
                    ->where('method', 'cheque')
                    ->where('status', 'approved')
                    ->whereNot('cheque_status', 'cleared'));
            }

            $total = (clone $query)->count();

            $orders = $query
                ->orderBy('placed_at')
                ->orderBy('id')
                ->limit(self::BOARD_COLUMN_CAP)
                ->get();

            $columns[] = [
                'stage' => $stage->value,
                'label' => $stage->label(),
                'total' => $total,
                'orders' => $orders->map(fn (Order $order): array => OrderResource::summary($order))->all(),
            ];
        }

        return ApiResponse::ok([
            'columns' => $columns,
            // تحویل‌شده‌هایی که منتظر پاس شدن چک‌اند؛ از ستون بالا کنار رفته‌اند.
            'awaiting_cheque_total' => Order::query()
                ->where('stage', OrderStage::Delivered->value)
                ->awaitingChequeSettlement()
                ->count(),
        ]);
    }

    /**
     * بردن سفارش به مرحله بعد.
     *
     * ارسال با چک نقدنشده تأیید جدا نمی‌خواهد؛ فقط بدهی مانع است.
     */
    public function advance(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['required', Rule::enum(OrderStage::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'stage.required' => 'مرحله مقصد را انتخاب کنید.',
        ]);

        $target = OrderStage::from($validated['stage']);

        $this->authorizeStage($request, $target);

        $order = ($this->advanceStage)(
            order: $order,
            target: $target,
            note: $validated['note'] ?? null,
            userId: $request->user()?->id,
        );

        return ApiResponse::ok(['order' => OrderResource::full($order)]);
    }

    /**
     * فاکتور یا پیش‌فاکتور PDF.
     *
     * کدام‌یک، از خود سفارش درمی‌آید و پارامتر ندارد: سفارشی که هیچ
     * پرداخت تأییدشده‌ای ندارد پیش‌فاکتور می‌گیرد (SPEC بخش ۱۶). اجازه
     * انتخاب دستی یعنی کسی بتواند سند پرداخت‌نشده را «فاکتور» صدا کند.
     */
    public function invoice(Order $order): Response
    {
        return response(
            $this->invoicePdf->render($order),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => sprintf(
                    'inline; filename="%s"',
                    $this->invoicePdf->filename($order),
                ),
            ],
        );
    }

    /**
     * خروجی گروهی PDF: پست، انبار یا فاکتور.
     *
     * سفارش‌ها یا با **شناسه** می‌آیند (تیک‌زده‌ها) یا با **فیلتر** («همهٔ
     * نتیجهٔ فیلتر»، حتی صفحه‌های دیگر). مرجع فیلتر همان `OrderFilters`
     * فهرست است، پس «همه» دقیقاً همان چیزی است که ادمین روی صفحه
     * می‌بیند.
     *
     * فاکتور گروهی هم مثل تکی سود و حساب شرکا را ندارد؛ قالبش یکی است.
     */
    public function export(Request $request, string $kind): Response
    {
        abort_unless(in_array($kind, ['post', 'picking', 'invoices'], true), 404);

        $orders = $this->selected($request, self::EXPORT_CAP);

        [$content, $filename] = match ($kind) {
            'post' => [$this->postLabelPdf->render($orders), $this->postLabelPdf->filename()],
            'picking' => [$this->pickingListPdf->render($orders), $this->pickingListPdf->filename()],
            default => [$this->invoicePdf->renderMany($orders), 'invoices.pdf'],
        };

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => sprintf('inline; filename="%s"', $filename),
        ]);
    }

    /**
     * تغییر مرحلهٔ گروهی.
     *
     * هر سفارش **جدا** و با همان `AdvanceStage` تک‌سفارشی می‌رود، پس همهٔ
     * قاعده‌ها (گذار مجاز، بدهی مانع ارسال، دلیل لغو، اثر انبار و مالی)
     * بدون هیچ استثنایی اعمال می‌شود. یکی که نشد، بقیه را نگه نمی‌دارد:
     * پاسخ فهرست موفق‌ها و ناموفق‌ها (با دلیل) را می‌دهد تا ادمین بداند
     * کدام سفارش‌ها دست نخورده ماندند.
     */
    public function bulkStage(Request $request): JsonResponse
    {
        $request->validate([
            'stage' => ['required', Rule::enum(OrderStage::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'stage.required' => 'مرحله مقصد را انتخاب کنید.',
        ]);

        $target = OrderStage::from($request->string('stage')->toString());
        $note = $request->filled('note') ? $request->string('note')->toString() : null;

        $this->authorizeStage($request, $target);

        $orders = $this->selected($request, self::BULK_STAGE_CAP);

        $moved = [];
        $failed = [];

        foreach ($orders as $order) {
            try {
                ($this->advanceStage)(
                    order: $order,
                    target: $target,
                    note: $note,
                    userId: $request->user()?->id,
                );

                $moved[] = $order->number;
            } catch (ApiException $exception) {
                $failed[] = ['number' => $order->number, 'message' => $exception->getMessage()];
            }
        }

        return ApiResponse::ok([
            'moved' => count($moved),
            'failed' => $failed,
        ]);
    }

    /**
     * سفارش‌های انتخاب‌شدهٔ یک درخواست گروهی، قدیمی‌ترین اول.
     *
     * @return Collection<int, Order>
     */
    private function selected(Request $request, int $cap): Collection
    {
        $validated = $request->validate([
            'ids' => ['nullable', 'array', 'max:'.$cap],
            'ids.*' => ['integer', 'min:1'],
            'filters' => ['nullable', 'array'],
            ...OrderFilters::rules('filters.'),
        ], [
            'ids.max' => "حداکثر {$cap} سفارش در هر بار.",
        ]);

        $query = Order::query()
            ->with(['customer.user', 'group', 'payments'])
            ->orderBy('placed_at')
            ->orderBy('id');

        if (isset($validated['ids']) && $validated['ids'] !== []) {
            $query->whereIn('id', $validated['ids']);
        } elseif (array_key_exists('filters', $validated)) {
            OrderFilters::apply($query, $validated['filters'] ?? [], withSort: false);
        } else {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'هیچ سفارشی انتخاب نشده است.',
            );
        }

        if ($query->count() > $cap) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                "بیش از {$cap} سفارش انتخاب شده؛ فیلتر را محدودتر کنید.",
            );
        }

        $orders = $query->get();

        if ($orders->isEmpty()) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'سفارشی با این انتخاب پیدا نشد.',
            );
        }

        return $orders;
    }

    /** مرجوعی کامل یا جزئی یک ردیف — SPEC بخش ۱۳. */
    public function returnLine(Request $request, Order $order, OrderLine $line): JsonResponse
    {
        abort_unless($line->order_id === $order->id, 404);

        $validated = $request->validate([
            'qty' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'qty.required' => 'تعداد مرجوعی را وارد کنید.',
            'reason.required' => 'دلیل مرجوعی را بنویسید.',
        ]);

        $return = ($this->returnOrderLine)(
            line: $line,
            qty: $validated['qty'],
            reason: $validated['reason'],
            userId: $request->user()?->id,
        );

        return ApiResponse::created([
            'return_id' => $return->id,
            'returned_qty' => $line->refresh()->returned_qty,
        ]);
    }

    /** ثبت پولی که بابت مرجوعی به مشتری برگردانده شد (`ReturnRefund`). */
    public function refund(Request $request, Order $order, ReturnRefund $refund): JsonResponse
    {
        $validated = $request->validate([
            'amount_rial' => ['required', 'integer', 'min:1'],
            'method' => ['required', 'string', 'in:'.implode(',', array_keys(OrderRefund::METHODS))],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'amount_rial.required' => 'مبلغ استرداد را وارد کنید.',
            'method.required' => 'روش استرداد را انتخاب کنید.',
            'method.in' => 'روش استرداد معتبر نیست.',
        ]);

        $record = $refund(
            $order,
            (int) $validated['amount_rial'],
            $validated['method'],
            $validated['reference'] ?? null,
            $validated['note'] ?? null,
            $request->user()?->id,
        );

        return ApiResponse::created([
            'refund_id' => $record->id,
            'refund' => ReturnRefund::summary($order->refresh()),
        ]);
    }

    /**
     * دسترسی لازم برای رفتن به یک مرحله.
     *
     * نگاشت در خود `OrderStage` است تا هر جایی که مرحله را عوض می‌کند
     * از یک قاعده تبعیت کند.
     */
    private function authorizeStage(Request $request, OrderStage $target): void
    {
        $permission = $target->permissionToEnter();

        if ($request->user()?->can($permission) !== true) {
            throw ApiException::forbidden(
                sprintf('برای بردن سفارش به «%s» دسترسی ندارید.', $target->label()),
                ErrorCode::FORBIDDEN,
            );
        }
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function stages(): array
    {
        return array_map(
            fn (OrderStage $stage): array => [
                'value' => $stage->value,
                'label' => $stage->label(),
            ],
            OrderStage::cases(),
        );
    }
}

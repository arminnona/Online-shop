<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\InvoicePdf;
use App\Domain\Ordering\OrderStage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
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
    public function __construct(
        private readonly AdvanceStage $advanceStage,
        private readonly InvoicePdf $invoicePdf,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $query = Order::query()->with(['customer.user', 'group', 'payments']);

        if ($request->filled('stage')) {
            $query->where('stage', $request->string('stage')->toString());
        }

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();

            $query->where(function ($inner) use ($term): void {
                $inner->where('number', 'ilike', "%{$term}%")
                    ->orWhereHas('customer.user', fn ($user) => $user
                        ->where('name', 'ilike', "%{$term}%")
                        ->orWhere('mobile', 'ilike', "%{$term}%"));
            });
        }

        // فیلتر «معوق» — همان قاعده `isOverdue`، در SQL.
        if ($request->boolean('overdue')) {
            $query->overdue();
        }

        // فیلتر «چک نقد نشده» (SPEC بخش ۱۳).
        if ($request->boolean('uncleared_cheque')) {
            $query->whereHas('payments', fn ($payment) => $payment
                ->where('method', 'cheque')
                ->where('status', 'approved')
                ->whereNot('cheque_status', 'cleared'));
        }

        $orders = $query
            ->orderByDesc('placed_at')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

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
     * بردن سفارش به مرحله بعد.
     *
     * `confirm_uncleared_cheque` جای همان «پیام تأیید» SPEC بخش ۱۴
     * است: ارسال سفارشی که چکش نقد نشده، تصمیم آگاهانه می‌خواهد.
     */
    public function advance(Request $request, Order $order): JsonResponse
    {
        $validated = $request->validate([
            'stage' => ['required', Rule::enum(OrderStage::class)],
            'note' => ['nullable', 'string', 'max:500'],
            'confirm_uncleared_cheque' => ['nullable', 'boolean'],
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
            allowUnclearedCheque: (bool) ($validated['confirm_uncleared_cheque'] ?? false),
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

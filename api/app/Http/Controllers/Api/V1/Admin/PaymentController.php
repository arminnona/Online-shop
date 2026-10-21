<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Identity\Permissions;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewChequeStep;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateBouncedAt;
use App\Domain\Payments\UpdateChequeStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\PaymentRequest;
use App\Http\Resources\ChequeReviewPayload;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * پرداخت‌ها و چک‌ها در پنل ادمین.
 *
 * فهرست روی **پرداخت** است و نه سفارش: کار حسابدار «این فیش‌ها را
 * بررسی کن» است، نه «این سفارش‌ها را». برای همین فیلترهایش هم وضعیت
 * بررسی و وضعیت چک‌اند.
 *
 * @see docs/SPEC.md بخش ۱۴
 */
class PaymentController extends Controller
{
    public function __construct(
        private readonly RecordPayment $recordPayment,
        private readonly ReviewPayment $reviewPayment,
        private readonly UpdateChequeStatus $updateChequeStatus,
        private readonly UpdateBouncedAt $updateBouncedAt,
        private readonly PaymentDocument $documents,
        private readonly ReviewChequeStep $reviewChequeStep,
    ) {}

    /** فیش یا تصویر چک — فقط با دسترسی `payments.view` (مسیر در routes). */
    public function document(Request $request, Payment $payment): BinaryFileResponse
    {
        return $this->documents->response($payment, $request->boolean('thumb'));
    }

    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()->with(['order.customer.user', 'document']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status')->toString());
        }

        if ($request->filled('method')) {
            $query->where('method', $request->string('method')->toString());
        }

        if ($request->filled('cheque_status')) {
            $query->where('cheque_status', $request->string('cheque_status')->toString());
        }

        // چک‌های نزدیک سررسید — داشبورد حسابدار همین را می‌خواهد.
        if ($request->filled('due_within_days')) {
            $query->where('method', PaymentMethod::Cheque)
                ->whereNotNull('cheque_due_date')
                ->whereDate(
                    'cheque_due_date',
                    '<=',
                    now()->addDays($request->integer('due_within_days'))->toDateString(),
                )
                ->whereNot('cheque_status', ChequeStatus::Cleared->value);
        }

        $payments = $query
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $payments->setCollection(
                $payments->getCollection()->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'order_id' => $payment->order_id,
                    'order_number' => $payment->order->number,
                    'customer_name' => $payment->order->customer->user->displayName(),

                    'method' => $payment->method->value,
                    'method_label' => $payment->method->label(),
                    'status' => $payment->status->value,
                    'status_label' => $payment->status->label(),

                    'amount_rial' => $payment->amount_rial,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                    'reference' => $payment->reference,

                    'document_url' => $this->documents->url($payment, false),
                    'document_thumb_url' => $this->documents->url($payment, false, true),

                    'cheque_status' => $payment->cheque_status?->value,
                    'cheque_status_label' => $payment->cheque_status?->label(),
                    'cheque_due_date' => $payment->cheque_due_date?->toDateString(),
                    'bounced_at' => $payment->bounced_at?->toIso8601String(),
                    'cheque_number' => $payment->cheque_number,
                    'cheque_stage' => $payment->method === PaymentMethod::Cheque ? ChequeReviewPayload::stage($payment) : null,
                    'cheque_stage_label' => $payment->method === PaymentMethod::Cheque ? ChequeReviewPayload::stageLabel($payment) : null,

                    'reject_reason' => $payment->reject_reason,
                ]),
            ),
            [
                'methods' => $this->options(PaymentMethod::cases()),
                'statuses' => $this->options(PaymentStatus::cases()),
                'cheque_statuses' => $this->options(ChequeStatus::cases()),
            ],
        );
    }

    /**
     * ثبت پرداخت از طرف کارمند.
     *
     * مشتری خودش هم می‌تواند ثبت کند (پنل مشتری)، ولی کارمند هم لازم
     * دارد: فیشی که تلفنی اعلام شده یا چکی که دستی تحویل گرفته شده.
     */
    public function store(PaymentRequest $request, Order $order): JsonResponse
    {
        // سررسید دورتر از مدت سفارش (ادامهٔ سفارش ناتمام مشتری) فقط با دسترسی جدا.
        $exceed = $request->boolean('exceed');

        if ($exceed && ! (bool) $request->user()?->can(Permissions::ORDERS_EXCEED_LIMITS)) {
            throw ApiException::forbidden('برای عبور از حد استاندارد چک دسترسی ندارید.');
        }

        $payment = ($this->recordPayment)(
            order: $order,
            method: $request->paymentMethod(),
            data: $request->paymentData(),
            userId: $request->user()?->id,
            exceed: $exceed,
        );

        return ApiResponse::created(['payment' => ['id' => $payment->id]]);
    }

    public function approve(Request $request, Payment $payment): JsonResponse
    {
        $payment = $this->reviewPayment->approve($payment, $request->user()?->id);

        return ApiResponse::ok(['payment' => $this->payload($payment)]);
    }

    public function reject(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'دلیل رد پرداخت را بنویسید.',
        ]);

        $payment = $this->reviewPayment->reject($payment, $validated['reason'], $request->user()?->id);

        return ApiResponse::ok(['payment' => $this->payload($payment)]);
    }

    /**
     * یک قدم از مراحل بررسی چک: تأیید مرحله‌ی بعد یا رد.
     *
     * دسترسی به مرحله بستگی دارد: «تأیید صیادی» `cheques.verify_sayad`
     * می‌خواهد و بقیه `payments.review` (`ChequeStep::permission`).
     */
    public function chequeStep(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'min:3', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
        ], [
            'reason.required_if' => 'دلیل رد چک را بنویسید.',
        ]);

        $step = ReviewChequeStep::pendingStep($payment);

        if ($step !== null && ! (bool) $request->user()?->can($step->permission())) {
            throw ApiException::forbidden(sprintf('برای «%s» دسترسی ندارید.', $step->actionLabel()));
        }

        $payment = $validated['decision'] === 'approve'
            ? $this->reviewChequeStep->approve($payment, $request->user()?->id, $validated['note'] ?? null)
            : $this->reviewChequeStep->reject($payment, (string) $validated['reason'], $request->user()?->id);

        return ApiResponse::ok(['payment' => $this->payload($payment)]);
    }

    /** وضعیت بانکی چک: به بانک رفت، پاس شد، یا برگشت. */
    public function cheque(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'cheque_status' => ['required', Rule::enum(ChequeStatus::class)],
            // فقط با «برگشتی»؛ پیش‌فرض همین لحظه. آینده ممنوع است.
            'bounced_at' => ['nullable', 'date', 'before_or_equal:now'],
        ], [
            'cheque_status.required' => 'وضعیت تازه چک را انتخاب کنید.',
            'bounced_at.date' => 'تاریخ برگشت معتبر نیست.',
            'bounced_at.before_or_equal' => 'تاریخ برگشت نمی‌تواند در آینده باشد.',
        ]);

        $payment = ($this->updateChequeStatus)(
            payment: $payment,
            target: ChequeStatus::from($validated['cheque_status']),
            userId: $request->user()?->id,
            bouncedAt: isset($validated['bounced_at']) ? CarbonImmutable::parse($validated['bounced_at']) : null,
        );

        return ApiResponse::ok(['payment' => $this->payload($payment)]);
    }

    /** ویرایش تاریخ برگشت چکِ برگشتی؛ جریمه‌ی روزانه دوباره هم‌خوان می‌شود. */
    public function bouncedAt(Request $request, Payment $payment): JsonResponse
    {
        $validated = $request->validate([
            'bounced_at' => ['required', 'date', 'before_or_equal:now'],
        ], [
            'bounced_at.required' => 'تاریخ برگشت را وارد کنید.',
            'bounced_at.date' => 'تاریخ برگشت معتبر نیست.',
            'bounced_at.before_or_equal' => 'تاریخ برگشت نمی‌تواند در آینده باشد.',
        ]);

        $payment = ($this->updateBouncedAt)(
            payment: $payment,
            bouncedAt: CarbonImmutable::parse($validated['bounced_at']),
            userId: $request->user()?->id,
        );

        return ApiResponse::ok(['payment' => $this->payload($payment)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Payment $payment): array
    {
        $payment->refresh()->load('order');

        return [
            'id' => $payment->id,
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'cheque_status' => $payment->cheque_status?->value,
            'cheque_status_label' => $payment->cheque_status?->label(),
            'bounced_at' => $payment->bounced_at?->toIso8601String(),
            'reject_reason' => $payment->reject_reason,
            'review' => $payment->method === PaymentMethod::Cheque
                ? ChequeReviewPayload::for($payment, false, request()->user())
                : null,

            // مبلغ پرداخت‌شده سفارش با هر تصمیم عوض می‌شود؛ پنل باید
            // بدون درخواست دوم عدد تازه را ببیند.
            'order' => [
                'id' => $payment->order->id,
                'paid_rial' => $payment->order->paid_rial,
                'outstanding_rial' => $payment->order->outstandingRial(),
                // پاس شدن آخرین چک سفارشِ تحویل‌شده را خودکار می‌بندد.
                'stage' => $payment->order->stage->value,
                'stage_label' => $payment->order->stage->label(),
            ],
        ];
    }

    /**
     * @param  array<int, PaymentMethod|PaymentStatus|ChequeStatus>  $cases
     * @return list<array{value: string, label: string}>
     */
    private function options(array $cases): array
    {
        return array_map(
            fn (PaymentMethod|PaymentStatus|ChequeStatus $case): array => [
                'value' => $case->value,
                'label' => $case->label(),
            ],
            $cases,
        );
    }
}

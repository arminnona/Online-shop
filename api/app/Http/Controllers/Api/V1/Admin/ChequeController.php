<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\ChequeStep;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ChequeReviewPayload;
use App\Models\Payment;
use App\Support\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «میز چک»: چک‌های تأییدشده‌ای که هنوز نقد نشده‌اند، به ترتیب سررسید.
 *
 * سفارشی که تحویل شده و فقط منتظر پاس شدن چک است کار صف انبار نیست و
 * ماه‌ها منتظر می‌ماند؛ جایش اینجاست، نه ستون «تحویل‌شده» تخته. هر چک
 * اینجا به بانک می‌رود، پاس می‌شود یا برمی‌گردد (همان `UpdateChequeStatus`
 * پنل) و آخرین چکِ پاس‌شده، سفارش تحویل‌شده را خودکار می‌بندد.
 *
 * دسته‌ها (سررسید به وقت تهران):
 *   • overdue: سررسیدش گذشته و هنوز نقد نشده
 *   • today / week (تا ۷ روز آینده) / later
 *   • bounced: برگشتی که بدهی‌اش هنوز مانده — پیگیری می‌خواهد
 *   • review: چک‌هایی که هنوز از مراحل بررسی (مبلغ و تاریخ، صیادی، دریافت
 *     اصل) نگذشته‌اند؛ بقیه‌ی دسته‌ها فقط چکِ «اصلش رسیده» را دارند.
 */
class ChequeController extends Controller
{
    private const TZ = 'Asia/Tehran';

    private const BUCKETS = ['review', 'all', 'overdue', 'today', 'week', 'later', 'bounced'];

    public function __construct(private readonly PaymentDocument $documents) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'bucket' => ['nullable', Rule::in(self::BUCKETS)],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $bucket = $validated['bucket'] ?? 'all';
        $search = trim((string) ($validated['search'] ?? ''));

        $query = $this->bucketQuery($bucket)
            ->with(['order.customer.user', 'order.payments', 'document', 'chequeEvents.user']);

        if ($search !== '') {
            $term = '%'.$search.'%';
            $query->where(fn (Builder $q) => $q
                ->where('cheque_number', 'like', $term)
                ->orWhere('cheque_sayad_id', 'like', $term)
                ->orWhere('cheque_bank', 'like', $term)
                ->orWhereHas('order', fn (Builder $o) => $o->where('number', 'like', $term))
                ->orWhereHas('order.customer.user', fn (Builder $u) => $u
                    ->where('name', 'like', $term)->orWhere('mobile', 'like', $term)));
        }

        $bucket === 'bounced'
            ? $query->orderByDesc('bounced_at')
            : $query->orderByRaw('cheque_due_date is null')->orderBy('cheque_due_date')->orderBy('id');

        $cheques = $query->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $cheques->setCollection($cheques->getCollection()->map(
                fn (Payment $payment): array => $this->row($payment),
            )),
            ['summary' => $this->summary()],
        );
    }

    /**
     * @return Builder<Payment>
     */
    private function bucketQuery(string $bucket): Builder
    {
        $today = CarbonImmutable::now(self::TZ)->toDateString();
        $weekEnd = CarbonImmutable::now(self::TZ)->addDays(7)->toDateString();

        if ($bucket === 'review') {
            return Payment::query()
                ->where('method', PaymentMethod::Cheque)
                ->whereIn('cheque_step', [ChequeStep::Submitted->value, ChequeStep::TermsApproved->value, ChequeStep::SayadVerified->value])
                ->where('status', '<>', PaymentStatus::Rejected->value)
                ->whereHas('order', fn (Builder $order) => $order->whereNotIn('stage', [OrderStage::Cancelled->value]));
        }

        if ($bucket === 'bounced') {
            return Payment::query()
                ->where('method', PaymentMethod::Cheque)
                ->where('cheque_status', ChequeStatus::Bounced)
                ->whereHas('order', fn (Builder $order) => $order
                    ->whereColumn('paid_rial', '<', 'total_rial')
                    ->whereNot('stage', OrderStage::Cancelled->value));
        }

        $query = Payment::query()
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereIn('cheque_status', [ChequeStatus::Received->value, ChequeStatus::Deposited->value])
            ->where(fn (Builder $q) => $q->whereNull('cheque_step')->orWhere('cheque_step', ChequeStep::Received->value));

        return match ($bucket) {
            'overdue' => $query->whereDate('cheque_due_date', '<', $today),
            'today' => $query->whereDate('cheque_due_date', $today),
            'week' => $query->whereDate('cheque_due_date', '>', $today)->whereDate('cheque_due_date', '<=', $weekEnd),
            'later' => $query->whereDate('cheque_due_date', '>', $weekEnd),
            default => $query,
        };
    }

    /**
     * تعداد و جمع مبلغ هر دسته، برای نوار بالای صفحه.
     *
     * @return array<string, array{count: int, total_rial: int}>
     */
    private function summary(): array
    {
        $summary = [];

        foreach (self::BUCKETS as $bucket) {
            $query = $this->bucketQuery($bucket);

            $summary[$bucket] = [
                'count' => (clone $query)->count(),
                'total_rial' => (int) (clone $query)->sum('amount_rial'),
            ];
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(Payment $payment): array
    {
        $order = $payment->order;
        $customer = $order->customer;
        $status = $payment->cheque_status;

        $due = $payment->cheque_due_date;
        // هر دو سر، نیمه‌شبِ تهران: سررسید یک «تاریخ» است و نه لحظه؛ مقایسه با
        // ساعت منطقه‌ی دیگر، روز را یکی جابه‌جا می‌کرد.
        $daysToDue = $due === null
            ? null
            : (int) round(CarbonImmutable::now(self::TZ)->startOfDay()
                ->diffInDays(CarbonImmutable::parse($due->toDateString(), self::TZ)->startOfDay(), false));

        // اگر همین چک پاس شود، سفارش خودکار بسته می‌شود؟ (تحویل‌شده، بدون
        // بدهی و بدون چک نقدنشده‌ی دیگر)
        $othersUncleared = $order->payments->contains(
            fn (Payment $other): bool => $other->id !== $payment->id && $other->isUnclearedCheque(),
        );
        $willCloseOrder = $order->stage === OrderStage::Delivered
            && $order->outstandingRial() <= 0
            && ! $othersUncleared;

        return [
            'id' => $payment->id,
            'order_id' => $order->id,
            'order_number' => $order->number,
            'order_stage' => $order->stage->value,
            'order_stage_label' => $order->stage->label(),
            'customer_name' => $customer->invoice_name ?? $customer->user->displayName(),
            'customer_mobile' => $customer->user->mobile,

            'amount_rial' => $payment->amount_rial,
            'cheque_number' => $payment->cheque_number,
            'cheque_sayad_id' => $payment->cheque_sayad_id,
            'cheque_bank' => $payment->cheque_bank,
            'cheque_due_date' => $due?->toDateString(),
            'days_to_due' => $daysToDue,

            'cheque_status' => $status?->value,
            'cheque_status_label' => $status?->label(),
            'next_statuses' => $status === null
                ? []
                : array_map(fn (ChequeStatus $next): string => $next->value, $status->nextStatuses()),
            'bounced_at' => $payment->bounced_at?->toIso8601String(),
            'order_outstanding_rial' => $order->outstandingRial(),
            'will_close_order' => $willCloseOrder,

            'document_url' => $this->documents->url($payment, false),
            'document_thumb_url' => $this->documents->url($payment, false, true),

            'status' => $payment->status->value,
            'review' => ChequeReviewPayload::for($payment, false, request()->user()),
        ];
    }
}

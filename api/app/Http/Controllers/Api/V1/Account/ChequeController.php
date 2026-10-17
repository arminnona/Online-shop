<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * چک‌های مشتری و سررسیدشان.
 *
 * **تا امروز این اطلاعات فقط در پنل ادمین بود.** سیستم به مشتری پیامک
 * یادآوری می‌فرستاد (`RemindChequeDueCommand`) ولی اگر پیامک را از دست
 * می‌داد، هیچ‌جای سایت نمی‌توانست ببیند چه چکی کی سررسید می‌شود. چکِ
 * فراموش‌شده هم برای مشتری گران تمام می‌شود و هم برای فروشگاه.
 *
 * **فقط چکِ تأییدشده.** چکی که حسابدار ردش کرده پرداخت نیست؛ نشان
 * دادنش در فهرست «چک‌های من» یعنی مشتری فکر کند بدهی‌اش تسویه است.
 *
 * ترتیب، **سررسید صعودی** است و نه تاریخ ثبت: کاری که زودتر باید
 * انجام شود بالاتر می‌نشیند. چک‌های تسویه‌شده ته فهرست می‌روند چون
 * دیگر کاری نمی‌خواهند.
 *
 * @see docs/SPEC.md بخش ۱۲ — docs/LOYALTY_PLAN.md تصمیم ۵
 */
class ChequeController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $customer = $request->user()?->customer;

        if ($customer === null) {
            throw ApiException::forbidden(
                'این بخش برای حساب مشتری است.',
                ErrorCode::FORBIDDEN,
            );
        }

        $today = Carbon::today();

        $cheques = Payment::query()
            ->whereIn('order_id', Order::query()->where('customer_id', $customer->id)->select('id'))
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->with('order:id,number')
            ->orderByRaw('CASE WHEN cheque_status = ? THEN 1 ELSE 0 END', [ChequeStatus::Cleared->value])
            ->orderBy('cheque_due_date')
            ->orderBy('id')
            ->get()
            ->map(fn (Payment $payment): array => $this->payload($payment, $today))
            ->all();

        $open = array_values(array_filter(
            $cheques,
            static fn (array $one): bool => $one['is_open'],
        ));

        return ApiResponse::ok([
            'cheques' => $cheques,
            // خلاصه‌ای که کارت حساب لازم دارد، تا فرانت دوباره جمع نزند.
            'summary' => [
                'open_count' => count($open),
                'open_rial' => array_sum(array_column($open, 'amount_rial')),
                'overdue_count' => count(array_filter(
                    $open,
                    static fn (array $one): bool => $one['days_left'] !== null && $one['days_left'] < 0,
                )),
                'next_due_date' => $open[0]['due_date'] ?? null,
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Payment $payment, Carbon $today): array
    {
        $due = $payment->cheque_due_date;
        $status = $payment->cheque_status;

        return [
            'id' => $payment->id,
            'order_id' => $payment->order_id,
            'order_number' => $payment->order?->number,
            'amount_rial' => $payment->amount_rial,
            'bank' => $payment->cheque_bank,
            'number' => $payment->cheque_number,
            'due_date' => $due?->toDateString(),
            /*
             | روزهای مانده، علامت‌دار: منفی یعنی از سررسید گذشته.
             |
             | سرور حسابش می‌کند و نه مرورگر: ساعت دستگاه کاربر ممکن است
             | چند روز عقب باشد و «۲ روز مانده» را به «گذشته» تبدیل کند.
             */
            'days_left' => $due === null ? null : $today->diffInDays($due, false),
            'status' => $status?->value,
            'status_label' => $status?->label(),
            // «باز» یعنی هنوز نقد نشده و کاری در انتظارش است.
            'is_open' => $status?->isUncleared() === true,
        ];
    }
}

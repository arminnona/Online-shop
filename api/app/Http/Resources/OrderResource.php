<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Identity\Permissions;
use App\Domain\Loyalty\ChequeExposure;
use App\Domain\Ordering\ChequeTerms;
use App\Domain\Ordering\ReturnRefund;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Models\CreditEntry;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\OrderLineShare;
use App\Models\OrderRefund;
use App\Models\OrderStageChange;
use App\Models\Payment;
use App\Models\User;
use App\Support\PaymentInfo;
use App\Support\Settings;
use Carbon\CarbonImmutable;

/**
 * سفارش در دو شکل: خلاصه برای فهرست، کامل برای صفحه سفارش.
 *
 * بر پایه `JsonResource` نیست و دو متد ایستا دارد، چون دو شکل واقعاً
 * دو شکل‌اند: فهرست سفارش‌ها نباید ردیف‌ها و تخصیص‌ها و خط زمانی را
 * بکشد، و صفحه سفارش بدون آن‌ها بی‌معنی است. یک `toArray` با پرچم
 * «کامل یا خلاصه» همان دو شکل را با یک شرط تو‌در‌تو پنهان می‌کرد.
 *
 * **برچسب معوق اینجا حساب می‌شود و ذخیره نشده**: قاعده‌اش روی مدل است
 * (`Order::isOverdue`).
 *
 * @see docs/SPEC.md بخش ۱۳ و ۱۴
 */
final class OrderResource
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Order $order): array
    {
        // `payments` هم لازم است چون برچسب «چک نقد نشده» رویش حساب
        // می‌شود. فهرست سفارش‌ها خودش یکجا بارش می‌کند، پس اینجا
        // بی‌هزینه است.
        $order->loadMissing(['customer.user', 'group', 'payments']);

        return [
            'id' => $order->id,
            'number' => $order->number,
            'stage' => $order->stage->value,
            'stage_label' => $order->stage->label(),

            'customer_name' => $order->customer->user->displayName(),
            'customer_mobile' => $order->customer->user->mobile,
            'group_name' => $order->group->name,

            'items_gross_rial' => $order->items_gross_rial,
            'shipping_rial' => $order->shipping_rial,
            'total_rial' => $order->total_rial,
            'paid_rial' => $order->paid_rial,
            'outstanding_rial' => $order->outstandingRial(),

            'placed_at' => $order->placed_at->toIso8601String(),
            'payment_due_at' => $order->payment_due_at?->toIso8601String(),

            'is_overdue' => $order->isOverdue(),
            'has_uncleared_cheque' => $order->hasUnclearedCheque(),

            // سطل مشتق «در انتظار تسویه چک»؛ مرحله و ستون کانبان نیست.
            'awaiting_cheque_settlement' => $order->isAwaitingChequeSettlement(),

            // سفارش چکی: سهم چکی، مدت چک و مصرف فعلیِ سقف (۰ برای نقدی/لغوشده)
            'payment_mode' => $order->payment_mode->value,
            'cheque_portion_rial' => $order->cheque_portion_rial,
            'cash_portion_rial' => $order->cashPortionRial(),
            'cheque_only' => $order->isChequeOnly(),
            'cheque_max_days' => $order->cheque_max_days,
            // تاریخ تسویه (رأس چک‌ها)؛ خالی برای سفارش‌های پیش از رأس
            'cheque_term_days' => $order->cheque_term_days,
            'cheque_exposure_rial' => app(ChequeExposure::class)->forOrder($order),

            // کانبان با همین دکمه‌ها را می‌سازد، نه با فهرست دستی —
            // همان دلیلی که `full()` این فیلد را دارد.
            'next_stages' => self::nextStages($order),
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private static function nextStages(Order $order): array
    {
        return array_map(
            fn ($stage): array => [
                'value' => $stage->value,
                'label' => $stage->label(),
                'permission' => $stage->permissionToEnter(),
            ],
            $order->stage->nextStages(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public static function full(Order $order, bool $forAccount = false): array
    {
        // دفتر مالکیت (تخصیص‌ها و سهم مالک‌ها، با بهای تمام‌شده و سود) فقط
        // برای کسی که ownership.view دارد؛ مشتری هیچ‌وقت نمی‌بیند.
        $withOwnership = (bool) request()->user()?->can(Permissions::OWNERSHIP_VIEW);

        $order->loadMissing([
            'customer.user',
            'group',
            'lines.shares',
            ...($withOwnership ? ['lines.allocations.owner', 'lines.ownerShares.owner'] : []),
            'payments.document',
            'payments.chequeEvents.user',
            'stageChanges.user',
            'creditEntries',
        ]);

        return [
            ...self::summary($order),

            'items_net_rial' => $order->items_net_rial,
            'vat_rial' => $order->vat_rial,
            'vat_rate_bp' => $order->vat_rate_bp,
            'credit_used_rial' => $order->credit_used_rial,
            // سود و اعتبار تا پرداخت کامل به‌حساب نمی‌آیند؛ تا آن موقع ۰.
            'earnings_recognized' => $order->earningsRecognized(),
            'earned_credit_rial' => $order->earningsRecognized() ? $order->earned_credit_rial : 0,

            'customer_note' => $order->customer_note,
            // ثبت‌شده توسط کارمند به‌جای مشتری، و هشدارهای عبور از حد استاندارد چک
            'placed_by_name' => $order->placed_by_user_id === null
                ? null
                : User::query()->find($order->placed_by_user_id)?->displayName(),
            'beyond_standard' => $order->beyond_standard,
            'beyond_notes' => $order->beyond_notes ?? [],
            'cancel_reason' => $order->cancel_reason,
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),

            'ship_to' => [
                'name' => $order->ship_to_name,
                'province' => $order->ship_to_province,
                'city' => $order->ship_to_city,
                'address' => $order->ship_to_address,
                'postal_code' => $order->ship_to_postal_code,
                'phone' => $order->ship_to_phone,
            ],

            // مرحله‌هایی که از اینجا می‌شود رفت — پنل با همین دکمه‌ها را
            // می‌سازد، نه با فهرست دستی.
            'next_stages' => self::nextStages($order),

            // شماره کارت، گیرنده چک و توضیح هر روش پرداخت
            // روش‌ها بر پایه گروه سفارش: چک برای گروه بی‌چک نیست.
            // سفارش چکیِ فقط‌چک: فقط چک (مگر چکش برگشته باشد).
            'allowed_methods' => PaymentInfo::allowedMethods($order->group, $order->isChequeOrder(), $order->acceptsNonChequePayments()),
            'payment_info' => ['methods' => PaymentInfo::all(null, $order->group, $order->isChequeOrder(), $order->acceptsNonChequePayments())],

            // دو سمت پرداخت: مبلغ باقی‌مانده برای ثبت (با احتساب در انتظار
            // و تأییدشده) و آنچه تا الان تأیید شده. حسابدار از اینجا می‌بیند
            // کدام سمت کم است. برای سفارش نقدی فقط سمت نقدی معنا دارد.
            'cheque_due_rial' => $order->chequeDueRial(),
            // اگر چکی رد شده و باید جایش چک تازه آمد: باقی‌مانده و دیرترین تاریخ
            'cheque_window' => self::chequeWindow($order),
            'cash_due_rial' => $order->cashDueRial(),
            // قاعده‌های فرم چند چکی (صفر = بی‌محدودیت)؛ همان‌های صفحهٔ پرداخت.
            'cheque_rules' => $order->isChequeOrder() ? [
                'max_count' => app(Settings::class)->int('cheque.max_count'),
                'min_amount_rial' => app(Settings::class)->int('cheque.min_amount_rial'),
            ] : null,
            'cheque_approved_rial' => $order->approvedRial(true),
            'cash_approved_rial' => $order->approvedRial(false),

            'lines' => $order->lines->map(fn (OrderLine $line): array => self::line($line, $withOwnership, $order->earningsRecognized()))->all(),
            'payments' => $order->payments->map(fn (Payment $p): array => self::payment($p, $forAccount))->all(),
            'timeline' => $order->stageChanges->map(
                fn (OrderStageChange $change): array => self::stageChange($change)
            )->all(),
            // استرداد پول مرجوعی (`ReturnRefund`): طلب مشتری، کسر اعتبار خرج‌شده و
            // استردادهای ثبت‌شده؛ مرجوعی نباشد، null.
            'refund' => self::refund($order),
            'credit_entries' => $order->creditEntries->map(fn (CreditEntry $entry): array => [
                'id' => $entry->id,
                'amount_rial' => $entry->amount_rial,
                'status' => $entry->status->value,
                'status_label' => $entry->status->label(),
                'source' => $entry->source->value,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function refund(Order $order): ?array
    {
        $summary = ReturnRefund::summary($order);

        if ($summary['returned_rial'] === 0) {
            return null;
        }

        return [
            ...$summary,
            'refunds' => OrderRefund::query()
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->get()
                ->map(fn (OrderRefund $refund): array => [
                    'id' => $refund->id,
                    'amount_rial' => $refund->amount_rial,
                    'method' => $refund->method,
                    'method_label' => $refund->methodLabel(),
                    'reference' => $refund->reference,
                    'note' => $refund->note,
                    'created_at' => $refund->created_at->toIso8601String(),
                ])
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(OrderLine $line, bool $withOwnership, bool $recognized): array
    {
        $data = [
            'id' => $line->id,
            'item_type' => $line->item_type,
            'item_id' => $line->item_id,
            'item_name' => $line->item_name,
            'item_sku' => $line->item_sku,
            'qty' => $line->qty,
            'returned_qty' => $line->returned_qty,
            'base_qty' => $line->base_qty,
            'unit_name' => $line->unit_name,

            // قیمت هر واحد انتخابی، همان عددی که مشتری دید
            'unit_price_rial' => $line->unitPriceForUnitRial(),
            'compare_at_rial' => $line->compare_at_rial,
            'price_source' => $line->price_source->value,
            'price_source_label' => $line->price_source->label(),
            'price_type' => $line->price_type->value,
            'cheque_days' => $line->cheque_days,
            'cheque_percent' => $line->cheque_percent,

            'gross_rial' => $line->gross_rial,
            'net_rial' => $line->net_rial,
            'vat_rial' => $line->vat_rial,
            // تا پرداخت کامل سفارش، اعتباری کسب نشده؛ عدد، موقتی است.
            'earned_credit_rial' => $recognized ? $line->earned_credit_rial : 0,

            // سهم اجزا: برای پکیج چند ردیف، برای محصول یک ردیف
            'shares' => $line->shares->map(fn (OrderLineShare $share): array => [
                'product_id' => $share->product_id,
                'product_name' => $share->product_name,
                'qty' => $share->qty,
                'gross_rial' => $share->gross_rial,
                'net_rial' => $share->net_rial,
                'vat_rial' => $share->vat_rial,
                'is_tax_exempt' => $share->is_tax_exempt,
            ])->all(),

        ];

        if (! $withOwnership) {
            return $data;
        }

        return [
            ...$data,
            // عدد موقتیِ اعتبار تا پرداخت کامل (فقط کارمند)
            'provisional_earned_credit_rial' => $line->earned_credit_rial,

            // دفتر مالکیت این ردیف
            'allocations' => $line->allocations->map(fn (OrderAllocation $a): array => [
                'id' => $a->id,
                'owner_id' => $a->owner_id,
                'owner_name' => $a->owner->name,
                'stock_lot_id' => $a->stock_lot_id,
                'qty' => $a->qty,
                'unit_cost_rial' => $a->unit_cost_rial,
                'net_share_rial' => $a->net_share_rial,
                'profit_rial' => $a->profit_rial,
                'commission_rial' => $a->commission_rial,
            ])->all(),

            'owner_shares' => $line->ownerShares->map(fn ($share): array => [
                'owner_id' => $share->owner_id,
                'owner_name' => $share->owner->name,
                'owner_type' => $share->owner_type->value,
                'qty' => $share->qty,
                'profit_rial' => $share->profit_rial,
                'commission_paid_rial' => $share->commission_paid_rial,
                'commission_share_rial' => $share->commission_share_rial,
                'credit_cost_rial' => $share->credit_cost_rial,
                'final_profit_rial' => $share->final_profit_rial,
            ])->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function payment(Payment $payment, bool $forAccount = false): array
    {
        return [
            'id' => $payment->id,
            'method' => $payment->method->value,
            'method_label' => $payment->method->label(),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'amount_rial' => $payment->amount_rial,
            'paid_at' => $payment->paid_at?->toIso8601String(),
            'reference' => $payment->reference,
            'card_last4' => $payment->card_last4,

            // فیش روی دیسک خصوصی است؛ فقط آدرس دانلود احراز‌شده داده می‌شود.
            'document_url' => app(PaymentDocument::class)->url($payment, $forAccount),
            'document_thumb_url' => app(PaymentDocument::class)->url($payment, $forAccount, true),

            'cheque' => $payment->method->value === 'cheque' ? [
                'number' => $payment->cheque_number,
                'sayad_id' => $payment->cheque_sayad_id,
                'bank' => $payment->cheque_bank,
                'due_date' => $payment->cheque_due_date?->toDateString(),
                'status' => $payment->cheque_status?->value,
                'status_label' => $payment->cheque_status?->label(),
                'bounced_at' => $payment->bounced_at?->toIso8601String(),
                'review' => ChequeReviewPayload::for($payment, $forAccount, request()->user()),
            ] : null,

            'reject_reason' => $payment->reject_reason,
            'reviewed_at' => $payment->reviewed_at?->toIso8601String(),
            'note' => $payment->note,
        ];
    }

    /**
     * پنجره‌ی چک بعدی برای سفارشِ رأس‌دار که هنوز سهم چکی‌اش کامل نیست.
     *
     * @return array{remaining_rial: int, latest_date: string}|null
     */
    private static function chequeWindow(Order $order): ?array
    {
        if ($order->cheque_term_days === null || ! $order->isChequeOrder() || $order->stage->isFinal()) {
            return null;
        }

        $placed = CarbonImmutable::parse($order->placed_at)->startOfDay();
        $cheques = $order->payments
            ->filter(fn (Payment $p): bool => $p->method === PaymentMethod::Cheque && $p->status !== PaymentStatus::Rejected)
            ->map(fn (Payment $p): array => [
                'amount' => $p->amount_rial,
                'day' => max(0, (int) $placed->diffInDays(CarbonImmutable::parse((string) $p->cheque_due_date?->toDateString())->startOfDay(), false)),
            ])
            ->values()
            ->all();

        $window = ChequeTerms::nextWindow($order->cheque_portion_rial, $order->cheque_term_days, $cheques, (int) $order->cheque_max_days);

        if ($window === null) {
            return null;
        }

        return [
            'remaining_rial' => $window['remaining'],
            'latest_date' => $placed->addDays(max(0, $window['latest_day']))->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function stageChange(OrderStageChange $change): array
    {
        return [
            'id' => $change->id,
            'from_stage' => $change->from_stage?->value,
            'from_label' => $change->from_stage?->label(),
            'to_stage' => $change->to_stage->value,
            'to_label' => $change->to_stage->label(),
            'note' => $change->note,
            // کاربر خالی یعنی خود سامانه.
            'user_name' => $change->user?->displayName(),
            'created_at' => $change->created_at->toIso8601String(),
        ];
    }
}

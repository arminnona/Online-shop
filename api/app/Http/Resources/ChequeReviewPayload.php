<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\ChequeStep;
use App\Domain\Payments\PaymentStatus;
use App\Models\Payment;
use App\Models\PaymentChequeEvent;
use App\Models\User;

/**
 * مرحله‌ی یک چک و خط زمانی تصمیم‌ها، برای پنل ادمین و حساب مشتری.
 *
 * «مرحله‌ی نمایشی» (`stage`) مراحل بررسی و وضعیت بانکی را یک خط می‌کند:
 *
 *   submitted → terms_approved → sayad_verified → received → deposited → cleared
 *                                                                     ↘ bounced
 *   (و rejected، از هر جا)
 *
 * چکِ پیش از مراحل (`cheque_step` خالی) مستقیم از وضعیت بانکی شروع می‌شود.
 *
 * مشتری نام کارمندها را نمی‌بیند؛ فقط مرحله و زمان.
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class ChequeReviewPayload
{
    /** @var list<string> */
    public const STAGES = ['submitted', 'terms_approved', 'sayad_verified', 'received', 'deposited', 'cleared'];

    /**
     * @return array<string, mixed>
     */
    public static function for(Payment $payment, bool $forAccount, ?User $viewer = null): array
    {
        $step = $payment->cheque_step;
        $next = $payment->status === PaymentStatus::Rejected ? null : $step?->next();

        $events = $payment->relationLoaded('chequeEvents')
            ? $payment->chequeEvents
            : $payment->chequeEvents()->with('user')->get();

        return [
            'stage' => self::stage($payment),
            'stage_label' => self::stageLabel($payment),
            'step' => $step?->value,
            'next_step' => $next?->value,
            'next_step_label' => $next?->actionLabel(),
            // کارمند این مرحله را می‌تواند تأیید کند؟ (صیادی دسترسی جدا دارد)
            'can_review' => ! $forAccount && $next !== null && $viewer?->can($next->permission()) === true,
            'events' => $events->map(fn (PaymentChequeEvent $event): array => [
                'id' => $event->id,
                'action' => $event->action,
                'step' => $event->step->value,
                'step_label' => match ($event->action) {
                    'reject' => 'رد در مرحله‌ی «'.$event->step->actionLabel().'»',
                    'submit' => 'چک ثبت شد',
                    default => $event->step->label(),
                },
                'user_name' => $forAccount ? null : $event->user?->displayName(),
                'note' => $event->note,
                'at' => $event->created_at->toIso8601String(),
            ])->values()->all(),
        ];
    }

    public static function stage(Payment $payment): string
    {
        if ($payment->cheque_status === ChequeStatus::Bounced) {
            return 'bounced';
        }

        if ($payment->status === PaymentStatus::Rejected) {
            return 'rejected';
        }

        if ($payment->cheque_step !== null && $payment->cheque_step !== ChequeStep::Received) {
            return $payment->cheque_step->value;
        }

        return match ($payment->cheque_status) {
            ChequeStatus::Deposited => 'deposited',
            ChequeStatus::Cleared => 'cleared',
            default => 'received',
        };
    }

    public static function stageLabel(Payment $payment): string
    {
        return match (self::stage($payment)) {
            'submitted' => 'در انتظار تأیید مبلغ و تاریخ',
            'terms_approved' => 'در انتظار تأیید صیادی',
            'sayad_verified' => 'در انتظار دریافت اصل چک',
            'received' => 'اصل چک دریافت شد',
            'deposited' => 'به بانک رفته',
            'cleared' => 'پاس شد',
            'bounced' => 'برگشتی',
            default => 'رد شد',
        };
    }
}

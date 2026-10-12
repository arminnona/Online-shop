<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Bot;

use App\Models\Payment;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * اعلان به مدیر، در صف.
 *
 * ثبت فیش و تیکت نباید منتظر تلگرام بماند یا با قطع بودنش خطا بدهد؛
 * پس اعلان در صف می‌رود و سه بار تلاش می‌شود.
 *
 * برای فیش، چند ثانیه تأخیر می‌گذاریم: عکس فیش بعد از ساخته شدن
 * پرداخت ضمیمه می‌شود و اعلان بی‌عکس بی‌فایده است.
 */
final class NotifyAdminJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    /**
     * @param  'payment'|'ticket'  $kind
     */
    public function __construct(public readonly string $kind, public readonly int $id) {}

    public function handle(BotNotifier $notifier): void
    {
        if (! $notifier->isConfigured()) {
            return;
        }

        match ($this->kind) {
            'payment' => ($payment = Payment::query()->find($this->id)) !== null
                ? $notifier->payment($payment)
                : null,
            'ticket' => ($message = TicketMessage::query()->with('ticket')->find($this->id)) !== null
                ? $notifier->ticketMessage($message)
                : null,
        };
    }
}

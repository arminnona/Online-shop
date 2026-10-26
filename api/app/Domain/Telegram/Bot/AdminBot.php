<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Bot;

use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Domain\Support\TicketDesk;
use App\Domain\Support\TicketStatus;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramException;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Fa;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * بات مدیریت: گزارش، تأیید فیش، وضعیت چک و پاسخ به تیکت، از تلگرام.
 *
 * **فقط یک نفر** — چتی که در `TELEGRAM_ADMIN_CHAT_ID` است. هر چت دیگر
 * بی‌پاسخ می‌ماند (حتی «شما مجاز نیستید» هم نمی‌گوید، تا وجود بات
 * مالی لو نرود). تنها استثنا: وقتی هنوز شناسه‌ای تنظیم نشده، بات شناسه
 * چت فرستنده را نشان می‌دهد تا بتوان آن را در `.env` گذاشت.
 *
 * هر کار مالی از **همان کلاس‌های دامنه** پنل ادمین رد می‌شود
 * (`ReviewPayment`، `UpdateChequeStatus`، `TicketDesk`)؛ بات قاعده‌ای از
 * خودش ندارد، پس آنچه پنل رد می‌کند اینجا هم رد می‌شود.
 *
 * دکمه‌های برگشت‌ناپذیر (تأیید فیش، پاس شدن و برگشت چک) یک مرحله
 * «مطمئنید؟» دارند؛ داده دکمه `کد:شناسه` است و نسخه تأیید نهایی `کد!:شناسه`.
 *
 * @phpstan-import-type Card from BotViews
 */
class AdminBot
{
    private const STATE_KEY = 'tgbot:state';

    private const STATE_TTL_MINUTES = 30;

    public function __construct(
        private readonly TelegramClient $client,
        private readonly BotViews $views,
        private readonly BotNotifier $notifier,
        private readonly ReviewPayment $review,
        private readonly UpdateChequeStatus $updateCheque,
        private readonly TicketDesk $tickets,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(array $update): void
    {
        try {
            if (isset($update['callback_query']) && is_array($update['callback_query'])) {
                $this->callback($update['callback_query']);
            } elseif (isset($update['message']) && is_array($update['message'])) {
                $this->message($update['message']);
            }
        } catch (TelegramException $e) {
            Log::warning('telegram bot update failed', ['error' => $e->getMessage()]);
        }
    }

    /* ─── پیام متنی ─────────────────────────────────────────────── */

    /**
     * @param  array<string, mixed>  $message
     */
    private function message(array $message): void
    {
        $chatId = (string) ($message['chat']['id'] ?? '');

        if (! $this->authorize($chatId, 'private' === ($message['chat']['type'] ?? ''))) {
            return;
        }

        $text = trim((string) ($message['text'] ?? ''));

        if ($text === '') {
            $this->client->sendTo($chatId, 'فعلاً فقط متن را می‌فهمم. /menu');

            return;
        }

        if ($text === '/cancel') {
            Cache::forget(self::STATE_KEY);
            $this->client->sendTo($chatId, 'لغو شد.', $this->views->menu());

            return;
        }

        if (str_starts_with($text, '/')) {
            Cache::forget(self::STATE_KEY);
            $this->command($chatId, strtolower(explode('@', explode(' ', $text)[0])[0]));

            return;
        }

        $state = Cache::get(self::STATE_KEY);

        if (is_array($state)) {
            $this->applyState($chatId, $state, $text);

            return;
        }

        $this->client->sendTo($chatId, 'یکی از گزینه‌ها را بزنید:', $this->views->menu());
    }

    private function command(string $chatId, string $command): void
    {
        match ($command) {
            '/today' => $this->client->sendTo($chatId, $this->views->today(), $this->views->menu()),
            '/payments', '/pay' => $this->pendingPayments($chatId),
            '/cheques' => $this->cheques($chatId),
            '/tickets' => $this->openTickets($chatId),
            '/orders' => $this->client->sendTo($chatId, $this->views->orders(), $this->views->menu()),
            '/stock' => $this->client->sendTo($chatId, $this->views->stock(), $this->views->menu()),
            default => $this->client->sendTo(
                $chatId,
                "سلام! من بات مدیریت فروشگاه هستم.\n\n/today امروز\n/payments فیش‌ها\n/cheques چک‌ها\n/tickets تیکت‌ها\n/orders سفارش‌ها\n/stock موجودی",
                $this->views->menu(),
            ),
        };
    }

    /**
     * متن ساده‌ای که منتظرش بودیم: پاسخ تیکت یا دلیل رد فیش.
     *
     * @param  array<string, mixed>  $state
     */
    private function applyState(string $chatId, array $state, string $text): void
    {
        Cache::forget(self::STATE_KEY);

        $id = (int) ($state['id'] ?? 0);

        try {
            if (($state['type'] ?? '') === 'reply') {
                $ticket = Ticket::query()->findOrFail($id);
                $this->tickets->reply($ticket, TicketMessage::AUTHOR_STAFF, $text, $this->actor()?->id, null, 'telegram');
                $this->client->sendTo($chatId, '✅ پاسخ برای مشتری ثبت شد (تیکت #'.Fa::digits($id).').', $this->views->menu());
            } elseif (($state['type'] ?? '') === 'reject') {
                $payment = Payment::query()->findOrFail($id);
                $this->review->reject($payment, $text, $this->actor()?->id);
                $this->client->sendTo($chatId, '❌ پرداخت #'.Fa::digits($id).' رد شد.', $this->views->menu());
            }
        } catch (ApiException $e) {
            $this->client->sendTo($chatId, '⚠️ '.$e->getMessage());
        }
    }

    /* ─── دکمه‌ها ───────────────────────────────────────────────── */

    /**
     * @param  array<string, mixed>  $callback
     */
    private function callback(array $callback): void
    {
        $callbackId = (string) ($callback['id'] ?? '');
        $chatId = (string) ($callback['message']['chat']['id'] ?? '');

        if (! $this->authorize($chatId, true)) {
            return;
        }

        $data = (string) ($callback['data'] ?? '');
        $messageId = (int) ($callback['message']['message_id'] ?? 0);
        [$code, $id] = array_pad(explode(':', $data, 2), 2, '');

        try {
            match ($code) {
                'm' => $this->menu($chatId, $id),
                'pa', 'cc', 'cb' => $this->confirm($chatId, $messageId, $callbackId, $code, (int) $id),
                'pa!' => $this->approvePayment($chatId, $messageId, (int) $id),
                'pr' => $this->askState($chatId, 'reject', (int) $id, 'دلیل رد پرداخت #'.Fa::digits((int) $id).' را بنویسید (لغو: /cancel):'),
                'cd' => $this->deposit($chatId, $messageId, (int) $id),
                'cc!' => $this->clearCheque($chatId, $messageId, (int) $id),
                'cb!' => $this->bounceCheque($chatId, $messageId, (int) $id),
                'tr' => $this->askState($chatId, 'reply', (int) $id, 'پاسخ تیکت #'.Fa::digits((int) $id).' را بنویسید (لغو: /cancel):'),
                'tc' => $this->closeTicket($chatId, $messageId, (int) $id),
                'tv' => $this->client->sendTo($chatId, $this->views->conversation(Ticket::query()->findOrFail((int) $id))),
                'n' => $this->restore($chatId, $messageId, $id),
                default => null,
            };
        } catch (ApiException $e) {
            $this->client->sendTo($chatId, '⚠️ '.$e->getMessage());
        }

        $this->client->answerCallbackQuery($callbackId);
    }

    private function menu(string $chatId, string $which): void
    {
        match ($which) {
            'today' => $this->client->sendTo($chatId, $this->views->today(), $this->views->menu()),
            'pay' => $this->pendingPayments($chatId),
            'chq' => $this->cheques($chatId),
            'tkt' => $this->openTickets($chatId),
            'ord' => $this->client->sendTo($chatId, $this->views->orders(), $this->views->menu()),
            'stk' => $this->client->sendTo($chatId, $this->views->stock(), $this->views->menu()),
            default => null,
        };
    }

    private function pendingPayments(string $chatId): void
    {
        $query = Payment::query()->where('status', PaymentStatus::Pending);
        $total = (clone $query)->count();

        if ($total === 0) {
            $this->client->sendTo($chatId, '✅ فیش یا چک در انتظار تأیید نداریم.', $this->views->menu());

            return;
        }

        foreach ($query->orderBy('id')->limit(5)->get() as $payment) {
            $this->notifier->sendCard($chatId, $this->views->payment($payment));
        }

        if ($total > 5) {
            $this->client->sendTo($chatId, 'و '.Fa::digits($total - 5).' مورد دیگر؛ بعد از رسیدگی دوباره /payments بزنید.');
        }
    }

    private function cheques(string $chatId): void
    {
        $this->client->sendTo($chatId, $this->views->chequeSummary());

        foreach ($this->notifier->dueCheques(limit: 8, withinDays: 7) as $cheque) {
            $this->notifier->sendCard($chatId, $this->views->cheque($cheque));
        }
    }

    private function openTickets(string $chatId): void
    {
        $query = Ticket::query()->where('status', TicketStatus::AwaitingStaff);
        $total = (clone $query)->count();

        if ($total === 0) {
            $this->client->sendTo($chatId, '✅ تیکت بی‌پاسخ نداریم.', $this->views->menu());

            return;
        }

        foreach ($query->orderBy('last_message_at')->limit(5)->get() as $ticket) {
            $this->notifier->sendCard($chatId, $this->views->ticket($ticket));
        }

        if ($total > 5) {
            $this->client->sendTo($chatId, 'و '.Fa::digits($total - 5).' تیکت دیگر.');
        }
    }

    /* ─── کارهای برگشت‌ناپذیر ────────────────────────────────────── */

    /** دکمه‌های همین پیام را به «مطمئنید؟» عوض می‌کند. */
    private function confirm(string $chatId, int $messageId, string $callbackId, string $code, int $id): void
    {
        $label = match ($code) {
            'pa' => '✅ بله، پرداخت را تأیید کن',
            'cc' => '✅ بله، چک پاس شده',
            default => '❌ بله، چک برگشت خورده',
        };

        $this->client->editKeyboard($chatId, $messageId, [[
            ['text' => $label, 'callback_data' => $code.'!:'.$id],
            ['text' => 'انصراف', 'callback_data' => 'n:'.$code.$id],
        ]]);
    }

    /** انصراف: دکمه‌های اصلی کارت برمی‌گردند. */
    private function restore(string $chatId, int $messageId, string $what): void
    {
        $code = substr($what, 0, 2);
        $payment = Payment::query()->find((int) substr($what, 2));

        if ($payment === null) {
            return;
        }

        $keyboard = $code === 'pa' ? $this->views->paymentKeyboard($payment) : $this->views->chequeKeyboard($payment);

        $this->client->editKeyboard($chatId, $messageId, $keyboard);
    }

    private function approvePayment(string $chatId, int $messageId, int $id): void
    {
        $payment = $this->review->approve(Payment::query()->findOrFail($id), $this->actor()?->id);
        $outstanding = $payment->order->fresh()?->outstandingRial() ?? 0;

        $this->finish($chatId, $messageId, '✅ تأیید شد. مانده بدهی سفارش: '.Fa::toman($outstanding));
    }

    private function deposit(string $chatId, int $messageId, int $id): void
    {
        $payment = ($this->updateCheque)(Payment::query()->findOrFail($id), ChequeStatus::Deposited, $this->actor()?->id);

        $this->client->editKeyboard($chatId, $messageId, $this->views->chequeKeyboard($payment));
        $this->client->sendTo($chatId, '🏦 چک #'.Fa::digits($id).' به بانک رفت.');
    }

    private function clearCheque(string $chatId, int $messageId, int $id): void
    {
        $payment = Payment::query()->findOrFail($id);

        // «پاس شد» از بانک رفتن می‌گذرد؛ وضعیت دریافت‌شده مستقیم پاس نمی‌شود.
        if ($payment->cheque_status === ChequeStatus::Received) {
            $payment = ($this->updateCheque)($payment, ChequeStatus::Deposited, $this->actor()?->id);
        }

        $payment = ($this->updateCheque)($payment, ChequeStatus::Cleared, $this->actor()?->id);

        // آخرین چکِ پاس‌شده، سفارش تحویل‌شده را خودکار می‌بندد.
        $closed = $payment->order()->first()?->stage === OrderStage::Closed;

        $this->finish($chatId, $messageId, $closed ? '✅ چک پاس شد و سفارش بسته شد.' : '✅ چک پاس شد.');
    }

    private function bounceCheque(string $chatId, int $messageId, int $id): void
    {
        ($this->updateCheque)(Payment::query()->findOrFail($id), ChequeStatus::Bounced, $this->actor()?->id);

        $this->finish($chatId, $messageId, '❌ برگشت خورد. سفارش دوباره بدهکار شد و جریمه امتیاز از امروز شروع می‌شود.');
    }

    private function closeTicket(string $chatId, int $messageId, int $id): void
    {
        $this->tickets->close(Ticket::query()->findOrFail($id), $this->actor()?->id, 'telegram');

        $this->finish($chatId, $messageId, '✖ تیکت بسته شد.');
    }

    /** کارت را با نتیجه کار به‌روز می‌کند و دکمه‌هایش را برمی‌دارد. */
    private function finish(string $chatId, int $messageId, string $result): void
    {
        $this->client->editKeyboard($chatId, $messageId, []);
        $this->client->sendTo($chatId, $result);
    }

    private function askState(string $chatId, string $type, int $id, string $prompt): void
    {
        Cache::put(self::STATE_KEY, ['type' => $type, 'id' => $id], now()->addMinutes(self::STATE_TTL_MINUTES));

        $this->client->sendTo($chatId, $prompt);
    }

    /* ─── دسترسی ───────────────────────────────────────────────── */

    private function authorize(string $chatId, bool $isPrivate): bool
    {
        $admin = $this->notifier->chatId();

        if ($admin === '') {
            // هنوز مدیری ثبت نشده: فقط شناسه را نشان بده تا در .env گذاشته شود.
            if ($isPrivate && $chatId !== '') {
                $this->client->sendTo(
                    $chatId,
                    "برای فعال شدن بات مدیریت، این خط را در فایل .env بگذارید و سرویس را دوباره راه بیندازید:\n\nTELEGRAM_ADMIN_CHAT_ID=".$chatId,
                );
            }

            return false;
        }

        return $isPrivate && $chatId === $admin;
    }

    /** کاربری که کارها به نام او ثبت می‌شود: اولین مدیر کل. */
    private function actor(): ?User
    {
        return Cache::remember('tgbot:actor', 3600, fn () => User::query()->role(Roles::SUPER_ADMIN)->orderBy('id')->first());
    }
}

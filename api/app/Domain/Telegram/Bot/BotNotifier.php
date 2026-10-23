<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Bot;

use App\Domain\Payments\PaymentStatus;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramException;
use App\Models\Payment;
use App\Models\TicketMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

/**
 * اعلان‌های خودکار به مدیر: فیش تازه، پیام تازه تیکت، و خلاصه صبح چک‌ها.
 *
 * فقط به چت ادمین می‌فرستد؛ بدون `TELEGRAM_ADMIN_CHAT_ID` هیچ کاری نمی‌کند.
 *
 * @phpstan-import-type Card from BotViews
 */
class BotNotifier
{
    /** عنوان عکس در تلگرام ۱۰۲۴ نویسه است. */
    private const CAPTION_LIMIT = 1024;

    public function __construct(
        private readonly TelegramClient $client,
        private readonly BotViews $views,
    ) {}

    public function chatId(): string
    {
        return (string) config('services.telegram.admin_chat_id');
    }

    public function isConfigured(): bool
    {
        return $this->client->hasToken() && $this->chatId() !== '';
    }

    public function payment(Payment $payment): void
    {
        // تا این لحظه کسی از پنل تصمیم گرفته باشد، دیگر اعلان لازم نیست.
        if (! $this->isConfigured() || $payment->status !== PaymentStatus::Pending) {
            return;
        }

        $this->sendCard($this->chatId(), $this->views->payment($payment));
    }

    public function ticketMessage(TicketMessage $message): void
    {
        if (! $this->isConfigured() || ! $message->fromCustomer()) {
            return;
        }

        $this->sendCard($this->chatId(), $this->views->ticket($message->ticket, $message));
    }

    /**
     * خلاصه صبح: چک‌های معوق، امروز و فردا. اگر هیچ‌کدام نیست، ساکت می‌ماند.
     */
    public function chequeDigest(): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        $cheques = $this->dueCheques(limit: 10);

        if ($cheques->isEmpty()) {
            return false;
        }

        $this->client->sendTo($this->chatId(), $this->views->chequeSummary());

        foreach ($cheques as $cheque) {
            $this->sendCard($this->chatId(), $this->views->cheque($cheque));
        }

        return true;
    }

    /**
     * چک‌های معوق تا فردا، قدیمی‌ترین سررسید اول.
     *
     * @return Collection<int, Payment>
     */
    public function dueCheques(int $limit, int $withinDays = 1): Collection
    {
        return $this->views->unclearedCheques()
            ->whereDate('cheque_due_date', '<=', CarbonImmutable::now('Asia/Tehran')->addDays($withinDays)->toDateString())
            ->orderBy('cheque_due_date')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  Card  $card
     * @return int message_id
     */
    public function sendCard(string $chatId, array $card): int
    {
        if ($card['photo'] !== null) {
            try {
                return $this->client->sendPhotoTo(
                    $chatId,
                    $card['photo'],
                    mb_substr($card['text'], 0, self::CAPTION_LIMIT),
                    $card['keyboard'],
                );
            } catch (TelegramException $e) {
                // عکس نرسید (مثلاً تلگرام لینک موقت را باز نکرد): خبر فیش یا تیکت
                // نباید گم شود؛ همان متن و دکمه‌ها بدون عکس.
                Log::warning('telegram card photo failed, sending text', ['error' => $e->getMessage()]);

                return $this->client->sendTo(
                    $chatId,
                    $card['text']."\n\n🖼 عکس به تلگرام نرسید؛ در پنل مدیریت ببینید.",
                    $card['keyboard'],
                );
            }
        }

        return $this->client->sendTo($chatId, $card['text'], $card['keyboard']);
    }
}

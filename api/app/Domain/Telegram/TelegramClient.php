<?php

declare(strict_types=1);

namespace App\Domain\Telegram;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * تماس‌های Bot API تلگرام که کانال فروشگاه لازم دارد.
 *
 * فقط همین چند متد: ارسال متن یا عکس، ویرایش کپشن یا متن، و حذف.
 * هر خطای تلگرام `TelegramException` می‌شود تا فراخوان بتواند «پیام
 * بی‌تغییر» و «پیام نیست» را از خطای واقعی جدا کند.
 *
 * @see https://core.telegram.org/bots/api
 */
class TelegramClient
{
    public function isConfigured(): bool
    {
        return $this->token() !== '' && $this->channel() !== '';
    }

    /**
     * @param  array<string, mixed>  $keyboard  reply_markup
     * @return int message_id
     */
    public function sendMessage(string $html, array $keyboard): int
    {
        $result = $this->call('sendMessage', [
            'chat_id' => $this->channel(),
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => json_encode(['is_disabled' => true]),
            'reply_markup' => json_encode($keyboard),
        ]);

        return (int) $result['message_id'];
    }

    /**
     * عکس از فایل محلی بارگذاری می‌شود و نه از URL: آدرس عمومی سایت در
     * محیط توسعه برای سرورهای تلگرام در دسترس نیست.
     *
     * @param  array<string, mixed>  $keyboard
     * @return int message_id
     */
    public function sendPhoto(string $localPath, string $captionHtml, array $keyboard): int
    {
        $result = $this->call('sendPhoto', [
            'chat_id' => $this->channel(),
            'caption' => $captionHtml,
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode($keyboard),
        ], ['photo' => $localPath]);

        return (int) $result['message_id'];
    }

    /**
     * @param  array<string, mixed>  $keyboard
     */
    public function editCaption(int $messageId, string $captionHtml, array $keyboard): void
    {
        $this->call('editMessageCaption', [
            'chat_id' => $this->channel(),
            'message_id' => $messageId,
            'caption' => $captionHtml,
            'parse_mode' => 'HTML',
            'reply_markup' => json_encode($keyboard),
        ]);
    }

    /**
     * @param  array<string, mixed>  $keyboard
     */
    public function editText(int $messageId, string $html, array $keyboard): void
    {
        $this->call('editMessageText', [
            'chat_id' => $this->channel(),
            'message_id' => $messageId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'link_preview_options' => json_encode(['is_disabled' => true]),
            'reply_markup' => json_encode($keyboard),
        ]);
    }

    public function deleteMessage(int $messageId): void
    {
        $this->call('deleteMessage', [
            'chat_id' => $this->channel(),
            'message_id' => $messageId,
        ]);
    }

    /**
     * برای دستور تست: بات خودش را معرفی می‌کند.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->call('getMe', []);
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, string>  $files  نام فیلد ← مسیر فایل محلی
     * @return array<string, mixed>
     */
    private function call(string $method, array $params, array $files = []): array
    {
        $request = $this->request();

        foreach ($files as $field => $path) {
            $request = $request->attach($field, (string) file_get_contents($path), basename($path));
        }

        $response = $files === []
            ? $request->asForm()->post($method, $params)
            : $request->post($method, $params);

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        if (($body['ok'] ?? false) !== true) {
            throw new TelegramException(
                (string) ($body['description'] ?? 'Telegram request failed ('.$response->status().')'),
                (int) ($body['error_code'] ?? $response->status()),
                (int) ($body['parameters']['retry_after'] ?? 0),
            );
        }

        /** @var array<string, mixed> */
        return is_array($body['result'] ?? null) ? $body['result'] : [];
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl('https://api.telegram.org/bot'.$this->token().'/')
            ->timeout(30)
            ->connectTimeout(10);

        $proxy = (string) config('services.telegram.proxy');

        return $proxy !== '' ? $request->withOptions(['proxy' => $proxy]) : $request;
    }

    private function token(): string
    {
        return (string) config('services.telegram.token');
    }

    private function channel(): string
    {
        return (string) config('services.telegram.channel_id');
    }
}

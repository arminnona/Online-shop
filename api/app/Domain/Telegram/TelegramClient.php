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
 * بله (`bale`) همین API را با همین نام متدها دارد و فقط آدرس پایه و
 * قالب‌بندی متن فرق می‌کند: تلگرام HTML می‌گیرد و بله Markdown، و
 * `parse_mode` را نمی‌شناسد. پس همین کلاس برای هر دو است و `$service`
 * می‌گوید تنظیمش از کدام بخش `config/services.php` خوانده شود.
 *
 * @see https://core.telegram.org/bots/api
 * @see https://docs.bale.ai
 */
class TelegramClient
{
    public function __construct(private readonly string $service = 'telegram') {}

    /** بات توکن دارد (برای گفت‌وگوی خصوصی کانال لازم نیست). */
    public function hasToken(): bool
    {
        return $this->token() !== '';
    }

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
            'reply_markup' => json_encode($keyboard),
        ] + $this->formatting(withPreview: true));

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
            'reply_markup' => json_encode($keyboard),
        ] + $this->formatting(), ['photo' => $localPath]);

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
            'reply_markup' => json_encode($keyboard),
        ] + $this->formatting());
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
            'reply_markup' => json_encode($keyboard),
        ] + $this->formatting(withPreview: true));
    }

    public function deleteMessage(int $messageId): void
    {
        $this->call('deleteMessage', [
            'chat_id' => $this->channel(),
            'message_id' => $messageId,
        ]);
    }

    /*
     | ─── گفت‌وگوی خصوصی (بات مدیریت) ─────────────────────────────────
     |
     | متدهای بالا همه به «کانال» می‌نویسند. این‌ها به یک چت مشخص می‌نویسند
     | و متن ساده می‌فرستند (بدون قالب‌بندی، تا نام مشتری یا متن تیکت هیچ‌وقت
     | ارسال را نشکند).
     */

    /**
     * @param  array<int, list<array<string, string>>>  $keyboard  ردیف‌های دکمه شیشه‌ای
     * @return int message_id
     */
    public function sendTo(string $chatId, string $text, array $keyboard = []): int
    {
        $result = $this->call('sendMessage', array_filter([
            'chat_id' => $chatId,
            'text' => $text,
            'reply_markup' => $keyboard === [] ? null : json_encode(['inline_keyboard' => $keyboard]),
        ], fn ($v) => $v !== null));

        return (int) $result['message_id'];
    }

    /**
     * @param  array<int, list<array<string, string>>>  $keyboard
     * @return int message_id
     */
    public function sendPhotoTo(string $chatId, string $localPath, string $caption, array $keyboard = []): int
    {
        $result = $this->call('sendPhoto', array_filter([
            'chat_id' => $chatId,
            'caption' => $caption,
            'reply_markup' => $keyboard === [] ? null : json_encode(['inline_keyboard' => $keyboard]),
        ], fn ($v) => $v !== null), ['photo' => $localPath]);

        return (int) $result['message_id'];
    }

    /**
     * متن (یا کپشن) پیامی را عوض می‌کند و دکمه‌هایش را هم.
     *
     * @param  array<int, list<array<string, string>>>  $keyboard  خالی = دکمه‌ها برداشته شود
     */
    public function editTo(string $chatId, int $messageId, string $text, array $keyboard = [], bool $caption = false): void
    {
        $this->call($caption ? 'editMessageCaption' : 'editMessageText', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            $caption ? 'caption' : 'text' => $text,
            'reply_markup' => json_encode(['inline_keyboard' => $keyboard]),
        ]);
    }

    /**
     * فقط دکمه‌های یک پیام را عوض می‌کند.
     *
     * @param  array<int, list<array<string, string>>>  $keyboard
     */
    public function editKeyboard(string $chatId, int $messageId, array $keyboard): void
    {
        $this->call('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => json_encode(['inline_keyboard' => $keyboard]),
        ]);
    }

    /** وب‌هوک فعال، getUpdates را رد می‌کند. */
    public function deleteWebhook(): void
    {
        $this->call('deleteWebhook', []);
    }

    public function answerCallbackQuery(string $callbackId, string $text = ''): void
    {
        $this->call('answerCallbackQuery', array_filter([
            'callback_query_id' => $callbackId,
            'text' => $text === '' ? null : $text,
        ], fn ($v) => $v !== null));
    }

    /**
     * بروزرسانی‌های تازه بات، با long-polling.
     *
     * @return list<array<string, mixed>>
     */
    public function getUpdates(int $offset, int $timeoutSeconds = 25): array
    {
        $response = $this->request()
            ->timeout($timeoutSeconds + 15)
            ->asForm()
            ->post('getUpdates', [
                'offset' => $offset,
                'timeout' => $timeoutSeconds,
                'allowed_updates' => json_encode(['message', 'callback_query']),
            ]);

        /** @var array<string, mixed> $body */
        $body = $response->json() ?? [];

        if (($body['ok'] ?? false) !== true) {
            throw new TelegramException(
                (string) ($body['description'] ?? 'getUpdates failed ('.$response->status().')'),
                (int) ($body['error_code'] ?? $response->status()),
                (int) ($body['parameters']['retry_after'] ?? 0),
            );
        }

        /** @var list<array<string, mixed>> */
        return is_array($body['result'] ?? null) ? $body['result'] : [];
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
        $relayed = $this->relayUrl() !== '';

        // پشت واسط، آپلود حجیم از ایران قطع می‌شود: به‌جای خود فایل، لینک
        // موقتش را می‌دهیم تا تلگرام خودش بردارد. فایلی که لینک ندارد همان آپلود.
        if ($relayed) {
            foreach ($files as $field => $path) {
                $link = app(TelegramFileLink::class)->forLocalPath($path);

                if ($link !== null) {
                    $params[$field] = $link;
                    unset($files[$field]);
                }
            }
        }

        foreach ($files as $field => $path) {
            $request = $request->attach($field, (string) file_get_contents($path), basename($path));
        }

        $response = match (true) {
            $files !== [] => $request->post($method, $params),
            // متن فارسی در فرم urlencode حدود شش برابر می‌شود (هر حرف ۶ تا ۱۲ بایت)
            // و خودش از سقف آپلود می‌گذرد؛ JSON همان UTF-8 خام است.
            $relayed => $request->asJson()->post($method, $this->asJsonParams($params)),
            default => $request->asForm()->post($method, $params),
        };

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

    /**
     * فیلدهایی که برای فرم به رشتهٔ JSON تبدیل شده‌اند (دکمه‌ها، تنظیم پیش‌نمایش)
     * در بدنهٔ JSON باید خود شیء باشند، نه رشته.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function asJsonParams(array $params): array
    {
        foreach (['reply_markup', 'link_preview_options', 'allowed_updates'] as $field) {
            if (is_string($params[$field] ?? null)) {
                $decoded = json_decode($params[$field], true);
                $params[$field] = is_array($decoded) ? $decoded : $params[$field];
            }
        }

        return $params;
    }

    /**
     * @return array<string, string>
     */
    private function formatting(bool $withPreview = false): array
    {
        if ($this->service !== 'telegram') {
            return [];
        }

        return ['parse_mode' => 'HTML']
            + ($withPreview ? ['link_preview_options' => (string) json_encode(['is_disabled' => true])] : []);
    }

    private function request(): PendingRequest
    {
        $relay = $this->relayUrl();

        $request = Http::baseUrl(rtrim($relay ?: $this->setting('base_url', 'https://api.telegram.org'), '/').'/bot'.$this->token().'/')
            ->timeout(30)
            ->connectTimeout(10);

        // کلید واسط فقط به خود واسط می‌رود، هرگز به api.telegram.org.
        $key = (string) config('services.telegram.relay_key');
        if ($relay !== '' && $key !== '') {
            $request = $request->withHeaders(['X-Relay-Key' => $key]);
        }

        // از داخل ایران، دست‌دادن TLS با تبادل کلید پساکوانتومی (X25519MLKEM768،
        // پیش‌فرض OpenSSL 3.5) کامل می‌شود ولی بعدش جوابی نمی‌رسد؛ با X25519 کار
        // می‌کند. آزموده با curl از داخل کانتینر روی سرور، رو به Cloudflare.
        if ($relay !== '') {
            $request = $request->withOptions(['curl' => [CURLOPT_SSL_EC_CURVES => 'X25519:P-256:P-384']]);
        }

        // بات مدیریت پراکسی جدا ندارد؛ همان پراکسی تلگرام.
        $proxy = $this->setting('proxy') ?: (string) config('services.telegram.proxy');

        return $proxy !== '' ? $request->withOptions(['proxy' => $proxy]) : $request;
    }

    /**
     * آدرس واسط تلگرام روی هاست خارج از ایران (TELEGRAM_BASE_URL)، یا خالی.
     *
     * بات کانال و بات مدیریت هر دو از همین واسط می‌گذرند؛ بله (`bale`) نه، چون
     * خودش از داخل ایران بی‌واسط در دسترس است.
     */
    private function relayUrl(): string
    {
        return $this->service === 'bale' ? '' : (string) config('services.telegram.base_url');
    }

    private function token(): string
    {
        return $this->setting('token');
    }

    private function channel(): string
    {
        return $this->setting('channel_id');
    }

    private function setting(string $key, string $default = ''): string
    {
        return (string) (config('services.'.$this->service.'.'.$key) ?? $default) ?: $default;
    }
}

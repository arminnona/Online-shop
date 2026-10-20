<?php

declare(strict_types=1);

use App\Domain\Telegram\TelegramClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * واسط تلگرام روی هاست خارج از ایران (`TELEGRAM_BASE_URL`).
 *
 * سرور داخل ایران به api.telegram.org نمی‌رسد؛ با تنظیم آدرس واسط، هر دو بات
 * (کانال و مدیریت) از آن می‌گذرند و کلید واسط فقط به همان فرستاده می‌شود.
 */
beforeEach(function (): void {
    config([
        'services.telegram.token' => 'CHANNEL',
        'services.telegram.channel_id' => '-100',
        'services.telegram_admin.token' => 'ADMIN',
        'services.telegram.base_url' => 'https://relay.example.test/tg',
        'services.telegram.relay_key' => 'sekret-key',
    ]);

    Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);
});

it('sends the channel bot through the relay with the relay key', function (): void {
    (new TelegramClient)->sendMessage('hi', []);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://relay.example.test/tg/botCHANNEL/sendMessage')
        && $r->header('X-Relay-Key') === ['sekret-key']);
});

it('sends the admin bot through the same relay', function (): void {
    (new TelegramClient('telegram_admin'))->sendTo('555', 'hi');

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://relay.example.test/tg/botADMIN/sendMessage')
        && $r->header('X-Relay-Key') === ['sekret-key']);
});

it('goes straight to telegram, without the key, when no relay is configured', function (): void {
    config(['services.telegram.base_url' => null]);

    (new TelegramClient)->sendMessage('hi', []);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://api.telegram.org/botCHANNEL/')
        && ! $r->hasHeader('X-Relay-Key'));
});

it('never routes bale through the telegram relay or sends it the key', function (): void {
    config([
        'services.bale.token' => 'BALE',
        'services.bale.channel_id' => '@shop',
    ]);

    (new TelegramClient('bale'))->sendMessage('hi', []);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://tapi.bale.ai/botBALE/')
        && ! $r->hasHeader('X-Relay-Key'));
});

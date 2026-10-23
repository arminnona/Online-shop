<?php

declare(strict_types=1);

use App\Domain\Telegram\Bot\BotNotifier;
use App\Domain\Telegram\TelegramClient;
use App\Domain\Telegram\TelegramFileLink;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * پشت واسط تلگرام عکس آپلود نمی‌شود؛ لینک موقت امضاشده می‌رود.
 *
 * از سرور داخل ایران آپلود بیش از چند کیلوبایت به Cloudflare قطع می‌شود؛
 * درخواست کوچک رد می‌شود. پس تلگرام خودش عکس را از سایت برمی‌دارد.
 */
beforeEach(function (): void {
    config([
        'app.url' => 'https://shop.example.test',
        'services.telegram.token' => 'CHANNEL',
        'services.telegram.channel_id' => '-100',
        'services.telegram_admin.token' => 'ADMIN',
        'services.telegram.admin_chat_id' => '555',
        'services.telegram.base_url' => 'https://relay.example.test/tg',
        'services.telegram.relay_key' => 'sekret-key',
    ]);

    Storage::fake('private');
    Storage::fake('media');
    Storage::disk('private')->put('cheques/1/a.jpg', 'CHEQUE-BYTES');
    Storage::disk('media')->put('products/1/p.jpg', 'PRODUCT-BYTES');
});

it('sends a product photo as a link, with a small json body and no upload', function (): void {
    Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);

    (new TelegramClient)->sendPhoto(Storage::disk('media')->path('products/1/p.jpg'), 'کپشن', ['inline_keyboard' => []]);

    Http::assertSent(function (Request $r): bool {
        return str_ends_with($r->url(), '/sendPhoto')
            && $r->isJson()
            && str_starts_with((string) $r['photo'], 'https://shop.example.test/api/v1/telegram/file?')
            && $r['reply_markup'] === ['inline_keyboard' => []]
            && ! str_contains($r->body(), 'PRODUCT-BYTES');
    });
});

it('serves the linked private file to anyone holding the link, and only until it expires', function (): void {
    $link = app(TelegramFileLink::class)->forLocalPath(Storage::disk('private')->path('cheques/1/a.jpg'));
    $path = substr((string) $link, strlen('https://shop.example.test'));

    $this->get($path)->assertOk()->assertStreamedContent('CHEQUE-BYTES');

    $this->travel(TelegramFileLink::TTL_MINUTES + 1)->minutes();
    $this->get($path)->assertForbidden();
});

it('refuses a tampered link and an unsigned one', function (): void {
    $link = (string) app(TelegramFileLink::class)->forLocalPath(Storage::disk('private')->path('cheques/1/a.jpg'));
    $path = substr($link, strlen('https://shop.example.test'));

    $this->get(str_replace('cheques%2F1%2Fa.jpg', 'cheques%2F2%2Fb.jpg', $path))->assertForbidden();
    $this->get('/api/v1/telegram/file?d=private&p=cheques/1/a.jpg')->assertForbidden();
});

it('makes no link for a file outside the allowed disks', function (): void {
    $outside = tempnam(sys_get_temp_dir(), 'tg');

    expect(app(TelegramFileLink::class)->forLocalPath((string) $outside))->toBeNull();

    @unlink((string) $outside);
});

it('still uploads when there is no relay', function (): void {
    config(['services.telegram.base_url' => null]);
    Http::fake(['*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);

    (new TelegramClient)->sendPhoto(Storage::disk('media')->path('products/1/p.jpg'), 'کپشن', []);

    Http::assertSent(fn (Request $r): bool => $r->isMultipart() && str_contains($r->body(), 'PRODUCT-BYTES'));
});

it('falls back to the text card when telegram cannot fetch the photo', function (): void {
    Http::fake([
        '*/sendPhoto' => Http::response(['ok' => false, 'error_code' => 400, 'description' => 'Bad Request: failed to get HTTP URL content'], 400),
        '*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 9]]),
    ]);

    $id = app(BotNotifier::class)->sendCard('555', [
        'text' => 'فیش تازه',
        'photo' => Storage::disk('private')->path('cheques/1/a.jpg'),
        'keyboard' => [],
    ]);

    expect($id)->toBe(9);
    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/sendMessage')
        && str_contains((string) $r['text'], 'فیش تازه'));
});

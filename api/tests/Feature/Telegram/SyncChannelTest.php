<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\ShopCards;
use App\Domain\Telegram\SyncChannel;
use App\Domain\Telegram\TelegramClient;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\TelegramPost;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * هم‌گام‌سازی کانال تلگرام با فروشگاه.
 *
 * تلگرام با `Http::fake` شبیه‌سازی می‌شود؛ آزمون‌ها به شبکه نمی‌روند.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    config([
        'services.telegram.token' => 'TEST',
        'services.telegram.channel_id' => '@test',
        'services.telegram.shop_url' => 'https://shop.example.com',
    ]);

    $this->nextMessageId = 100;
    // روش → توضیح خطا؛ آزمون‌ها می‌گذارند تا شکست تلگرام را شبیه‌سازی کنند.
    // `Http::fake` دوباره فایده ندارد: اولین stub ثبت‌شده برنده است.
    $this->failures = [];
    Http::fake(function (Request $request) {
        foreach ($this->failures as $method => $description) {
            if (str_ends_with($request->url(), '/'.$method)) {
                return Http::response(['ok' => false, 'error_code' => 400, 'description' => $description]);
            }
        }

        if (str_ends_with($request->url(), '/sendMessage')) {
            return Http::response(['ok' => true, 'result' => ['message_id' => $this->nextMessageId++]]);
        }

        return Http::response(['ok' => true, 'result' => true]);
    });

    $this->owner = Owner::factory()->core(100)->create();
});

function stockedProduct(array $attributes = [], int $onHand = 5): Product
{
    $product = Product::factory()->create(array_merge([
        'status' => ProductStatus::Active,
        'base_price_rial' => 1_000_000,
        'base_cheque_price_rial' => 1_200_000,
        'base_cheque_max_days' => 60,
    ], $attributes));

    StockLot::factory()->of($product)->ownedBy(test()->owner)->holding($onHand)->create();

    return $product;
}

function telegramCalls(string $method): int
{
    return Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), '/'.$method))->count();
}

it('posts an available product once, with cash and cheque price', function (): void {
    $product = stockedProduct(['name' => 'ست تست']);

    $stats = app(SyncChannel::class)->run(throttle: false);

    expect($stats['created'])->toBe(1)
        ->and(TelegramPost::query()->count())->toBe(1)
        ->and(telegramCalls('sendMessage'))->toBe(1);

    Http::assertSent(function (Request $request) use ($product): bool {
        if (! str_ends_with($request->url(), '/sendMessage')) {
            return false;
        }

        $text = (string) $request['text'];

        return str_contains($text, 'ست تست')
            && str_contains($text, '۱۰۰٬۰۰۰ تومان')
            && str_contains($text, '۱۲۰٬۰۰۰ تومان')
            && str_contains(json_decode($request['reply_markup'], true)['inline_keyboard'][0][0]['url'], '/products/'.rawurlencode($product->slug));
    });
});

it('does nothing on a second run when nothing changed', function (): void {
    stockedProduct();
    app(SyncChannel::class)->run(throttle: false);

    $stats = app(SyncChannel::class)->run(throttle: false);

    expect($stats)->toBe(['created' => 0, 'edited' => 0, 'deleted' => 0, 'failed' => 0])
        ->and(telegramCalls('sendMessage'))->toBe(1);
});

it('does not edit the post when stock changes but the product is still available', function (): void {
    $product = stockedProduct(onHand: 5);
    app(SyncChannel::class)->run(throttle: false);

    StockLot::query()->where('product_id', $product->id)->update(['qty_on_hand' => 3]);

    $stats = app(SyncChannel::class)->run(throttle: false);

    expect($stats['edited'])->toBe(0);
});

it('edits the post when the price changes', function (): void {
    $product = stockedProduct();
    app(SyncChannel::class)->run(throttle: false);

    $product->update(['base_price_rial' => 1_500_000]);

    $stats = app(SyncChannel::class)->run(throttle: false);

    expect($stats['edited'])->toBe(1)
        ->and(telegramCalls('editMessageText'))->toBe(1);
});

it('deletes the post when the product runs out of stock and reposts when it returns', function (): void {
    $product = stockedProduct(onHand: 2);
    app(SyncChannel::class)->run(throttle: false);

    StockLot::query()->where('product_id', $product->id)->update(['qty_on_hand' => 0]);

    $stats = app(SyncChannel::class)->run(throttle: false);

    expect($stats['deleted'])->toBe(1)
        ->and(TelegramPost::query()->count())->toBe(0)
        ->and(telegramCalls('deleteMessage'))->toBe(1);

    StockLot::query()->where('product_id', $product->id)->update(['qty_on_hand' => 4]);

    expect(app(SyncChannel::class)->run(throttle: false)['created'])->toBe(1);
});

it('deletes the post when the product is hidden from the shop', function (): void {
    $product = stockedProduct();
    app(SyncChannel::class)->run(throttle: false);

    $product->update(['status' => ProductStatus::Hidden]);

    expect(app(SyncChannel::class)->run(throttle: false)['deleted'])->toBe(1);
});

it('never posts a draft product', function (): void {
    stockedProduct(['status' => ProductStatus::Draft]);

    expect(app(SyncChannel::class)->run(throttle: false)['created'])->toBe(0);
});

it('recreates a post somebody deleted by hand', function (): void {
    $product = stockedProduct();
    app(SyncChannel::class)->run(throttle: false);

    $this->failures = ['editMessageText' => 'Bad Request: message to edit not found'];

    $product->update(['base_price_rial' => 2_000_000]);
    app(SyncChannel::class)->run(throttle: false);

    expect(TelegramPost::query()->sole()->message_id)->toBe(101);
});

it('marks the post unavailable when telegram refuses to delete it', function (): void {
    $product = stockedProduct();
    app(SyncChannel::class)->run(throttle: false);

    $this->failures = ['deleteMessage' => "Bad Request: message can't be deleted"];

    StockLot::query()->where('product_id', $product->id)->update(['qty_on_hand' => 0]);
    app(SyncChannel::class)->run(throttle: false);

    Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), '/editMessageText')
        && str_contains((string) $r['text'], 'ناموجود'));
    expect(TelegramPost::query()->count())->toBe(0);
});

it('does nothing when telegram is not configured', function (): void {
    config(['services.telegram.token' => '']);
    stockedProduct();

    $this->artisan('shop:telegram-sync')->assertSuccessful();

    Http::assertNothingSent();
});

it('posts to bale with markdown, no parse_mode, and keeps its posts apart from telegram', function (): void {
    config([
        'services.bale.token' => 'BALE',
        'services.bale.channel_id' => '123',
        'services.bale.base_url' => 'https://tapi.bale.ai',
    ]);
    stockedProduct(['name' => 'ست *تست*']);

    app(SyncChannel::class)->run(throttle: false);
    $bale = new SyncChannel(new TelegramClient('bale'), app(ShopCards::class), 'bale');

    expect($bale->run(throttle: false)['created'])->toBe(1)
        ->and(TelegramPost::query()->count())->toBe(2)
        ->and(TelegramPost::query()->where('channel', 'bale')->count())->toBe(1);

    Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), 'https://tapi.bale.ai/botBALE/sendMessage')
        && ! isset($r['parse_mode'])
        && str_contains((string) $r['text'], '*ست تست*')
        && str_contains((string) $r['text'], '*۱۰۰٬۰۰۰ تومان*'));

    // یک پیام‌رسان ناموجود شدن دیگری را دست نمی‌زند.
    StockLot::query()->update(['qty_on_hand' => 0]);
    expect($bale->run(throttle: false)['deleted'])->toBe(1)
        ->and(TelegramPost::query()->where('channel', 'telegram')->count())->toBe(1);
});

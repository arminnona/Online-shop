<?php

declare(strict_types=1);

namespace App\Domain\Telegram;

use App\Domain\Catalog\ShopCards;
use App\Models\Package;
use App\Models\Product;
use App\Models\TelegramPost;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * کانال تلگرام را با فروشگاه یکی می‌کند.
 *
 * به‌جای گوش دادن به هر تغییر (قیمت، پله، جشنواره، موجودی، خرید...)،
 * هر بار **وضع مطلوب** را از نو حساب می‌کند و با آنچه در کانال است
 * مقایسه می‌کند:
 *
 *   • کالای موجود و دیدنی بدون پست  → پست تازه
 *   • پست با اثر انگشت عوض‌شده       → ویرایش (یا ساخت دوباره، اگر عکس عوض شده)
 *   • پست کالای ناموجود یا مخفی      → حذف
 *
 * فایده‌اش این است که هیچ مسیر تغییری فراموش نمی‌شود و ده تغییر پشت‌سر
 * هم یک ویرایش می‌شود. هزینه‌اش یک پرسش فهرست در هر اجرا است، که
 * کنار تماس‌های تلگرام ناچیز است. خرید عادی، اثر انگشت را عوض نمی‌کند
 * چون موجودی دقیق در پست نیست و فقط «موجود» است.
 *
 * کالا همان‌طور که مهمان می‌بیند ارائه می‌شود: قیمت گروه پیش‌فرض و
 * دیدنی برای همه. کالای محدود به گروه خاص هرگز در کانال عمومی نمی‌آید.
 */
class SyncChannel
{
    /** تلگرام حدود ۲۰ پیام در دقیقه به هر کانال اجازه می‌دهد. */
    private const PAUSE_SECONDS = 3;

    private int $calls = 0;

    /** @var array{created: int, edited: int, deleted: int, failed: int} */
    private array $stats = ['created' => 0, 'edited' => 0, 'deleted' => 0, 'failed' => 0];

    public function __construct(
        private readonly TelegramClient $client,
        private readonly ShopCards $cards,
        /** کدام پیام‌رسان: کلید `config/services.php` (telegram | bale). */
        private readonly string $service = 'telegram',
    ) {}

    /**
     * @param  int  $limit  سقف تماس تلگرام در هر اجرا؛ بقیه اجرای بعدی. ۰ = بی‌سقف
     * @return array{created: int, edited: int, deleted: int, failed: int}
     */
    public function run(int $limit = 0, bool $throttle = true): array
    {
        $this->calls = 0;
        $this->stats = ['created' => 0, 'edited' => 0, 'deleted' => 0, 'failed' => 0];

        $desired = $this->desired();

        /** @var Collection<int, TelegramPost> $posts */
        $posts = TelegramPost::query()->where('channel', $this->service)->get();
        $existing = $posts->keyBy(fn (TelegramPost $post): string => $post->key());

        // حذف‌ها اول: ناموجود شدن از پست تازه مهم‌تر است.
        foreach ($posts as $post) {
            if (isset($desired[$post->key()])) {
                continue;
            }

            if ($this->exhausted($limit)) {
                return $this->stats;
            }

            $this->guarded(fn () => $this->remove($post), $throttle);
        }

        foreach ($desired as $key => $post) {
            $current = $existing[$key] ?? null;

            if ($current !== null && $current->content_hash === $post->hash()
                && $current->image_path === $this->usableImage($post)) {
                continue;
            }

            if ($this->exhausted($limit)) {
                break;
            }

            $this->guarded(
                fn () => $current === null ? $this->create($key, $post) : $this->update($current, $post),
                $throttle,
            );
        }

        return $this->stats;
    }

    /**
     * @return array<string, ChannelPost> کلید «نوع:شناسه»
     */
    private function desired(): array
    {
        $shopUrl = (string) (config('services.'.$this->service.'.shop_url') ?: config('services.telegram.shop_url'));
        $desired = [];

        // کل فهرست در یک بار: ShopCards خودش موجودی و قیمت را برای همه
        // با چند پرسش می‌گیرد، و کاتالوگ فروشگاه در مرتبه هزاران است.
        $products = Product::query()
            ->visibleInShop()
            ->visibleToGroup(null)
            ->with(['primaryImage', 'unit', 'priceRows', 'festival', 'brand'])
            ->get();

        $packages = Package::query()
            ->visibleInShop()
            ->visibleToGroup(null)
            ->with(['primaryImage', 'priceRows', 'festival', 'items.product'])
            ->get();

        // Collection در پارامتر نوعش همورد (covariant) نیست؛ نوع هر دو درست است.
        // @phpstan-ignore argument.type
        $this->collect($products, $shopUrl, $desired);
        // @phpstan-ignore argument.type
        $this->collect($packages, $shopUrl, $desired);

        return $desired;
    }

    /**
     * @param  Collection<int, Product|Package>  $items
     * @param  array<string, ChannelPost>  $desired
     */
    private function collect(Collection $items, string $shopUrl, array &$desired): void
    {
        $byId = $items->keyBy(fn (Product|Package $model): int => (int) $model->getKey());

        foreach ($this->cards->forMany($items, null, withCheque: true) as $card) {
            if (($card['is_available'] ?? false) !== true) {
                continue;
            }

            $item = $byId[$card['id']] ?? null;

            if ($item === null) {
                continue;
            }

            $desired[$card['type'].':'.$card['id']] = new ChannelPost($card, $item, $shopUrl, markdown: $this->service !== 'telegram');
        }
    }

    private function create(string $key, ChannelPost $post): void
    {
        [$type, $id] = explode(':', $key);
        $local = $this->localImage($post->imagePath());

        $messageId = $local !== null
            ? $this->client->sendPhoto($local, $post->html(), $post->keyboard())
            : $this->client->sendMessage($post->html(), $post->keyboard());

        TelegramPost::query()->create([
            'channel' => $this->service,
            'postable_type' => $type,
            'postable_id' => (int) $id,
            'message_id' => $messageId,
            'has_photo' => $local !== null,
            'image_path' => $local !== null ? $post->imagePath() : null,
            'content_hash' => $post->hash(),
        ]);

        $this->stats['created']++;
    }

    private function update(TelegramPost $current, ChannelPost $post): void
    {
        // عکس عوض شده (یا تازه آمده): تلگرام عکس پست را با ویرایش متن عوض
        // نمی‌کند، پس پست را از نو می‌سازیم.
        if ($current->image_path !== $this->usableImage($post)) {
            $this->forget($current);
            $this->create($current->key(), $post);

            return;
        }

        try {
            if ($current->has_photo) {
                $this->client->editCaption($current->message_id, $post->html(), $post->keyboard());
            } else {
                $this->client->editText($current->message_id, $post->html(), $post->keyboard());
            }
        } catch (TelegramException $e) {
            if ($e->isMessageGone()) {
                // کسی پست را دستی پاک کرده: دوباره می‌سازیم.
                $current->delete();
                $this->create($current->key(), $post);

                return;
            }

            if (! $e->isNotModified()) {
                throw $e;
            }
        }

        $current->update(['content_hash' => $post->hash()]);
        $this->stats['edited']++;
    }

    private function remove(TelegramPost $post): void
    {
        $this->forget($post);
        $this->stats['deleted']++;
    }

    /**
     * پست را از کانال برمی‌دارد و ردیفش را می‌بندد.
     *
     * تلگرام ممکن است حذف پیام‌های قدیمی را رد کند. آن وقت پست دست‌کم
     * به «ناموجود» تغییر می‌کند و دکمه‌اش برداشته می‌شود تا کسی روی
     * کالای تمام‌شده نماند.
     */
    private function forget(TelegramPost $post): void
    {
        try {
            $this->client->deleteMessage($post->message_id);
        } catch (TelegramException $e) {
            if (! $e->isMessageGone()) {
                $this->markUnavailable($post, $e);
            }
        }

        $post->delete();
    }

    private function markUnavailable(TelegramPost $post, TelegramException $cause): void
    {
        Log::warning('telegram delete failed, marking unavailable', [
            'post' => $post->key(),
            'error' => $cause->getMessage(),
        ]);

        try {
            $text = '❌ ناموجود';

            if ($post->has_photo) {
                $this->client->editCaption($post->message_id, $text, ['inline_keyboard' => []]);
            } else {
                $this->client->editText($post->message_id, $text, ['inline_keyboard' => []]);
            }
        } catch (TelegramException) {
            // پیام دیگر قابل دست‌زدن نیست؛ ردیف را می‌بندیم تا اجرای بعد دوباره تلاش نکند.
        }
    }

    /**
     * مسیر عکسی که واقعاً روی دیسک هست، یا null.
     *
     * مقایسه و ذخیره با این است و نه با مسیر ثبت‌شده در دیتابیس: پستی
     * که چون فایل در دسترس نبود بی‌عکس رفت، وقتی فایل پیدا شد از نو
     * ساخته شود؛ و فایلی که همیشه گم است، هر دقیقه پست را نسازد.
     */
    private function usableImage(ChannelPost $post): ?string
    {
        return $this->localImage($post->imagePath()) !== null ? $post->imagePath() : null;
    }

    private function localImage(?string $path): ?string
    {
        if ($path === null) {
            return null;
        }

        $disk = Storage::disk('media');

        return $disk->exists($path) ? $disk->path($path) : null;
    }

    private function exhausted(int $limit): bool
    {
        return $limit > 0 && $this->calls >= $limit;
    }

    /**
     * یک کار را اجرا می‌کند؛ شکستش بقیه کارها را نمی‌خواباند.
     *
     * محدودیت نرخ (۴۲۹) صبر می‌کند و یک بار دوباره تلاش می‌کند.
     */
    private function guarded(callable $work, bool $throttle): void
    {
        $this->calls++;

        try {
            try {
                $work();
            } catch (TelegramException $e) {
                if ($e->retryAfter <= 0) {
                    throw $e;
                }

                if ($throttle) {
                    sleep(min($e->retryAfter + 1, 60));
                }

                $work();
            }
        } catch (TelegramException $e) {
            $this->stats['failed']++;
            Log::warning('telegram sync step failed', ['error' => $e->getMessage()]);
        }

        if ($throttle) {
            sleep(self::PAUSE_SECONDS);
        }
    }
}

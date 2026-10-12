<?php

declare(strict_types=1);

namespace App\Domain\Telegram;

use App\Models\Package;
use App\Models\Product;

/**
 * متن و دکمه پست کانال برای یک کالا.
 *
 * ورودی «کارت کالا»ی `ShopCards` است، یعنی همان قیمتی که مهمان سایت
 * می‌بیند و همان قیمت چکی. قیمت خرید و سود هرگز اینجا نمی‌آید.
 *
 * موجودی دقیق نیست و فقط «موجود»: با هر خرید پست ویرایش نشود و رقیب
 * هم موجودی انبار را نبیند. اثر انگشت (`hash`) فقط از چیزهایی ساخته
 * می‌شود که در پست دیده می‌شوند، پس تغییری که دیده نمی‌شود ویرایشی
 * هم نمی‌سازد.
 */
final class ChannelPost
{
    /** سقف کپشن عکس در تلگرام ۱۰۲۴ نویسه است. */
    private const CAPTION_LIMIT = 1024;

    /**
     * @param  array<string, mixed>  $card  خروجی `ShopCards::forMany`
     */
    public function __construct(
        private readonly array $card,
        private readonly Product|Package $item,
        private readonly string $shopUrl,
        private readonly bool $markdown = false,
    ) {}

    public function html(): string
    {
        $card = $this->card;
        $lines = [];

        $lines[] = $this->bold($this->e((string) $card['name']));

        $meta = [];
        if ($this->item instanceof Product) {
            if (($this->item->brand ?? '') !== '') {
                $meta[] = 'برند: '.$this->e((string) $this->item->brand);
            }
            if (($this->item->origin_country ?? '') !== '') {
                $meta[] = 'ساخت: '.$this->e((string) $this->item->origin_country);
            }
            $meta[] = 'کد: '.$this->e($this->item->sku);
        } else {
            $meta[] = 'پکیج ویژه';
        }
        $lines[] = implode(' | ', $meta);

        $lines[] = '';

        $unit = $card['unit_name'] ?? null;
        $per = is_string($unit) && $unit !== '' ? ' (هر '.$this->e($unit).')' : '';

        $cash = '💵 قیمت نقدی'.$per.': '.$this->bold($this->toman((int) $card['unit_price_rial']));
        $compare = $card['compare_at_rial'] ?? null;
        if (is_int($compare) && $compare > (int) $card['unit_price_rial']) {
            $cash .= "\n    ".$this->strike($this->toman($compare)).' 🔥 تخفیف';
        }
        $lines[] = $cash;

        $cheque = $card['cheque_price'] ?? null;
        if (is_array($cheque)) {
            $line = '🧾 قیمت چکی'.$per.': '.$this->bold($this->toman((int) $cheque['unit_price_rial']));
            if (isset($cheque['max_cheque_days'])) {
                $line .= ' (تا '.$this->digits((string) $cheque['max_cheque_days']).' روز)';
            }
            $lines[] = $line;
        }

        $lines[] = '';
        $lines[] = '✅ موجود';

        $html = implode("\n", $lines);

        // کپشن بلندتر از سقف را تلگرام رد می‌کند؛ نام بلند نباید پست را بکشد.
        return mb_strlen($html) > self::CAPTION_LIMIT
            ? mb_substr($html, 0, self::CAPTION_LIMIT - 1).'…'
            : $html;
    }

    /**
     * @return array{inline_keyboard: list<list<array{text: string, url: string}>>}
     */
    public function keyboard(): array
    {
        // تلگرام دکمه با آدرس localhost یا شبکه خصوصی را رد می‌کند
        // (BUTTON_URL_INVALID) و کل ارسال شکست می‌خورد؛ در توسعه بی‌دکمه می‌ماند.
        if (! $this->urlIsPublic()) {
            return ['inline_keyboard' => []];
        }

        return ['inline_keyboard' => [[['text' => '🛒 مشاهده و خرید در سایت', 'url' => $this->url()]]]];
    }

    private function urlIsPublic(): bool
    {
        $host = parse_url($this->shopUrl, PHP_URL_HOST);

        if (! is_string($host) || $host === '' || ! str_contains($host, '.')) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) === false
            || filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }

    public function url(): string
    {
        $segment = $this->item instanceof Package ? 'packages' : 'products';

        return rtrim($this->shopUrl, '/').'/'.$segment.'/'.rawurlencode((string) $this->card['slug']);
    }

    /** مسیر عکس اصلی روی دیسک `media`، یا null. */
    public function imagePath(): ?string
    {
        $path = $this->item->relationLoaded('primaryImage')
            ? $this->item->getRelation('primaryImage')?->path
            : null;

        return is_string($path) && $path !== '' ? $path : null;
    }

    public function hash(): string
    {
        return hash('sha256', $this->html().'|'.$this->url());
    }

    private function toman(int $rial): string
    {
        return $this->digits(number_format(intdiv($rial, 10))).' تومان';
    }

    private function digits(string $value): string
    {
        return strtr($value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹', ',' => '٬']);
    }

    private function bold(string $text): string
    {
        return $this->markdown ? '*'.$text.'*' : '<b>'.$text.'</b>';
    }

    private function strike(string $text): string
    {
        return $this->markdown ? '~'.$text.'~' : '<s>'.$text.'</s>';
    }

    private function e(string $value): string
    {
        // Markdown بله: نویسه‌های قالب‌بندی از نام کالا حذف می‌شوند تا متن را به‌هم نزنند.
        if ($this->markdown) {
            return str_replace(['*', '_', '~', '`', '[', ']'], '', $value);
        }

        return htmlspecialchars($value, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Support\PdfFactory;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use Morilog\Jalali\Jalalian;
use Mpdf\MpdfException;
use RuntimeException;

/**
 * «خروجی پست»: برچسب نشانی برای بسته‌های پستی، سه‌تا در هر برگهٔ A4.
 *
 * شکل برچسب پاکت هوایی است (حاشیهٔ راه‌راه قرمز و آبی): سمت راست
 * **گیرنده** با تاریخ و بارکد شمارهٔ سفارش، سمت چپ **فرستنده** با لوگو،
 * زیرشان **کالاهای سفارش** و پایین روش ارسال و شناسهٔ سفارش.
 *
 * کالاها همان چیزی‌اند که در بسته است: **پکیج به اجزایش باز می‌شود** و
 * نام خود پکیج نمی‌آید؛ کسی که بسته را باز می‌کند «پکیج پانسمان» نمی‌بیند،
 * گاز و چسب و باند می‌بیند.
 * فرستنده و لوگو از تنظیم‌ها می‌آید (`post.*`) و اگر خالی باشد نام و
 * آدرس و تلفن فروشگاه (`brand.*`) جایش می‌نشیند؛ گیرنده از **نسخهٔ
 * ثابت** نشانی روی خود سفارش خوانده می‌شود، نه از نشانی فعلی مشتری —
 * مشتری بعد از سفارش آدرسش را عوض کرده باشد هم بسته باید به همان جایی
 * برود که سفارش داده شد.
 *
 * وزن عمداً خالی است؛ بسته‌بند بعد از وزن‌کشی با خودکار می‌نویسد.
 *
 * چیدمان با جدول است چون mPDF flex و grid نمی‌فهمد.
 */
final class PostLabelPdf
{
    /** تعداد برچسب در هر برگه. */
    public const PER_PAGE = 3;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  iterable<Order>  $orders
     */
    public function render(iterable $orders): string
    {
        $html = $this->html($orders);

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4',
                'margin_top' => 8,
                'margin_bottom' => 8,
                'margin_left' => 8,
                'margin_right' => 8,
            ]);

            $pdf->SetTitle('خروجی پست');
            $pdf->WriteHTML($html);

            return (string) $pdf->Output('', 'S');
        } catch (MpdfException $exception) {
            throw new RuntimeException(
                'ساخت خروجی پست ممکن نشد: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * HTML برچسب‌ها، پیش از تبدیل به PDF؛ تست‌ها محتوا را از همین می‌خوانند.
     *
     * @param  iterable<Order>  $orders
     */
    public function html(iterable $orders): string
    {
        $labels = [];

        foreach ($orders as $order) {
            $labels[] = $this->recipient($order);
        }

        return view('post-labels', [
            'sender' => $this->sender(),
            'logo' => $this->logo(),
            'stripes' => resource_path('pdf/airmail-stripes.png'),
            'shipping' => trim((string) $this->settings->get('post.shipping_method')) ?: 'پست',
            'pages' => array_chunk($labels, self::PER_PAGE),
        ])->render();
    }

    public function filename(): string
    {
        return 'post-labels.pdf';
    }

    /**
     * @return array{name: string, address: string, phone: string, postal_code: string, national_id: string, website: string}
     */
    private function sender(): array
    {
        $pick = fn (string $post, string $brand = ''): string => trim((string) $this->settings->get($post))
            ?: ($brand !== '' ? trim((string) $this->settings->get($brand)) : '');

        return [
            'name' => $pick('post.sender_name', 'brand.name'),
            'address' => $pick('post.sender_address', 'brand.address'),
            'phone' => self::fa($pick('post.sender_phone', 'brand.phone')),
            'postal_code' => self::fa($pick('post.sender_postal_code')),
            'national_id' => $pick('post.sender_national_id', 'brand.national_id'),
            'website' => $pick('post.sender_website'),
        ];
    }

    /** قاب لوگو روی برچسب، میلی‌متر. */
    private const LOGO_BOX_W = 50.0;

    private const LOGO_BOX_H = 14.0;

    /**
     * لوگو با اندازه‌ای که در قاب ثابت جا شود، یا null اگر آپلود نشده.
     *
     * **اندازه همین‌جا حساب می‌شود و نه با CSS**: mPDF به `max-width` و
     * `max-height` تصویر اعتنا نمی‌کند و لوگوی بزرگ با اندازهٔ واقعی‌اش
     * چاپ می‌شد — کل برچسب را می‌گرفت و برچسب بعدی به صفحهٔ دیگر می‌رفت.
     * لوگو با حفظ نسبت در قاب ۵۰×۱۴ میلی‌متر جا می‌گیرد؛ لوگوی گرد و
     * مربعی کوچک می‌نشیند و لوگوی افقی پهن.
     *
     * @return array{path: string, width: float, height: float}|null
     */
    private function logo(): ?array
    {
        $relative = trim((string) $this->settings->get('post.logo_path'));

        if ($relative === '' || ! Storage::disk('media')->exists($relative)) {
            return null;
        }

        $path = Storage::disk('media')->path($relative);
        $size = @getimagesize($path);

        if ($size === false || $size[0] <= 0 || $size[1] <= 0) {
            return null;
        }

        $scale = min(self::LOGO_BOX_W / $size[0], self::LOGO_BOX_H / $size[1]);

        return [
            'path' => $path,
            'width' => round($size[0] * $scale, 2),
            'height' => round($size[1] * $scale, 2),
        ];
    }

    /**
     * @return array{number: string, number_fa: string, name: string, address: string, postal_code: string, phone: string, date: string, items: list<array{name: string, qty: string}>}
     */
    private function recipient(Order $order): array
    {
        $order->loadMissing(['customer.user', 'lines.shares']);

        $address = implode(' - ', array_filter([
            $order->ship_to_province,
            $order->ship_to_city,
            $order->ship_to_address,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));

        $placed = $order->placed_at->setTimezone((string) config('shop.timezone', 'Asia/Tehran'));

        return [
            'number' => $order->number,
            'number_fa' => self::fa($order->number),
            'name' => (string) ($order->ship_to_name ?: $order->customer->user->displayName()),
            'address' => $address,
            'postal_code' => self::fa((string) $order->ship_to_postal_code),
            'phone' => self::fa((string) ($order->ship_to_phone ?: $order->customer->user->mobile)),
            'date' => self::fa(Jalalian::fromCarbon(Carbon::instance($placed))->format('Y-m-d')),
            'items' => $this->items($order),
        ];
    }

    /**
     * کالاهای داخل بسته.
     *
     * کالای تکی با واحد فروش خودش (مثلاً «۲ کارتن»)؛ پکیج با اجزایش و
     * تعداد کل هر جزء (تعداد پکیج × تعداد آن جزء در پکیج)، که همان `shares`
     * ثبت‌شده در لحظهٔ سفارش است. یک کالا اگر هم تکی و هم داخل پکیج آمده
     * باشد، دو ردیف جدا می‌گیرد؛ جمع زدنشان واحدها را قاطی می‌کرد.
     *
     * @return list<array{name: string, qty: string}>
     */
    private function items(Order $order): array
    {
        $items = [];

        foreach ($order->lines as $line) {
            if ($line->item_type === 'package') {
                foreach ($line->shares as $share) {
                    $items[] = ['name' => $share->product_name, 'qty' => self::fa($share->qty)];
                }

                continue;
            }

            $unit = $line->unit_name !== null && $line->unit_name !== '' ? ' '.$line->unit_name : '';
            $items[] = ['name' => $line->item_name, 'qty' => self::fa($line->qty).$unit];
        }

        return $items;
    }

    /** ارقام فارسی؛ برچسب برای پستچی و مشتری ایرانی است. */
    private static function fa(string|int $value): string
    {
        return strtr((string) $value, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }
}

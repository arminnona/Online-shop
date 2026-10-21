<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Pricing\PaymentType;
use App\Models\Order;
use App\Support\PdfFactory;
use App\Support\PdfImage;
use App\Support\PersianWords;
use App\Support\Settings;
use Morilog\Jalali\Jalalian;
use Mpdf\MpdfException;
use RuntimeException;

/**
 * فاکتور و پیش‌فاکتور PDF.
 *
 * mPDF و نه Chromium: شکل‌دهی حروف فارسی و راست‌به‌چپ را خودش انجام
 * می‌دهد و به مرورگر headless نیاز ندارد (ARCHITECTURE بخش ۲).
 *
 * **پیش‌فاکتور یا فاکتور؟** فقط یک کلمه در عنوان تفاوت است و همان یک
 * کلمه از خود سفارش درمی‌آید: سفارشی که پرداخت نشده پیش‌فاکتور می‌گیرد
 * (SPEC بخش ۱۶). دو قالب جدا یعنی هر تغییر باید دو جا انجام شود.
 *
 * همه مبالغ از **نسخه ثابت** سفارش می‌آیند و هیچ محاسبه‌ای اینجا
 * نمی‌شود. فاکتور، گزارشِ چیزی است که آن روز اتفاق افتاد؛ اگر خودش
 * حساب کند، فاکتور پارسال با نرخ مالیات امسال چاپ می‌شود.
 *
 * @see docs/SPEC.md بخش ۱۶ — docs/ARCHITECTURE.md بخش ۲
 */
final class InvoicePdf
{
    public function __construct(private readonly Settings $settings) {}

    /** HTML فاکتور پیش از تبدیل به PDF؛ تست‌ها محتوا را از همین می‌خوانند. */
    public function html(Order $order): string
    {
        return view('invoice', $this->data($order))->render();
    }

    /** محتوای PDF. */
    public function render(Order $order): string
    {
        $html = $this->html($order);

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4',
                'margin_top' => 12,
                'margin_bottom' => 14,
                'margin_left' => 12,
                'margin_right' => 12,
            ]);

            $pdf->SetTitle($this->title($order));
            $pdf->WriteHTML($html);

            return (string) $pdf->Output('', 'S');
        } catch (MpdfException $exception) {
            throw new RuntimeException(
                'ساخت فاکتور PDF ممکن نشد: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /**
     * چند فاکتور در **یک** فایل، هر کدام از صفحهٔ تازه.
     *
     * همان قالب تک‌فاکتور است و هیچ قاعدهٔ دومی ندارد: هر سفارش
     * پیش‌فاکتور یا فاکتور بودنش را از وضعیت پرداخت خودش می‌گیرد.
     * سود و حساب شرکا در قالب فاکتور اصلاً نیست، پس خروجی گروهی هم
     * چیزی از آن‌ها نشان نمی‌دهد.
     *
     * @param  iterable<Order>  $orders
     */
    public function renderMany(iterable $orders): string
    {
        try {
            $pdf = PdfFactory::make([
                'format' => 'A4',
                'margin_top' => 12,
                'margin_bottom' => 14,
                'margin_left' => 12,
                'margin_right' => 12,
            ]);

            $pdf->SetTitle('فاکتورها');

            $pdf->WriteHTML(view('invoices', ['pages' => $this->pages($orders)])->render());

            return (string) $pdf->Output('', 'S');
        } catch (MpdfException $exception) {
            throw new RuntimeException(
                'ساخت فاکتورهای گروهی PDF ممکن نشد: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /** بیشترین «وزن» فاکتوری که با فاکتور دیگر یک برگه را شریک می‌شود. */
    private const HALF_PAGE_MAX_WEIGHT = 4;

    /**
     * فاکتورها را به برگه می‌چیند: دو فاکتور کوتاه کنار هم، و فاکتور بلند
     * تنها در یک برگهٔ کامل — وگرنه نیمهٔ صفحه سرریز می‌شد.
     *
     * @param  iterable<Order>  $orders
     * @return list<array{full: bool, cards: list<array<string, mixed>>}>
     */
    private function pages(iterable $orders): array
    {
        $pages = [];
        $pending = null;

        foreach ($orders as $order) {
            $data = $this->data($order);

            // هر ردیف یک واحد؛ ردیف پکیج یک واحد اضافه برای فهرست اجزا.
            $weight = $order->lines->sum(fn ($line): int => $line->shares->count() > 1 ? 2 : 1);

            if ($weight > self::HALF_PAGE_MAX_WEIGHT) {
                $pages[] = ['full' => true, 'cards' => [$data]];

                continue;
            }

            if ($pending === null) {
                $pending = $data;

                continue;
            }

            $pages[] = ['full' => false, 'cards' => [$pending, $data]];
            $pending = null;
        }

        if ($pending !== null) {
            $pages[] = ['full' => false, 'cards' => [$pending]];
        }

        return $pages;
    }

    /** نام فایل پیشنهادی برای دانلود. */
    public function filename(Order $order): string
    {
        $prefix = $this->isProforma($order) ? 'proforma' : 'invoice';

        return sprintf('%s-%s.pdf', $prefix, $order->number);
    }

    /**
     * سفارشی که هیچ پرداخت تأییدشده‌ای ندارد، پیش‌فاکتور می‌گیرد.
     *
     * معیار «پرداخت کامل» نیست بلکه «هیچ پرداختی» است: سفارشی که نیمش
     * پرداخت شده، فاکتور واقعی دارد و مانده‌اش در خود فاکتور نوشته
     * می‌شود.
     */
    private function isProforma(Order $order): bool
    {
        return $order->paid_rial <= 0;
    }

    /** آدرس سایت فروشنده: تنظیم، و اگر خالی بود آدرس خود سامانه. */
    private function website(): string
    {
        $site = trim((string) $this->settings->get('brand.website'));

        if ($site === '') {
            $site = (string) config('app.url');
        }

        return (string) preg_replace('#^https?://#i', '', rtrim($site, '/'));
    }

    /**
     * اطلاعات واریز؛ فقط مقدارهای پرشده. خالی یعنی کادر پرداخت چاپ نمی‌شود.
     *
     * @return array<string, string>|null
     */
    private function bank(): ?array
    {
        $text = fn (string $key): string => trim((string) $this->settings->get($key));

        $card = $text('payment.card_number');

        $info = array_filter([
            'card_number' => $card === '' ? '' : implode('-', str_split($card, 4)),
            'card_holder' => $text('payment.card_holder'),
            'bank_name' => $text('payment.bank_name'),
            'account_number' => $text('payment.account_number'),
            'sheba' => $text('payment.sheba'),
        ], fn (string $value): bool => $value !== '');

        return $info === [] ? null : $info;
    }

    /** شرایط پرداخت سفارش: نقدی، یا چکی با تاریخ تسویه. */
    private function payTerms(Order $order): string
    {
        if ($order->payment_mode !== PaymentType::Cheque) {
            return 'نقدی';
        }

        $terms = 'چکی';

        if ($order->cheque_term_days !== null) {
            $terms .= sprintf(' — تاریخ تسویه %d روز پس از صدور', $order->cheque_term_days);
        }

        if ($order->cashPortionRial() > 0) {
            $terms .= sprintf(' (سهم نقدی %s تومان)', number_format((int) round($order->cashPortionRial() / 10)));
        }

        return $terms;
    }

    private function title(Order $order): string
    {
        return ($this->isProforma($order) ? 'پیش‌فاکتور ' : 'فاکتور فروش ')
            .$order->number;
    }

    /**
     * @return array<string, mixed>
     */
    private function data(Order $order): array
    {
        $order->loadMissing(['customer.user', 'lines.shares', 'group']);

        return [
            'order' => $order,
            'title' => $this->title($order),
            'isProforma' => $this->isProforma($order),

            // اطلاعات فروشنده از تنظیم‌ها می‌آید (SPEC بخش ۱۶).
            'seller' => [
                'name' => $this->settings->get('brand.name'),
                'national_id' => $this->settings->get('brand.national_id'),
                'economic_code' => $this->settings->get('brand.economic_code'),
                'address' => $this->settings->get('brand.address'),
                'phone' => $this->settings->get('brand.phone'),
                'postal_code' => $this->settings->get('brand.postal_code'),
                'website' => $this->website(),
            ],

            /*
             | لوگو (همان لوگوی تنظیمات) و مهر، با اندازهٔ دقیق میلی‌متر برای هر دو
             | نسخهٔ عادی و فشرده؛ دلیلش در `PdfImage`. کلید `''` عادی و `-c` فشرده است.
             */
            'logos' => [
                '' => PdfImage::fit((string) $this->settings->get('post.logo_path'), 38, 16),
                '-c' => PdfImage::fit((string) $this->settings->get('post.logo_path'), 26, 11),
            ],
            'stamps' => [
                '' => PdfImage::fit((string) $this->settings->get('invoice.stamp_path'), 30, 24),
                '-c' => PdfImage::fit((string) $this->settings->get('invoice.stamp_path'), 18, 13),
            ],

            // حساب‌های پرداخت: فقط روی پیش‌فاکتور چاپ می‌شود.
            'bank' => $this->isProforma($order) ? $this->bank() : null,
            'payTerms' => $this->payTerms($order),
            'amountWords' => PersianWords::number((int) round($order->total_rial / 10)).' تومان',
            'footerNote' => trim((string) $this->settings->get('invoice.footer_note')),
            'itemCount' => $order->lines->count(),

            'buyer' => [
                // نام فاکتوری، و اگر نبود نام حساب.
                'name' => $order->customer->invoice_name ?? $order->customer->user->displayName(),
                'national_id' => $order->customer->national_id,
                'economic_code' => $order->customer->economic_code,
                'mobile' => $order->customer->user->mobile,
            ],

            // تاریخ شمسی، همان‌جا که نمایش است.
            'placedAtJalali' => Jalalian::fromCarbon(
                $order->placed_at->toMutable()->setTimezone((string) config('shop.timezone', 'Asia/Tehran')),
            )
                ->format('Y/m/d H:i'),
        ];
    }
}

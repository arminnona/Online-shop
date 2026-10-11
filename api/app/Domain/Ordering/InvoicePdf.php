<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Support\Settings;
use Morilog\Jalali\Jalalian;
use Mpdf\Mpdf;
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

    /** محتوای PDF. */
    public function render(Order $order): string
    {
        $html = view('invoice', $this->data($order))->render();

        try {
            $pdf = new Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4',
                // راست‌به‌چپ در سطح سند: جدول‌ها و شماره صفحه هم باید
                // برگردند، نه فقط متن.
                'directionality' => 'rtl',
                'default_font' => 'dejavusans',
                'margin_top' => 12,
                'margin_bottom' => 14,
                'margin_left' => 12,
                'margin_right' => 12,
                'tempDir' => storage_path('app/mpdf'),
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
            ],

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

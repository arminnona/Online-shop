<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;
use App\Support\PdfFactory;
use Mpdf\MpdfException;
use RuntimeException;

/**
 * «خروجی پست»: برچسب نشانی برای بسته‌های پستی، چهارتا در هر برگه A4.
 *
 * بالای هر برچسب مشخصات **فرستنده** (ما) است و پایین آن **گیرنده**.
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
    public const PER_PAGE = 4;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  iterable<Order>  $orders
     */
    public function render(iterable $orders): string
    {
        $labels = [];

        foreach ($orders as $order) {
            $labels[] = $this->recipient($order);
        }

        $html = view('post-labels', [
            'sender' => $this->sender(),
            'logo' => $this->logoPath(),
            'pages' => array_chunk($labels, self::PER_PAGE),
        ])->render();

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4-L',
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

    public function filename(): string
    {
        return 'post-labels.pdf';
    }

    /**
     * @return array{name: string, address: string, phone: string, postal_code: string, national_id: string}
     */
    private function sender(): array
    {
        $pick = fn (string $post, string $brand = ''): string => trim((string) $this->settings->get($post))
            ?: ($brand !== '' ? trim((string) $this->settings->get($brand)) : '');

        return [
            'name' => $pick('post.sender_name', 'brand.name'),
            'address' => $pick('post.sender_address', 'brand.address'),
            'phone' => $pick('post.sender_phone', 'brand.phone'),
            'postal_code' => $pick('post.sender_postal_code'),
            'national_id' => $pick('post.sender_national_id', 'brand.national_id'),
        ];
    }

    /** مسیر فایل لوگو روی دیسک، یا null اگر آپلود نشده / پاک شده. */
    private function logoPath(): ?string
    {
        $relative = trim((string) $this->settings->get('post.logo_path'));

        if ($relative === '' || ! Storage::disk('media')->exists($relative)) {
            return null;
        }

        return Storage::disk('media')->path($relative);
    }

    /**
     * @return array{number: string, name: string, address: string, postal_code: string, phone: string}
     */
    private function recipient(Order $order): array
    {
        $order->loadMissing(['customer.user']);

        $address = implode('، ', array_filter([
            $order->ship_to_province,
            $order->ship_to_city,
            $order->ship_to_address,
        ], static fn (?string $part): bool => $part !== null && trim($part) !== ''));

        return [
            'number' => $order->number,
            'name' => (string) ($order->ship_to_name ?: $order->customer->user->displayName()),
            'address' => $address,
            'postal_code' => (string) $order->ship_to_postal_code,
            'phone' => (string) ($order->ship_to_phone ?: $order->customer->user->mobile),
        ];
    }
}

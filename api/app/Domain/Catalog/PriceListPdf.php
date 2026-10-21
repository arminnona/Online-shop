<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Support\PdfFactory;
use App\Support\PdfImage;
use App\Support\Settings;
use Carbon\Carbon;
use Morilog\Jalali\Jalalian;
use Mpdf\MpdfException;
use RuntimeException;

/**
 * لیست قیمت PDF: همان داده‌ی «لیست کالا» (`PriceListService`) روی یک جدول A4 افقی.
 *
 * مشتری‌ها همین را برای هم می‌فرستند، پس سرتیتر فروشگاه (لوگو، نام، تماس) و
 * تاریخ دارد. ستون‌های ماه تا ۶ ماه می‌آیند (بیشتر در عرض A4 جا نمی‌شود)، و
 * «سقف مدت» همیشه آخر است. قیمت‌ها به تومان و شامل مالیات‌اند.
 */
final class PriceListPdf
{
    /** بیشترین ستون ماه در PDF. */
    public const PDF_MONTHS = 6;

    /** سقف ردیف‌ها در یک فایل؛ بیشتر از این PDF بی‌معنا و سنگین می‌شود. */
    public const MAX_ROWS = 1000;

    public function __construct(
        private readonly PriceListService $list,
        private readonly Settings $settings,
    ) {}

    /** نام فایل پیشنهادی. */
    public function filename(): string
    {
        return 'price-list-'.now()->format('Ymd').'.pdf';
    }

    /**
     * @param  bool  $canViewCheque  بیننده قیمت چکی را می‌بیند؟ نه ⟵ ستون‌های چکی نمی‌آید.
     */
    public function render(?int $groupId, string $term, bool $onlyCheque, bool $canViewCheque): string
    {
        $html = $this->html($groupId, $term, $onlyCheque, $canViewCheque);

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4-L',
                'margin_top' => 10,
                'margin_bottom' => 12,
                'margin_left' => 10,
                'margin_right' => 10,
            ]);

            $pdf->SetTitle('لیست قیمت');
            $pdf->WriteHTML($html);

            return (string) $pdf->Output('', 'S');
        } catch (MpdfException $exception) {
            throw new RuntimeException(
                'ساخت لیست قیمت PDF ممکن نشد: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /** HTML پیش از تبدیل به PDF؛ تست‌ها محتوا را از همین می‌خوانند. */
    public function html(?int $groupId, string $term, bool $onlyCheque, bool $canViewCheque): string
    {
        $light = array_slice($this->list->lightList($groupId, $term, $onlyCheque), 0, self::MAX_ROWS);
        $rows = $this->list->present($light, $groupId, $canViewCheque);

        $months = $canViewCheque ? min($this->list->maxMonths($light), self::PDF_MONTHS) : 0;

        $placed = Jalalian::fromCarbon(Carbon::instance(now()->setTimezone((string) config('shop.timezone', 'Asia/Tehran'))));

        return view('price-list-pdf', [
            'rows' => $rows,
            'months' => $months,
            'showCheque' => $canViewCheque && $months > 0,
            'onlyCheque' => $onlyCheque,
            'term' => $term,
            'truncated' => count($light) >= self::MAX_ROWS,
            'dateJalali' => $placed->format('Y/m/d'),
            'brand' => [
                'name' => trim((string) $this->settings->get('brand.name')) ?: 'فروشگاه',
                'phone' => trim((string) $this->settings->get('brand.phone')),
                'website' => trim((string) $this->settings->get('brand.website')),
                'address' => trim((string) $this->settings->get('brand.address')),
            ],
            'logo' => PdfImage::fit((string) $this->settings->get('post.logo_path'), 34, 14),
        ])->render();
    }
}

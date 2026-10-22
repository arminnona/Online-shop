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
 * لیست قیمت PDF: همان داده و همان چیدمان صفحهٔ «لیست کالا» — گروه‌گروه بر اساس
 * برند (لوگو، نام و تعداد کالا)، و برای هر کالا عکس، نام و کد، قیمت و امکان خرید
 * چکی — روی A4 عمودی.
 *
 * مشتری‌ها همین را برای هم می‌فرستند، پس سرتیتر فروشگاه (لوگو، نام، تماس) و
 * تاریخ دارد. قیمت‌ها به تومان و شامل مالیات‌اند.
 */
final class PriceListPdf
{
    /** بیشترین ردیف زیر یک خانهٔ برند؛ بلندتر از یک صفحه نشود. */
    private const ROWS_PER_BLOCK = 10;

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
     * @param  bool  $canViewCheque  بیننده قیمت چکی را می‌بیند؟ (فقط امکان خرید چکی چاپ می‌شود)
     */
    public function render(?int $groupId, string $term, bool $onlyCheque, bool $canViewCheque): string
    {
        $html = $this->html($groupId, $term, $onlyCheque, $canViewCheque);

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4',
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
        // همان گروه‌بندی صفحهٔ «لیست کالا»: برند، بعد بی‌برندها، آخر پکیج‌ها.
        $all = $this->list->groupByBrand($this->list->lightList($groupId, $term, $onlyCheque));
        $light = array_slice($all, 0, self::MAX_ROWS);
        $rows = $this->list->withBrands(
            $this->list->present($light, $groupId, $canViewCheque, withPaths: true),
            $light,
            $all,
            withPaths: true,
        );

        $groups = [];

        foreach ($rows as $row) {
            $key = $row['brand'] !== null ? 'b:'.$row['brand']['name'] : ($row['type'] === 'package' ? 'pkg' : 'none');
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['key'] === $key) {
                $groups[$last]['rows'][] = $row;

                continue;
            }

            $groups[] = [
                'key' => $key,
                'label' => $row['brand']['name'] ?? ($row['type'] === 'package' ? 'پکیج‌ها' : 'سایر کالاها'),
                'count' => $row['brand']['count'] ?? null,
                'logo' => PdfImage::fit((string) ($row['brand']['logo_path'] ?? ''), 22, 16),
                'rows' => [$row],
            ];
        }

        foreach ($groups as &$group) {
            $group['count'] ??= count($group['rows']);

            foreach ($group['rows'] as &$row) {
                $row['thumb'] = PdfImage::fit((string) ($row['image_path'] ?? ''), 15, 15);
            }

            unset($row);
        }

        unset($group);

        /*
         | خانهٔ برند چند ردیف را می‌پوشاند (rowspan) و mPDF چنین خانه‌ای را بین دو
         | صفحه نمی‌شکند؛ پس گروه بلند تکه‌تکه می‌شود و هر تکه خانهٔ برند خودش را
         | دارد — همان‌طور که در صفحهٔ بعد دوباره نام برند دیده شود.
         */
        $chunks = [];

        foreach ($groups as $group) {
            foreach (array_chunk($group['rows'], self::ROWS_PER_BLOCK) as $rowsChunk) {
                $chunks[] = [...$group, 'rows' => $rowsChunk];
            }
        }

        $groups = $chunks;

        $placed = Jalalian::fromCarbon(Carbon::instance(now()->setTimezone((string) config('shop.timezone', 'Asia/Tehran'))));

        return view('price-list-pdf', [
            'groups' => $groups,
            'rowCount' => count($rows),
            'onlyCheque' => $onlyCheque,
            'term' => $term,
            'truncated' => count($light) >= self::MAX_ROWS,
            'dateJalali' => $placed->format('Y/m/d'),
            // بالای جدول فقط لوگو، نام، آدرس سایت و تلفن.
            'brand' => [
                'name' => trim((string) $this->settings->get('brand.name')) ?: 'فروشگاه',
                'phone' => trim((string) $this->settings->get('brand.phone')),
                'website' => trim((string) $this->settings->get('brand.website')),
            ],
            'logo' => PdfImage::fit((string) $this->settings->get('post.logo_path'), 48, 14),
        ])->render();
    }
}

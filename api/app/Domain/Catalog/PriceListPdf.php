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
 * لیست قیمت PDF: همان داده و همان چیدمان صفحهٔ «لیست کالا» — سرِ هر دسته یک
 * ردیف عنوان به رنگ تم، درون دسته برند به برند (لوگوی کوچک و نام)، و برای هر
 * کالا عکس، نام و کد، قیمت و امکان خرید چکی — روی A4 عمودی.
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
     * @param  list<array<string, mixed>>|null  $light  فهرست فیلترشدهٔ صفحه؛ null یعنی همه
     */
    public function render(?int $groupId, string $term, bool $onlyCheque, bool $canViewCheque, ?array $light = null): string
    {
        $html = $this->html($groupId, $term, $onlyCheque, $canViewCheque, $light);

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

    /**
     * HTML پیش از تبدیل به PDF؛ تست‌ها محتوا را از همین می‌خوانند.
     *
     * @param  list<array<string, mixed>>|null  $light  فهرست فیلترشده و مرتب صفحه؛ null یعنی همه با `term`/`onlyCheque`
     */
    public function html(?int $groupId, string $term, bool $onlyCheque, bool $canViewCheque, ?array $light = null): string
    {
        // همان گروه‌بندی صفحهٔ «لیست کالا»: دسته به دسته و درون آن برند.
        $all = $light ?? $this->list->groupByCategory($this->list->lightList($groupId, $term, $onlyCheque));
        $light = array_slice($all, 0, self::MAX_ROWS);
        $rows = $this->list->withBrands(
            $this->list->present($light, $groupId, $canViewCheque, withPaths: true),
            $light,
            $all,
            withPaths: true,
        );

        $groups = [];

        foreach ($rows as $index => $row) {
            $category = $light[$index]['category'] ?? null;
            $section = $row['type'] === 'package' ? 'pkg' : ($category !== null ? 'c:'.$category['id'] : 'none');
            $key = $section.'|'.($row['brand'] !== null ? 'b:'.$row['brand']['name'] : 'none');
            $row['thumb'] = PdfImage::fit((string) ($row['image_path'] ?? ''), 11, 11);
            $last = array_key_last($groups);

            if ($last !== null && $groups[$last]['key'] === $key) {
                $groups[$last]['rows'][] = $row;

                continue;
            }

            $groups[] = [
                'key' => $key,
                'section' => $section,
                'section_label' => $row['type'] === 'package' ? 'پکیج‌ها' : ($category['name'] ?? 'سایر کالاها'),
                'label' => $row['brand']['name'] ?? null,
                'logo' => PdfImage::fit((string) ($row['brand']['logo_path'] ?? ''), 11, 9),
                'rows' => [$row],
            ];
        }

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

        // عنوان دسته فقط سرِ اولین تکهٔ آن دسته، با تعداد کالاهای آن دسته.
        $previous = null;
        $sectionCounts = [];

        foreach ($groups as $group) {
            $sectionCounts[$group['section']] = ($sectionCounts[$group['section']] ?? 0) + count($group['rows']);
        }

        foreach ($chunks as &$chunk) {
            $chunk['section_count'] = $sectionCounts[$chunk['section']];
            $chunk['new_section'] = $chunk['section'] !== $previous;
            $previous = $chunk['section'];
        }

        unset($chunk);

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
            'color' => $color = $this->themeColor(),
            // زمینهٔ کم‌رنگ عنوان دسته: mPDF رنگ هشت‌رقمی (شفاف) نمی‌فهمد، پس با سفید ترکیب می‌شود.
            'tint' => $this->tint($color, 0.9),
            // خط دو طرف نام دسته، همان `bg-brand/40` صفحه.
            'line' => $this->tint($color, 0.6),
            'columns' => $this->headerColumns($color),
        ])->render();
    }

    /**
     * ستون‌های ردیف تیتر با پهنا و گرادیان هر خانه: همان گرادیان صفحه (از رنگ تم
     * در راست به تیرهٔ آن در چپ)، تکه‌تکه روی خانه‌ها چون mPDF پس‌زمینهٔ ردیف را
     * یک‌جا نمی‌کشد. تیرهٔ رنگ همان `--brand-deep` سایت است (۶۲٪ رنگ، ۳۸٪ سیاه).
     *
     * @return list<array{title: string, width: int|null, from: string, to: string}>
     */
    private function headerColumns(string $color): array
    {
        $deep = $this->shade($color, 0.38);
        $columns = [['برند', 22], ['کالا', null], ['توضیحات', 40], ['قیمت', 28], ['خرید اعتباری', 28]];
        $total = 190;
        $fixed = array_sum(array_filter(array_column($columns, 1)));
        $at = 0;
        $out = [];

        foreach ($columns as [$title, $width]) {
            $span = $width ?? ($total - $fixed);
            $out[] = [
                'title' => $title,
                'width' => $width,
                'from' => $this->mix($color, $deep, $at / $total),
                'to' => $this->mix($color, $deep, ($at + $span) / $total),
            ];
            $at += $span;
        }

        return $out;
    }

    /** ترکیب رنگ با سیاه؛ `$amount` بین ۰ و ۱. */
    private function shade(string $hex, float $amount): string
    {
        return $this->mix($hex, '#000000', $amount);
    }

    /** نقطه‌ای بین دو رنگ hex؛ `$t` صفر یعنی اولی. */
    private function mix(string $a, string $b, float $t): string
    {
        $out = '#';

        foreach ([1, 3, 5] as $at) {
            $x = (int) hexdec(substr($a, $at, 2));
            $y = (int) hexdec(substr($b, $at, 2));
            $out .= sprintf('%02x', (int) round($x + ($y - $x) * $t));
        }

        return $out;
    }

    /** ترکیب رنگ hex با سفید؛ `$amount` بین ۰ و ۱. */
    private function tint(string $hex, float $amount): string
    {
        $out = '#';

        foreach ([1, 3, 5] as $at) {
            $channel = (int) hexdec(substr($hex, $at, 2));
            $out .= sprintf('%02x', (int) round($channel + (255 - $channel) * $amount));
        }

        return $out;
    }

    /** رنگ تم فروشگاه (همان که سایت می‌گیرد)، برای عنوان دسته‌ها. */
    private function themeColor(): string
    {
        $color = (string) ($this->settings->get('theme.shop_color') ?: $this->settings->get('brand.primary_color'));

        return preg_match('/^#[0-9A-Fa-f]{6}$/', $color) === 1 ? $color : '#0b1f3a';
    }
}

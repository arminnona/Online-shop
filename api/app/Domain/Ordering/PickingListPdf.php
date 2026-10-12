<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Models\Order;
use Morilog\Jalali\Jalalian;
use App\Support\PdfFactory;
use Mpdf\MpdfException;
use RuntimeException;

/**
 * برگهٔ انبار: کالاهای سفارش‌های انتخاب‌شده، برای انباردار.
 *
 * دو بخش دارد:
 *
 *  ۱. **جمع کالاها** — هر کالا یک بار، با مجموع تعدادش در همهٔ سفارش‌ها.
 *     انباردار یکجا از قفسه برمی‌دارد و بعد بین سفارش‌ها پخش می‌کند؛
 *     بدون این بخش باید ده برگه را ورق بزند و خودش جمع بزند.
 *  ۲. **به تفکیک سفارش** — هر سفارش با شماره‌اش و فهرست کالا و تعدادش،
 *     دو ستون در هر برگه، تا چند سفارش کوچک یک برگه را نگیرند.
 *
 * فقط **کالای فیزیکی و تعداد** است: نه قیمت و نه سود و نه مشخصات مالی
 * مشتری، چون این برگه دست انباردار می‌افتد.
 *
 * پکیج به اجزایش باز می‌شود (همان `shares`)؛ انباردار «پکیج» برنمی‌دارد،
 * اجزایش را برمی‌دارد.
 */
final class PickingListPdf
{
    /**
     * @param  iterable<Order>  $orders
     */
    public function render(iterable $orders): string
    {
        $sheets = [];
        $totals = [];

        foreach ($orders as $order) {
            $order->loadMissing(['customer.user', 'lines.shares.product.unit']);

            $items = [];

            foreach ($order->lines as $line) {
                $shares = [];

                foreach ($line->shares as $share) {
                    $unit = $share->product?->unit?->name;

                    $shares[] = [
                        'name' => $share->product_name,
                        'qty' => $share->qty,
                        'unit' => $unit,
                    ];

                    $key = (string) $share->product_id;
                    $totals[$key] ??= [
                        'name' => $share->product_name,
                        'sku' => $share->product?->sku,
                        'unit' => $unit,
                        'qty' => 0,
                    ];
                    $totals[$key]['qty'] += $share->qty;
                }

                $items[] = [
                    'name' => $line->item_name,
                    'sku' => $line->item_sku,
                    'qty' => $line->qty,
                    'returned' => $line->returned_qty,
                    'unit' => $line->unit_name,
                    // پکیج یا کالایی که واحد فروشش با واحد پایه فرق دارد
                    'parts' => count($shares) > 1 || $line->base_qty !== $line->qty ? $shares : [],
                ];
            }

            $sheets[] = [
                'number' => $order->number,
                'customer' => $order->customer->user->displayName(),
                'note' => $order->customer_note,
                'items' => $items,
            ];
        }

        // جدول جمع کالاها اگر کوتاه باشد، صفحهٔ اول جای ۲ ردیف (۴ سفارش) هم دارد.
        $shareFirst = count($totals) <= self::SHARE_FIRST_PAGE_MAX_TOTALS;
        $pages = $this->pages($sheets, $shareFirst ? 2 : self::ROWS_PER_PAGE);

        uasort($totals, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        $html = view('picking-list', [
            'pages' => $pages,
            'shareFirst' => $shareFirst,
            'count' => count($sheets),
            'totals' => array_values($totals),
            'date' => Jalalian::now()->format('Y/m/d H:i'),
        ])->render();

        try {
            $pdf = PdfFactory::make([
                'format' => 'A4',
                'margin_top' => 8,
                'margin_bottom' => 8,
                'margin_left' => 8,
                'margin_right' => 8,
            ]);

            $pdf->SetTitle('برگه انبار');
            $pdf->WriteHTML($html);

            return (string) $pdf->Output('', 'S');
        } catch (MpdfException $exception) {
            throw new RuntimeException(
                'ساخت برگه انبار ممکن نشد: '.$exception->getMessage(),
                previous: $exception,
            );
        }
    }

    /** بیشترین ردیف کالا در کارت کوچک (نیم‌عرض). */
    private const SMALL_CARD_MAX_ITEMS = 4;

    /** تعداد ردیف کارت در هر برگه؛ هر ردیف دو کارت کوچک یا یک کارت بزرگ. */
    private const ROWS_PER_PAGE = 3;

    /** بیشترین تعداد کالا در جدول جمع که هنوز ۴ سفارش کنارش در صفحهٔ اول جا شود. */
    private const SHARE_FIRST_PAGE_MAX_TOTALS = 7;

    /**
     * سفارش‌ها را به برگه می‌چیند: حداکثر ۶ سفارش کوچک (۳ ردیف دوتایی) در هر
     * A4. سفارشی که کالایش زیاد است یک ردیف تمام‌عرض می‌گیرد تا چیزی بریده
     * نشود — انباردار نباید کالایی را به خاطر جا نشدن در کارت نبیند.
     *
     * @param  list<array<string, mixed>>  $sheets
     * @param  int  $firstPageRows  تعداد ردیف کارت در صفحهٔ اول
     * @return list<list<list<array<string, mixed>>>>  برگه ← ردیف ← کارت
     */
    private function pages(array $sheets, int $firstPageRows): array
    {
        $rows = [];
        $pending = null;

        foreach ($sheets as $sheet) {
            if (count($sheet['items']) > self::SMALL_CARD_MAX_ITEMS) {
                if ($pending !== null) {
                    $rows[] = [$pending];
                    $pending = null;
                }

                $rows[] = [$sheet + ['wide' => true]];

                continue;
            }

            if ($pending === null) {
                $pending = $sheet + ['wide' => false];

                continue;
            }

            $rows[] = [$pending, $sheet + ['wide' => false]];
            $pending = null;
        }

        if ($pending !== null) {
            $rows[] = [$pending];
        }

        // صفحهٔ اول ممکن است کوتاه‌تر باشد (جدول جمع کالاها بالایش است).
        $first = array_splice($rows, 0, $firstPageRows);

        return $first === [] ? [] : [$first, ...array_chunk($rows, self::ROWS_PER_PAGE)];
    }

    public function filename(): string
    {
        return 'picking-list.pdf';
    }
}

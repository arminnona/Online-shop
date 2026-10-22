{{--
    لیست قیمت: **همان جدول صفحهٔ «لیست کالا»** روی A4 عمودی — ستون برند در کنار
    (لوگو، نام و تعداد کالا؛ یک خانه برای همهٔ ردیف‌های آن برند)، عکس کالا، نام و
    کد کالا، قیمت، و امکان خرید چکی. بالایش فقط لوگو، نام، آدرس سایت و تلفن.

    قیمت‌ها به **تومان** (قرارداد سامانه). mPDF flex و grid نمی‌فهمد؛ همه‌چیز
    جدول است و انتخابگرها تک‌سطحی‌اند. گروهی که بین دو صفحه بیفتد، در صفحهٔ بعد
    خانهٔ برندش دوباره می‌آید (`PriceListPdf` گروه‌های بلند را تکه می‌کند).
--}}
@php
    $toman = static fn (int $rial): string => number_format((int) round($rial / 10));
    $fa = static fn (string|int $value): string => strtr((string) $value, ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']);
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>لیست قیمت</title>
    <style>
        body { font-family: vazir; font-size: 9.5pt; color: #1b2433; }
        table.head { width: 100%; border-collapse: collapse; border-bottom: 0.6mm solid #dde3ec; }
        td.lg { vertical-align: middle; padding: 0 0 3mm 4mm; }
        td.hd { vertical-align: middle; padding: 0 0 3mm 0; }
        div.brand { font-family: vaziratitr; font-size: 16pt; color: #1b2433; }
        div.contact { font-size: 9pt; color: #667085; }
        td.date { vertical-align: middle; text-align: left; padding: 0 0 3mm 0; font-size: 8.5pt; color: #667085; }

        table.t { width: 100%; border-collapse: collapse; margin-top: 4mm; border: 0.3mm solid #e4e8ee; }
        th.h { background-color: #f6f7f9; color: #667085; font-size: 8.5pt; padding: 3mm 2mm; text-align: center; border-bottom: 0.3mm solid #e4e8ee; }
        th.hb { background-color: #f1f3f5; border-left: 0.3mm solid #e4e8ee; }
        td.b { width: 34mm; background-color: #f6f7f9; border-left: 0.3mm solid #e4e8ee; border-bottom: 0.3mm solid #e4e8ee; text-align: center; vertical-align: middle; padding: 3mm 2mm; }
        div.bname { font-family: vaziratitr; font-size: 11pt; color: #1b2433; margin-top: 1.5mm; }
        span.bcount { background-color: #dff3ea; color: #146c43; font-size: 8pt; padding: 0.4mm 2.2mm; }
        div.blogo { width: 18mm; height: 18mm; background-color: #ffffff; border: 0.3mm solid #e4e8ee; }
        td.img { width: 19mm; padding: 2mm; text-align: center; vertical-align: middle; border-bottom: 0.2mm dashed #e4e8ee; }
        td.n { padding: 2mm; text-align: right; vertical-align: middle; border-bottom: 0.2mm dashed #e4e8ee; }
        td.c { padding: 2mm; text-align: center; vertical-align: middle; border-bottom: 0.2mm dashed #e4e8ee; }
        td.last { border-bottom: 0.3mm solid #e4e8ee; }
        span.name { font-size: 9.5pt; color: #1b2433; }
        span.muted { color: #667085; font-size: 7.5pt; }
        span.out { color: #b42318; font-size: 7.5pt; }
        span.yes { background-color: #dff3ea; color: #146c43; font-size: 8pt; padding: 0.5mm 2.6mm; }
        span.no { background-color: #f1f3f5; color: #667085; font-size: 8pt; padding: 0.5mm 2.6mm; }
        div.noimg { width: 15mm; height: 15mm; background-color: #f1f3f5; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            @if ($logo)
                <td class="lg" style="width: {{ $logo['width'] + 4 }}mm;">
                    <img src="{{ $logo['path'] }}" alt="" style="width: {{ $logo['width'] }}mm; height: {{ $logo['height'] }}mm;">
                </td>
            @endif
            <td class="hd">
                <div class="brand">{{ $brand['name'] }}</div>
                <div class="contact">
                    @if ($brand['website']) <span dir="ltr">{{ $brand['website'] }}</span> @endif
                    @if ($brand['website'] && $brand['phone']) &nbsp;|&nbsp; @endif
                    @if ($brand['phone']) تلفن: <span dir="ltr">{{ $brand['phone'] }}</span> @endif
                </div>
            </td>
            <td class="date">
                لیست کالا · {{ $dateJalali }}
                @if ($onlyCheque)<br>فقط کالاهای خرید اعتباری @endif
                @if ($term !== '')<br>جستجو: «{{ $term }}» @endif
                @if ($truncated)<br>{{ $fa($rowCount) }} ردیف اول @endif
            </td>
        </tr>
    </table>

    <table class="t">
        <thead>
            <tr>
                <th class="h hb">برند</th>
                <th class="h">عکس کالا</th>
                <th class="h" style="text-align: right;">نام کالا</th>
                <th class="h" style="width: 32mm;">قیمت (تومان)</th>
                <th class="h" style="width: 27mm;">امکان خرید چکی</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $group)
                @foreach ($group['rows'] as $index => $row)
                    @php $last = $index === count($group['rows']) - 1 ? ' last' : ''; @endphp
                    <tr>
                        @if ($index === 0)
                            <td class="b" rowspan="{{ count($group['rows']) }}">
                                @if ($group['logo'])
                                    <img src="{{ $group['logo']['path'] }}" alt="" style="width: {{ $group['logo']['width'] }}mm; height: {{ $group['logo']['height'] }}mm;">
                                @endif
                                <div class="bname">{{ $group['label'] }}</div>
                                <br><span class="bcount">{{ $fa($group['count']) }} کالا</span>
                            </td>
                        @endif
                        <td class="img{{ $last }}">
                            @if ($row['thumb'])
                                <img src="{{ $row['thumb']['path'] }}" alt="" style="width: {{ $row['thumb']['width'] }}mm; height: {{ $row['thumb']['height'] }}mm;">
                            @else
                                <div class="noimg"></div>
                            @endif
                        </td>
                        <td class="n{{ $last }}">
                            <span class="name">{{ $row['name'] }}</span>
                            @if ($row['sku'])
                                <br><span class="muted">کد کالا: <span dir="ltr">{{ $row['sku'] }}</span></span>
                            @endif
                            @if ($row['contents'])
                                <br><span class="muted">{{ implode('، ', array_map(fn (array $one): string => $one['name'].' × '.$fa($one['qty']), $row['contents'])) }}</span>
                            @endif
                            @if ($row['stock'] <= 0)
                                <br><span class="out">ناموجود</span>
                            @endif
                        </td>
                        <td class="c{{ $last }}"><strong>{{ $fa($toman($row['cash_rial'])) }}</strong></td>
                        <td class="c{{ $last }}">
                            @if ($row['cheque_available'])
                                <span class="yes">✓ دارد</span>
                            @else
                                <span class="no">× ندارد</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>

{{--
    لیست قیمت: **همان جدول صفحهٔ «لیست کالا»** روی A4 عمودی — سرِ هر دسته یک ردیف
    عنوان به رنگ تم، ستون برند (لوگوی کوچک و نام؛ یک خانه برای ردیف‌های آن برند در
    آن دسته)، عکس کالا، نام و کد کالا، قیمت، و امکان خرید چکی. بالایش فقط لوگو،
    نام، آدرس سایت و تلفن.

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
        th.h { color: #ffffff; font-family: vaziratitr; font-size: 9.5pt; padding: 2.6mm 2mm; text-align: center; white-space: nowrap; }
        td.cat { text-align: center; padding: 2mm 2mm; border-top: 0.3mm solid #e4e8ee; }
        table.catin { width: 100%; border-collapse: collapse; }
        td.catline { width: 30%; vertical-align: middle; padding: 0; }
        td.catlabel { text-align: center; vertical-align: middle; padding: 0 2mm; white-space: nowrap; font-family: vaziratitr; font-size: 9.5pt; }
        span.catcount { font-family: vazir; font-size: 7pt; color: #ffffff; padding: 0.3mm 2mm; }
        td.b { width: 22mm; background-color: #f6f7f9; border-left: 0.3mm solid #e4e8ee; border-top: 0.3mm solid #e4e8ee; text-align: center; vertical-align: middle; padding: 2mm 1.5mm; }
        div.bname { font-family: vaziratitr; font-size: 8pt; color: #1b2433; margin-top: 0.8mm; }
        td.x { padding: 1.6mm 2mm; text-align: center; vertical-align: middle; border-top: 0.3mm solid #e4e8ee; }
        td.item { text-align: right; }
        table.itemin { border-collapse: collapse; }
        td.thumb { width: 12mm; padding: 0 0 0 2mm; vertical-align: middle; }
        td.iname { text-align: right; vertical-align: middle; padding: 0; }
        td.note { width: 40mm; color: #667085; font-size: 7.5pt; }
        td.p { width: 28mm; }
        td.c { width: 28mm; }
        span.name { font-family: vaziratitr; font-size: 9pt; color: #1b2433; }
        span.muted { color: #667085; font-size: 7pt; }
        span.out { color: #e11d48; font-size: 7pt; }
        span.yes { background-color: #e3f4ec; color: #065f46; font-size: 7.5pt; padding: 0.6mm 2.6mm; }
        span.no { background-color: #f1f3f5; color: #667085; font-size: 7.5pt; padding: 0.6mm 2.6mm; }
        s.old { color: #98a2b3; font-size: 7pt; }
        strong.price { font-size: 9pt; color: #1b2433; }
        strong.sale { font-size: 9pt; color: #e11d48; }
        div.noimg { width: 11mm; height: 11mm; background-color: #f1f3f5; }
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
                @foreach ($columns as $column)
                    <th class="h" style="{{ $column['width'] ? 'width: '.$column['width'].'mm; ' : '' }}{{ $column['title'] === 'کالا' ? 'text-align: right; ' : '' }}background-color: {{ $column['from'] }}; background-image: linear-gradient(left, {{ $column['from'] }}, {{ $column['to'] }});">{{ $column['title'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($groups as $group)
                @if ($group['new_section'])
                    <tr>
                        <td class="cat" colspan="5" style="background-color: {{ $tint }};">
                            <table class="catin">
                                <tr>
                                    <td class="catline"><table width="100%" style="border-collapse: collapse;"><tr><td style="height: 2.2mm; font-size: 1pt; border-bottom: 0.25mm solid {{ $line }};">&nbsp;</td></tr><tr><td style="height: 2.2mm; font-size: 1pt;">&nbsp;</td></tr></table></td>
                                    <td class="catlabel" style="color: {{ $color }};">{{ $group['section_label'] }} &nbsp;<span class="catcount" style="background-color: {{ $color }};">{{ $fa($group['section_count']) }} کالا</span></td>
                                    <td class="catline"><table width="100%" style="border-collapse: collapse;"><tr><td style="height: 2.2mm; font-size: 1pt; border-bottom: 0.25mm solid {{ $line }};">&nbsp;</td></tr><tr><td style="height: 2.2mm; font-size: 1pt;">&nbsp;</td></tr></table></td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                @endif
                @foreach ($group['rows'] as $index => $row)
                    <tr>
                        @if ($index === 0)
                            <td class="b" rowspan="{{ count($group['rows']) }}">
                                @if ($group['logo'])
                                    <img src="{{ $group['logo']['path'] }}" alt="" style="width: {{ $group['logo']['width'] }}mm; height: {{ $group['logo']['height'] }}mm;">
                                @endif
                                <div class="bname">{{ $group['label'] ?? '—' }}</div>
                            </td>
                        @endif
                        <td class="x item">
                            <table class="itemin">
                                <tr>
                                    <td class="thumb">
                                        @if ($row['thumb'])
                                            <img src="{{ $row['thumb']['path'] }}" alt="" style="width: {{ $row['thumb']['width'] }}mm; height: {{ $row['thumb']['height'] }}mm;">
                                        @else
                                            <div class="noimg"></div>
                                        @endif
                                    </td>
                                    <td class="iname">
                                        <span class="name">{{ $row['name'] }}</span>
                                        @if ($row['contents'])
                                            <br><span class="muted">{{ implode('، ', array_map(fn (array $one): string => $one['name'].' × '.$fa($one['qty']), $row['contents'])) }}</span>
                                        @endif
                                        @if ($row['stock'] <= 0)
                                            <br><span class="out">ناموجود</span>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                        <td class="x note">{{ ($row['note'] ?? null) ?: '—' }}</td>
                        <td class="x p">
                            @if ($row['compare_at_rial'] !== null && $row['compare_at_rial'] > $row['cash_rial'])
                                <s class="old">{{ $fa($toman($row['compare_at_rial'])) }}</s><br>
                                <strong class="sale">{{ $fa($toman($row['cash_rial'])) }}</strong>
                            @else
                                <strong class="price">{{ $fa($toman($row['cash_rial'])) }}</strong>
                            @endif
                        </td>
                        <td class="x c">
                            @if ($row['cheque_available'])
                                <span class="yes">✓ دارد</span>
                            @else
                                <span class="no">✗ ندارد</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
</body>
</html>

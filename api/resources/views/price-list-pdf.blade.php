{{--
    لیست قیمت: جدول A4 افقی. قیمت‌ها به **تومان** (قرارداد سامانه). mPDF flex و grid
    نمی‌فهمد؛ همه‌چیز جدول است و انتخابگرها تک‌سطحی‌اند.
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
        table.head { width: 100%; border-collapse: collapse; border-bottom: 0.8mm solid #1f3a5f; }
        td.hd { vertical-align: middle; padding: 0 0 2.5mm 0; font-size: 9pt; color: #667085; }
        td.lg { vertical-align: middle; padding: 0 0 2.5mm 3mm; }
        div.brand { font-family: vaziratitr; font-size: 17pt; color: #1f3a5f; }
        td.doc { width: 60mm; background-color: #1f3a5f; color: #ffffff; text-align: center; padding: 2mm; }
        div.dt { font-family: vaziratitr; font-size: 14pt; color: #ffffff; }
        div.ds { font-size: 9pt; color: #d6e0ef; }
        div.note { margin-top: 2mm; font-size: 8.5pt; color: #667085; }

        table.t { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        th.h { background-color: #1f3a5f; color: #ffffff; font-size: 9pt; padding: 1.6mm 1.2mm; text-align: center; }
        td.c { font-size: 9pt; padding: 1.3mm 1.2mm; border-bottom: 0.2mm solid #dde3ec; text-align: center; vertical-align: middle; }
        td.n { font-size: 9pt; padding: 1.3mm 1.2mm; border-bottom: 0.2mm solid #dde3ec; text-align: right; }
        td.alt { background-color: #f6f8fb; }
        span.muted { color: #667085; font-size: 7.5pt; }
        span.out { color: #b42318; }
        span.chq { background-color: #0d9488; color: #ffffff; font-size: 7pt; padding: 0.2mm 1.2mm; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            @if ($logo)
                <td class="lg" style="width: {{ $logo['width'] + 3 }}mm;">
                    <img src="{{ $logo['path'] }}" alt="" style="width: {{ $logo['width'] }}mm; height: {{ $logo['height'] }}mm;">
                </td>
            @endif
            <td class="hd">
                <div class="brand">{{ $brand['name'] }}</div>
                {{ $brand['address'] }}
                @if ($brand['phone']) &nbsp;|&nbsp; تلفن: {{ $brand['phone'] }} @endif
                @if ($brand['website']) &nbsp;|&nbsp; <span dir="ltr">{{ $brand['website'] }}</span> @endif
            </td>
            <td class="doc">
                <div class="dt">لیست قیمت</div>
                <div class="ds">تاریخ: {{ $dateJalali }}</div>
            </td>
        </tr>
    </table>

    <div class="note">
        قیمت‌ها به تومان و شامل مالیات است.
        @if ($onlyCheque) فقط کالاهای خرید اعتباری. @endif
        @if ($term !== '') نتایج جستجوی «{{ $term }}». @endif
        @if ($showCheque) قیمت هر ماه، قیمت خرید با چک به همان مدت است. @endif
        @if ($truncated) فقط {{ $fa(count($rows)) }} ردیف اول آمده است. @endif
    </div>

    <table class="t">
        <thead>
            <tr>
                <th class="h" style="width: 7mm;">#</th>
                <th class="h" style="text-align: right;">کالا</th>
                <th class="h">موجودی</th>
                <th class="h">قیمت نقد</th>
                @if ($showCheque)
                    @for ($m = 1; $m <= $months; $m++)
                        <th class="h">{{ $fa($m) }} ماهه</th>
                    @endfor
                    <th class="h">سقف مدت</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $index => $row)
                @php $cls = $index % 2 === 1 ? ' alt' : ''; @endphp
                <tr>
                    <td class="c{{ $cls }}">{{ $fa($index + 1) }}</td>
                    <td class="n{{ $cls }}">
                        {{ $row['name'] }}
                        @if ($row['cheque_available']) <span class="chq">چک</span> @endif
                        <br><span class="muted">{{ $row['type'] === 'package' ? 'پکیج' : ($row['sku'] ?? '') }}@if ($row['unit_name']) · هر {{ $row['unit_name'] }}@endif</span>
                    </td>
                    <td class="c{{ $cls }}">
                        @if ($row['stock'] > 0) {{ $fa($row['stock']) }} @else <span class="out">ناموجود</span> @endif
                    </td>
                    <td class="c{{ $cls }}"><strong>{{ $fa($toman($row['cash_rial'])) }}</strong></td>
                    @if ($showCheque)
                        @for ($m = 0; $m < $months; $m++)
                            <td class="c{{ $cls }}">
                                @if (isset($row['cheque']['months'][$m])) {{ $fa($toman($row['cheque']['months'][$m]['price_rial'])) }} @else — @endif
                            </td>
                        @endfor
                        <td class="c{{ $cls }}">
                            @if ($row['cheque']) {{ $fa($toman($row['cheque']['max_price_rial'])) }}<br><span class="muted">({{ $fa($row['cheque']['max_days']) }} روز)</span> @else — @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>

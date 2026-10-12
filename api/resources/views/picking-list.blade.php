{{--
    برگهٔ انبار: اول «جمع کالاها»، بعد کارت هر سفارش (حداکثر ۶ در هر A4).

    فقط کالا و تعداد؛ نه قیمت، نه سود، نه مشخصات مالی. این برگه دست
    انباردار می‌افتد. هر کارت جای تیک مرحله‌ها و جای توضیحات دست‌نویس
    دارد. انتخابگرها تک‌سطحی‌اند چون mPDF انتخابگر چندسطحی روی سلول
    جدول را نادیده می‌گیرد.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>برگه انبار</title>
    <style>
        body { font-family: vazir; font-size: 12pt; color: #111827; }
        h1 { font-family: vaziratitr; font-size: 22pt; color: #1f3a5f; margin: 0; }
        .meta { color: #667085; font-size: 11pt; margin-bottom: 4mm; }

        table.tot { width: 100%; border-collapse: collapse; }
        td.th { background-color: #1f3a5f; color: #ffffff; font-size: 12pt; padding: 2mm 3mm; font-weight: bold; }
        td.tr { font-size: 13pt; padding: 1.6mm 3mm; border-bottom: 0.2mm solid #d5dbe5; }
        td.tz { font-size: 13pt; padding: 1.6mm 3mm; border-bottom: 0.2mm solid #d5dbe5; background-color: #f4f6fa; }
        td.tq { font-size: 15pt; font-weight: bold; text-align: center; white-space: nowrap; }
        td.tsku { font-size: 10pt; color: #667085; }

        table.rows { width: 100%; border-collapse: separate; border-spacing: 0 3mm; }
        td.slot { width: 50%; vertical-align: top; padding: 0 1.5mm; height: 90mm; }
        table.gap { width: 100%; height: 3mm; }

        table.card { width: 100%; table-layout: fixed; border-collapse: collapse; border: 0.4mm solid #1f3a5f; }
        td.ch { background-color: #1f3a5f; color: #ffffff; padding: 2mm 3mm; }
        span.cn { font-family: vaziratitr; font-size: 17pt; color: #ffffff; }
        span.cc { font-size: 12.5pt; color: #dbe5f3; }
        td.ci { padding: 0; vertical-align: top; border-left: 0.4mm solid #1f3a5f; border-right: 0.4mm solid #1f3a5f; }
        table.cols { width: 100%; border-collapse: collapse; }
        td.colcell { vertical-align: top; padding: 0; width: 50%; }
        table.items { width: 100%; border-collapse: collapse; }
        td.tk { width: 9mm; text-align: center; font-size: 15pt; padding: 1.6mm 1mm; border-bottom: 0.15mm solid #e3e8f0; }
        td.nm { font-size: 13pt; padding: 1.6mm 1mm; border-bottom: 0.15mm solid #e3e8f0; }
        td.qt { font-size: 14pt; font-weight: bold; text-align: center; white-space: nowrap; padding: 1.6mm 2mm; border-bottom: 0.15mm solid #e3e8f0; background-color: #f1f5fb; width: 26mm; }
        span.un { font-size: 10pt; font-weight: normal; color: #475467; }
        span.pt { font-size: 10pt; color: #667085; }
        div.pt { font-size: 10pt; color: #667085; }
        td.cs { padding: 0; border-top: 0.3mm solid #1f3a5f; border-left: 0.4mm solid #1f3a5f; border-right: 0.4mm solid #1f3a5f; }
        table.steps { width: 100%; border-collapse: collapse; }
        table.steps td { background-color: #eef2f8; text-align: center; font-size: 12pt; padding: 2mm 0.5mm; font-weight: bold; }
        span.stk { font-size: 18pt; font-weight: normal; }
        td.cw { border: 0.4mm solid #1f3a5f; padding: 1.5mm 3mm; vertical-align: top; }
        span.wl { font-size: 11pt; font-weight: bold; color: #667085; }
    </style>
</head>
<body>

<h1>برگه انبار</h1>
<div class="meta">تاریخ: {{ $date }} &nbsp;|&nbsp; تعداد سفارش: {{ $count }}</div>

<table class="tot">
    <tr>
        <td class="th" style="width: 9mm;"></td>
        <td class="th">کالا</td>
        <td class="th">کد</td>
        <td class="th" style="text-align: center;">جمع تعداد</td>
    </tr>
    @forelse ($totals as $i => $item)
        @php $z = $i % 2 === 1 ? 'tz' : 'tr'; @endphp
        <tr>
            <td class="{{ $z }}" style="text-align: center;">&#9744;</td>
            <td class="{{ $z }}">{{ $item['name'] }}</td>
            <td class="{{ $z }} tsku">{{ $item['sku'] ?: '—' }}</td>
            <td class="{{ $z }} tq">{{ number_format($item['qty']) }} {{ $item['unit'] }}</td>
        </tr>
    @empty
        <tr><td class="tr" colspan="4">کالایی نیست.</td></tr>
    @endforelse
</table>

@foreach ($pages as $pageIndex => $rows)
    {{-- جدول جمع کوتاه است: ردیف‌های اول زیرش در همان صفحه می‌نشینند. --}}
    @if (! ($shareFirst && $pageIndex === 0))
        <pagebreak />
    @else
        <div style="height: 4mm;"></div>
    @endif

    <table class="rows">
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $sheet)
                    <td class="slot" @if ($sheet['wide']) colspan="2" @endif>
                        @include('picking-card', ['sheet' => $sheet])
                    </td>
                @endforeach

                @if (count($row) === 1 && ! $row[0]['wide'])
                    <td class="slot">&nbsp;</td>
                @endif
            </tr>
        @endforeach
    </table>
@endforeach

</body>
</html>

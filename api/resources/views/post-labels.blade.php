{{--
    برچسب پست به شکل پاکت هوایی — سه‌تا در هر برگهٔ A4.

        ┌ حاشیهٔ راه‌راه قرمز و آبی ──────────────────────────────┐
        │ ┌───────────────────────────┬──────────────────────────┐ │
        │ │ گیرنده: آدرس              │          لوگو            │ │
        │ │ نام کامل                  │ ─────────────────────── │ │
        │ │ کدپستی، تلفن              │ نام فرستنده              │ │
        │ │ تاریخ سفارش               │ آدرس، کدپستی، تلفن       │ │
        │ │ ║║║ بارکد                 │ وب‌سایت                  │ │
        │ ├───────────────────────────┴──────────────────────────┤ │
        │ │ ۱- کالا تعداد:۴   ۲- کالا تعداد:۲                    │ │
        │ ├──────────────────────────────────────────────────────┤ │
        │ │ روش حمل و نقل: پست   │   شناسه سفارش: ۹۶۵۶           │ │
        │ └──────────────────────────────────────────────────────┘ │
        └──────────────────────────────────────────────────────────┘

    حاشیهٔ راه‌راه یک تصویر کوچکِ تکرارشونده است (`airmail-stripes.png`)
    روی پس‌زمینهٔ یک div با padding: mPDF گرادیان تکرارشونده نمی‌فهمد.

    mPDF فقط زیرمجموعهٔ کوچکی از CSS را می‌فهمد، پس چیدمان جدول است و
    انتخابگرها تک‌سطحی. جهت سند راست‌به‌چپ است: اولین ستون سمت راست.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>خروجی پست</title>
    <style>
        body { font-family: vazir; font-size: 10.5pt; color: #111111; }

        div.airmail {
            background-image: url("{{ $stripes }}");
            background-repeat: repeat;
            padding: 3.2mm;
            margin-bottom: 5mm;
            /* برچسب نصفه به صفحهٔ بعد نرود؛ کامل می‌رود. */
            page-break-inside: avoid;
        }

        table.label { width: 100%; border-collapse: collapse; background-color: #ffffff; border: 0.3mm solid #222222; }
        td.cell { border: 0.3mm solid #222222; padding: 2.5mm 4mm; vertical-align: top; }

        td.recipient { width: 56%; }
        td.sender { width: 44%; }

        /* فاصلهٔ خطوط روی خودِ سلول؛ mPDF فاصلهٔ divهای داخل سلول را نادیده می‌گیرد. */
        td.recipient { line-height: 1.75; }
        td.senderInfo { line-height: 1.75; }
        div.row { }
        b.lbl { font-weight: bold; }

        td.logo { text-align: center; vertical-align: middle; padding: 0 0 2mm 0; border-bottom: 0.25mm solid #888888; }
        td.senderInfo { padding-top: 2mm; }
        div.senderName { font-family: vaziratitr; font-size: 12.5pt; }

        div.barcode { text-align: center; margin-top: 2.5mm; }

        td.items { padding: 2.5mm 4mm; line-height: 1.7; }
        span.item { white-space: nowrap; }

        td.foot { padding: 2.5mm 4mm; }
        td.footPart { width: 50%; padding: 0 2mm; }
        td.footSplit { border-left: 0.25mm solid #222222; }
    </style>
</head>
<body>

@foreach ($pages as $labels)
    @foreach ($labels as $label)
        <div class="airmail">
            <table class="label">
                <tr>
                    {{-- ─── گیرنده ─── --}}
                    <td class="cell recipient">
                        <div class="row"><b class="lbl">گیرنده:</b> {{ $label['address'] }}</div>
                        <div class="row"><b class="lbl">نام کامل:</b> {{ $label['name'] }}</div>
                        @if ($label['postal_code'] !== '')
                            <div class="row"><b class="lbl">کدپستی:</b> {{ $label['postal_code'] }}</div>
                        @endif
                        <div class="row"><b class="lbl">تلفن:</b> <bdo dir="ltr">{{ $label['phone'] }}</bdo></div>
                        <div class="row"><b class="lbl">تاریخ سفارش:</b> {{ $label['date'] }}</div>
                        <div class="barcode">
                            <barcode code="{{ $label['number'] }}" type="C128B" size="0.55" height="0.75" />
                        </div>
                    </td>

                    {{-- ─── فرستنده ─── --}}
                    <td class="cell sender">
                        <table width="100%" style="border-collapse: collapse;">
                            @if ($logo)
                                <tr><td class="logo"><img src="{{ $logo['path'] }}" alt="" style="width: {{ $logo['width'] }}mm; height: {{ $logo['height'] }}mm;"></td></tr>
                            @endif
                            <tr>
                                <td class="senderInfo">
                                    <div class="senderName">{{ $sender['name'] }}</div>
                                    @if ($sender['address'] !== '')
                                        <div class="row"><b class="lbl">آدرس:</b> {{ $sender['address'] }}</div>
                                    @endif
                                    @if ($sender['postal_code'] !== '')
                                        <div class="row"><b class="lbl">کدپستی:</b> {{ $sender['postal_code'] }}</div>
                                    @endif
                                    @if ($sender['phone'] !== '')
                                        <div class="row"><b class="lbl">تلفن:</b> <bdo dir="ltr">{{ $sender['phone'] }}</bdo></div>
                                    @endif
                                    @if ($sender['website'] !== '')
                                        <div class="row"><b class="lbl">وب‌سایت:</b> <span dir="ltr">{{ $sender['website'] }}</span></div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                {{-- ─── کالاها ─── --}}
                <tr>
                    <td class="cell items" colspan="2">
                        @foreach ($label['items'] as $index => $item)
                            <span class="item">{{ strtr((string) ($index + 1), ['0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴', '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹']) }}- {{ $item['name'] }} تعداد:{{ $item['qty'] }}</span>@if (! $loop->last)&nbsp;&nbsp;&nbsp;&nbsp; @endif
                        @endforeach
                    </td>
                </tr>

                {{-- ─── روش ارسال و شناسه ─── --}}
                <tr>
                    <td class="cell foot" colspan="2">
                        <table width="100%" style="border-collapse: collapse;">
                            <tr>
                                <td class="footPart footSplit"><b class="lbl">روش حمل و نقل:</b> {{ $shipping }}</td>
                                <td class="footPart"><b class="lbl">شناسه سفارش:</b> {{ $label['number_fa'] }}</td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </div>
    @endforeach

    @if (! $loop->last)
        <pagebreak />
    @endif
@endforeach

</body>
</html>

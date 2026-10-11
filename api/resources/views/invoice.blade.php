{{--
    قالب فاکتور و پیش‌فاکتور.

    تنها قالب Blade این پروژه است و بودنش استثنا دارد: بقیه رابط کاربری
    در Next.js است، ولی PDF باید سمت سرور ساخته شود (ARCHITECTURE بخش ۲).

    CSS اینجا ساده و درون‌خطی است چون mPDF زیرمجموعه کوچکی از CSS را
    می‌فهمد: flexbox و grid کار نمی‌کنند و چیدمان با جدول انجام می‌شود.

    مبالغ به **تومان** نمایش داده می‌شوند (قرارداد کل سامانه) و تبدیل
    همین‌جا انجام می‌شود، چون این نقطه نمایش است.

    @see docs/SPEC.md بخش ۱۶
--}}
@php
    /** ریال → تومان با جداکننده هزارگان. */
    $toman = static fn (int $rial): string => number_format((int) round($rial / 10));

    $vatPercent = rtrim(rtrim(number_format($order->vat_rate_bp / 100, 2, '.', ''), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: dejavusans, sans-serif; font-size: 9pt; color: #111; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        .muted { color: #555; }
        .small { font-size: 8pt; }

        table { width: 100%; border-collapse: collapse; }
        .parties td { vertical-align: top; width: 50%; padding: 0 0 3mm; }

        .box { border: 0.3mm solid #999; padding: 2mm; }
        .box-title { font-weight: bold; margin-bottom: 1mm; }

        .lines { margin-top: 3mm; }
        .lines th, .lines td { border: 0.2mm solid #aaa; padding: 1.5mm; }
        .lines th { background: #eee; font-size: 8pt; }
        .num { text-align: center; }

        .totals { margin-top: 3mm; width: 70mm; margin-right: auto; }
        .totals td { padding: 1mm 2mm; border-bottom: 0.2mm solid #ddd; }
        .totals .grand td { font-weight: bold; border-top: 0.4mm solid #666; border-bottom: none; }

        .note { margin-top: 4mm; }
        .stamp { margin-top: 8mm; }
        .stamp td { height: 18mm; vertical-align: top; width: 50%; padding: 2mm; border: 0.2mm solid #bbb; }
    </style>
</head>
<body>

<h1>{{ $title }}</h1>
<p class="muted small">تاریخ: {{ $placedAtJalali }} &nbsp;|&nbsp; شماره سفارش: {{ $order->number }}</p>

@if ($isProforma)
    {{-- پیش‌فاکتور سند پرداخت نیست؛ باید روی کاغذ هم پیدا باشد. --}}
    <p class="small"><strong>این سند پیش‌فاکتور است و سند پرداخت نیست.</strong></p>
@endif

<table class="parties">
    <tr>
        <td>
            <div class="box">
                <div class="box-title">فروشنده</div>
                <div>{{ $seller['name'] ?: '—' }}</div>
                @if ($seller['national_id'])<div class="small">شناسه ملی: {{ $seller['national_id'] }}</div>@endif
                @if ($seller['economic_code'])<div class="small">کد اقتصادی: {{ $seller['economic_code'] }}</div>@endif
                @if ($seller['address'])<div class="small">{{ $seller['address'] }}</div>@endif
                @if ($seller['phone'])<div class="small">تلفن: {{ $seller['phone'] }}</div>@endif
            </div>
        </td>
        <td>
            <div class="box">
                <div class="box-title">خریدار</div>
                <div>{{ $buyer['name'] }}</div>
                @if ($buyer['national_id'])<div class="small">شناسه/کد ملی: {{ $buyer['national_id'] }}</div>@endif
                @if ($buyer['economic_code'])<div class="small">کد اقتصادی: {{ $buyer['economic_code'] }}</div>@endif
                <div class="small">موبایل: {{ $buyer['mobile'] }}</div>
                @if ($order->ship_to_address)
                    <div class="small">
                        نشانی: {{ $order->ship_to_province }}، {{ $order->ship_to_city }}،
                        {{ $order->ship_to_address }}
                    </div>
                @endif
            </div>
        </td>
    </tr>
</table>

{{--
    مبلغ بدون مالیات و مالیات هر ردیف **جدا** نوشته می‌شوند، چون
    قیمت‌های سایت شامل مالیات‌اند و فاکتور باید تفکیکش را نشان بدهد
    (SPEC بخش ۱۶).
--}}
<table class="lines">
    <thead>
        <tr>
            <th class="num">#</th>
            <th>شرح کالا</th>
            <th class="num">تعداد</th>
            <th class="num">واحد</th>
            <th class="num">قیمت واحد</th>
            <th class="num">مبلغ بدون مالیات</th>
            <th class="num">مالیات ({{ $vatPercent }}٪)</th>
            <th class="num">مبلغ کل</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->lines as $index => $line)
            <tr>
                <td class="num">{{ $index + 1 }}</td>
                <td>
                    {{ $line->item_name }}
                    @if ($line->item_sku)<span class="muted small">({{ $line->item_sku }})</span>@endif

                    @if ($line->shares->count() > 1)
                        {{-- پکیج: اجزا و مالیات هرکدام جدا دیده می‌شوند. --}}
                        <div class="small muted">
                            @foreach ($line->shares as $share)
                                {{ $share->product_name }} ×{{ $share->qty }}@if (! $loop->last), @endif
                            @endforeach
                        </div>
                    @endif
                </td>
                <td class="num">
                    {{ number_format($line->qty) }}
                    @if ($line->returned_qty > 0)
                        <div class="small muted">مرجوعی: {{ number_format($line->returned_qty) }} — خالص: {{ number_format($line->qty - $line->returned_qty) }}</div>
                    @endif
                </td>
                <td class="num">{{ $line->unit_name ?: '—' }}</td>
                <td class="num">{{ $toman($line->unitPriceForUnitRial()) }}</td>
                <td class="num">{{ $toman($line->net_rial) }}</td>
                <td class="num">{{ $toman($line->vat_rial) }}</td>
                <td class="num">{{ $toman($line->gross_rial) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<table class="totals">
    <tr>
        <td>جمع بدون مالیات</td>
        <td class="num">{{ $toman($order->items_net_rial) }}</td>
    </tr>
    <tr>
        <td>ارزش افزوده</td>
        <td class="num">{{ $toman($order->vat_rial) }}</td>
    </tr>
    <tr>
        <td>هزینه ارسال</td>
        <td class="num">{{ $toman($order->shipping_rial) }}</td>
    </tr>
    @if ($order->credit_used_rial > 0)
        <tr>
            <td>اعتبار استفاده‌شده</td>
            <td class="num">−{{ $toman($order->credit_used_rial) }}</td>
        </tr>
    @endif
    <tr class="grand">
        <td>مبلغ قابل پرداخت</td>
        <td class="num">{{ $toman($order->total_rial) }} تومان</td>
    </tr>
    @if ($order->paid_rial > 0)
        <tr>
            <td>پرداخت‌شده</td>
            <td class="num">{{ $toman($order->paid_rial) }}</td>
        </tr>
        <tr>
            <td>مانده</td>
            <td class="num">{{ $toman($order->outstandingRial()) }}</td>
        </tr>
    @endif
</table>

@if ($order->earned_credit_rial > 0)
    <p class="note small">
        اعتبار این خرید: {{ $toman($order->earned_credit_rial) }} تومان —
        پس از تحویل و تسویه کامل قابل استفاده می‌شود.
    </p>
@endif

@if ($order->customer_note)
    <p class="note small">یادداشت خریدار: {{ $order->customer_note }}</p>
@endif

<table class="stamp">
    <tr>
        <td class="small muted">مهر و امضای فروشنده</td>
        <td class="small muted">امضای خریدار</td>
    </tr>
</table>

</body>
</html>

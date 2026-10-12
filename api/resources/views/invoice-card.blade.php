{{--
    یک فاکتور یا پیش‌فاکتور — طراحی مشترک تک‌برگی و گروهی.

    `$compact` برای خروجی گروهی است که دو فاکتور در یک A4 می‌نشینند:
    همان طرح، با قلم و فاصلهٔ کوچک‌تر. مبالغ به **تومان** نمایش داده
    می‌شوند (قرارداد سامانه) و تبدیل همین‌جاست چون نقطهٔ نمایش است.

    mPDF flex و grid نمی‌فهمد؛ همه‌چیز جدول است. سود و حساب شرکا در هیچ
    جای این طرح نمی‌آید.

    @see docs/SPEC.md بخش ۱۶
--}}
@php
    $toman = static fn (int $rial): string => number_format((int) round($rial / 10));
    $vatPercent = rtrim(rtrim(number_format($order->vat_rate_bp / 100, 2, '.', ''), '0'), '.');
    $c = $compact ?? false;
    $s = $c ? '-c' : '';
@endphp
<div class="inv{{ $s }}">
    <table class="head{{ $s }}">
        <tr>
            <td>
                <div class="brand{{ $s }}">{{ $seller['name'] ?: 'فروشگاه' }}</div>
                <div class="muted{{ $s }} sm{{ $s }}">
                    @if ($seller['national_id']) شناسه ملی: {{ $seller['national_id'] }} @endif
                    @if ($seller['economic_code']) &nbsp;|&nbsp; کد اقتصادی: {{ $seller['economic_code'] }} @endif
                </div>
                <div class="muted{{ $s }} sm{{ $s }}">
                    {{ $seller['address'] }}
                    @if ($seller['phone']) &nbsp;|&nbsp; تلفن: {{ $seller['phone'] }} @endif
                </div>
            </td>
            <td class="doc{{ $s }}">
                <div class="t{{ $s }}">{{ $isProforma ? 'پیش‌فاکتور' : 'فاکتور فروش' }}</div>
                <div class="s{{ $s }}">شماره: {{ $order->number }}</div>
                <div class="s{{ $s }}">تاریخ: {{ $placedAtJalali }}</div>
            </td>
        </tr>
    </table>

    @if ($isProforma)
        <div class="proforma{{ $s }} sm{{ $s }}">این سند پیش‌فاکتور است و سند پرداخت نیست.</div>
    @endif

    <table class="parties{{ $s }}">
        <tr>
            <td style="padding-left: {{ $c ? '1mm' : '2mm' }};">
                <table class="box{{ $s }}">
                    <tr><td class="box-title{{ $s }}">خریدار</td></tr>
                    <tr><td class="box-body{{ $s }}">
                        <strong>{{ $buyer['name'] }}</strong>
                        <div class="sm{{ $s }}">موبایل: {{ $buyer['mobile'] }}</div>
                        @if ($buyer['national_id'])<div class="sm{{ $s }}">شناسه/کد ملی: {{ $buyer['national_id'] }}</div>@endif
                        @if ($buyer['economic_code'])<div class="sm{{ $s }}">کد اقتصادی: {{ $buyer['economic_code'] }}</div>@endif
                    </td></tr>
                </table>
            </td>
            <td style="padding-right: {{ $c ? '1mm' : '2mm' }};">
                <table class="box{{ $s }}">
                    <tr><td class="box-title{{ $s }}">نشانی تحویل</td></tr>
                    <tr><td class="box-body{{ $s }}">
                        @if ($order->ship_to_address)
                            {{ $order->ship_to_province }}، {{ $order->ship_to_city }}، {{ $order->ship_to_address }}
                            @if ($order->ship_to_postal_code)<div class="sm{{ $s }}">کد پستی: {{ $order->ship_to_postal_code }}</div>@endif
                        @else
                            <span class="muted{{ $s }}">—</span>
                        @endif
                    </td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- مبلغ بدون مالیات و مالیات هر ردیف جدا نوشته می‌شوند (SPEC بخش ۱۶). --}}
    <table class="lines{{ $s }}">
        <thead>
            <tr>
                <th class="num{{ $s }}" style="width: 6mm;">#</th>
                <th>شرح کالا</th>
                <th class="num{{ $s }}">تعداد</th>
                <th class="num{{ $s }}">قیمت واحد</th>
                <th class="num{{ $s }}">بدون مالیات</th>
                <th class="num{{ $s }}">مالیات ({{ $vatPercent }}٪)</th>
                <th class="num{{ $s }}">مبلغ کل</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($order->lines as $index => $line)
                <tr class="{{ $index % 2 === 1 ? 'alt'.$s : '' }}">
                    <td class="num{{ $s }}">{{ $index + 1 }}</td>
                    <td>
                        {{ $line->item_name }}
                        @if ($line->item_sku)<span class="muted{{ $s }} sm{{ $s }}">({{ $line->item_sku }})</span>@endif

                        @if ($line->shares->count() > 1)
                            <div class="sm{{ $s }} muted{{ $s }}">
                                @foreach ($line->shares as $share)
                                    {{ $share->product_name }} ×{{ $share->qty }}@if (! $loop->last)، @endif
                                @endforeach
                            </div>
                        @endif
                    </td>
                    <td class="num{{ $s }}">
                        {{ number_format($line->qty) }} {{ $line->unit_name }}
                        @if ($line->returned_qty > 0)
                            <div class="sm{{ $s }} muted{{ $s }}">مرجوعی: {{ number_format($line->returned_qty) }}</div>
                        @endif
                    </td>
                    <td class="num{{ $s }}">{{ $toman($line->unitPriceForUnitRial()) }}</td>
                    <td class="num{{ $s }}">{{ $toman($line->net_rial) }}</td>
                    <td class="num{{ $s }}">{{ $toman($line->vat_rial) }}</td>
                    <td class="num{{ $s }}">{{ $toman($line->gross_rial) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="bottom{{ $s }}">
        <tr>
            <td class="bt{{ $s }}">
                @if ($order->customer_note)
                    <div class="sm{{ $s }} muted{{ $s }}">یادداشت خریدار: {{ $order->customer_note }}</div>
                @endif
                @if ($order->earned_credit_rial > 0)
                    <div class="sm{{ $s }} muted{{ $s }}">
                        اعتبار این خرید: {{ $toman($order->earned_credit_rial) }} تومان — پس از تحویل و تسویه کامل قابل استفاده می‌شود.
                    </div>
                @endif
            </td>
            <td class="bt{{ $s }}" style="width: {{ $c ? '62mm' : '75mm' }};">
                <table class="totals{{ $s }}">
                    <tr><td>جمع بدون مالیات</td><td class="num{{ $s }}">{{ $toman($order->items_net_rial) }}</td></tr>
                    <tr><td>ارزش افزوده</td><td class="num{{ $s }}">{{ $toman($order->vat_rial) }}</td></tr>
                    <tr><td>هزینه ارسال</td><td class="num{{ $s }}">{{ $toman($order->shipping_rial) }}</td></tr>
                    @if ($order->credit_used_rial > 0)
                        <tr><td>اعتبار استفاده‌شده</td><td class="num{{ $s }}">−{{ $toman($order->credit_used_rial) }}</td></tr>
                    @endif
                    <tr class="grand{{ $s }}"><td>مبلغ قابل پرداخت</td><td class="num{{ $s }}">{{ $toman($order->total_rial) }} تومان</td></tr>
                    @if ($order->paid_rial > 0)
                        <tr><td>پرداخت‌شده</td><td class="num{{ $s }}">{{ $toman($order->paid_rial) }}</td></tr>
                        <tr class="rest{{ $s }}"><td>مانده</td><td class="num{{ $s }}">{{ $toman($order->outstandingRial()) }}</td></tr>
                    @endif
                </table>
            </td>
        </tr>
    </table>

    <table class="sign{{ $s }}">
        <tr>
            <td class="sm{{ $s }}">مهر و امضای فروشنده</td>
            <td class="sm{{ $s }}">امضای خریدار</td>
        </tr>
    </table>
</div>

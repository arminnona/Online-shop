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
    $logo = $logos[$s] ?? null;
    $stamp = $stamps[$s] ?? null;
@endphp
<div class="inv{{ $s }}">
    <table class="head{{ $s }}">
        <tr>
            {{-- لوگو با اندازهٔ دقیق میلی‌متر (`PdfImage`): mPDF به max-width اعتنا نمی‌کند. --}}
            @if ($logo)
                <td class="lg{{ $s }}" style="width: {{ $logo['width'] + 3 }}mm;">
                    <img src="{{ $logo['path'] }}" alt="" style="width: {{ $logo['width'] }}mm; height: {{ $logo['height'] }}mm;">
                </td>
            @endif
            <td>
                <div class="brand{{ $s }}">{{ $seller['name'] ?: 'فروشگاه' }}</div>
                <div class="muted{{ $s }} sm{{ $s }}">
                    @if ($seller['national_id']) شناسه ملی: {{ $seller['national_id'] }} @endif
                    @if ($seller['economic_code']) &nbsp;|&nbsp; کد اقتصادی: {{ $seller['economic_code'] }} @endif
                </div>
                <div class="muted{{ $s }} sm{{ $s }}">
                    {{ $seller['address'] }}
                    @if ($seller['postal_code']) &nbsp;|&nbsp; کد پستی: {{ $seller['postal_code'] }} @endif
                </div>
                <div class="muted{{ $s }} sm{{ $s }}">
                    @if ($seller['phone']) تلفن: {{ $seller['phone'] }} @endif
                    @if ($seller['website']) &nbsp;|&nbsp; <span dir="ltr">{{ $seller['website'] }}</span> @endif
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

    <table class="info{{ $s }}">
        <tr>
            <td>شرایط پرداخت: <strong>{{ $payTerms }}</strong></td>
            <td>تعداد اقلام: <strong>{{ $itemCount }}</strong> ردیف</td>
            @if ($isProforma && $order->payment_due_at)
                <td>مهلت پرداخت: <strong>{{ \Morilog\Jalali\Jalalian::fromCarbon($order->payment_due_at->toMutable()->setTimezone((string) config('shop.timezone', 'Asia/Tehran')))->format('Y/m/d H:i') }}</strong></td>
            @endif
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
                <div class="words{{ $s }} sm{{ $s }}">مبلغ به حروف: <strong>{{ $amountWords }}</strong></div>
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
                    {{-- فاکتور فقط محاسبهٔ اطلاعات است؛ پرداخت‌شده و مانده در آن نمی‌آید. --}}
                    <tr class="grand{{ $s }}"><td>مبلغ کل فاکتور</td><td class="num{{ $s }}">{{ $toman($order->total_rial) }} تومان</td></tr>
                </table>
            </td>
        </tr>
    </table>

    @if ($bank)
        @if ($c)
            {{-- نسخهٔ فشرده: همهٔ اطلاعات واریز در یک سطر، تا نیمهٔ برگه سرریز نشود. --}}
            <table class="bank{{ $s }}">
                <tr><td class="sm{{ $s }}">
                    <strong>واریز:</strong>
                    @if (! empty($bank['card_number'])) کارت <span dir="ltr">{{ $bank['card_number'] }}</span>@if (! empty($bank['card_holder'])) ({{ $bank['card_holder'] }})@endif @endif
                    @if (! empty($bank['account_number'])) &nbsp;|&nbsp; حساب <span dir="ltr">{{ $bank['account_number'] }}</span> @endif
                    @if (! empty($bank['sheba'])) &nbsp;|&nbsp; شبا <span dir="ltr">{{ $bank['sheba'] }}</span> @endif
                </td></tr>
            </table>
        @else
        <table class="bank{{ $s }}">
            <tr><td class="bank-title{{ $s }}" colspan="2">اطلاعات واریز (پیش‌فاکتور)</td></tr>
            @if (! empty($bank['card_number']))
                <tr><td>شمارهٔ کارت</td><td dir="ltr" style="text-align: right;"><strong>{{ $bank['card_number'] }}</strong>@if (! empty($bank['card_holder'])) &nbsp; ({{ $bank['card_holder'] }})@endif</td></tr>
            @endif
            @if (! empty($bank['bank_name']))
                <tr><td>بانک</td><td>{{ $bank['bank_name'] }}</td></tr>
            @endif
            @if (! empty($bank['account_number']))
                <tr><td>شمارهٔ حساب</td><td dir="ltr" style="text-align: right;"><strong>{{ $bank['account_number'] }}</strong></td></tr>
            @endif
            @if (! empty($bank['sheba']))
                <tr><td>شمارهٔ شبا</td><td dir="ltr" style="text-align: right;"><strong>{{ $bank['sheba'] }}</strong></td></tr>
            @endif
        </table>
        @endif
    @endif

    @if ($footerNote)
        <div class="note{{ $s }} sm{{ $s }}">{{ $footerNote }}</div>
    @endif

    <table class="sign{{ $s }}">
        <tr>
            <td class="sm{{ $s }}">
                مهر و امضای فروشنده
                @if ($stamp)
                    <div class="stamp{{ $s }}"><img src="{{ $stamp['path'] }}" alt="" style="width: {{ $stamp['width'] }}mm; height: {{ $stamp['height'] }}mm;"></div>
                @endif
            </td>
            <td class="sm{{ $s }}">امضای خریدار</td>
        </tr>
    </table>
</div>

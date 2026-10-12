{{--
    کارت یک سفارش در برگهٔ انبار.

    بالا: شمارهٔ سفارش (درشت) و نام مشتری. وسط: کالاها با تعداد درشت.
    پایین: سه خانهٔ تیک (جمع‌آوری، بسته‌بندی، آماده ارسال) و جای
    توضیحات دست‌نویس. کارت «پهن» کالاها را در دو ستون می‌چیند.
--}}
@php
    $items = $sheet['items'];
    $columns = $sheet['wide'] ? array_chunk($items, (int) ceil(max(1, count($items)) / 2)) : [$items];

    // جای توضیحات هرچه از ارتفاع کارت (۸۸ میلی‌متر) پس از سربرگ، ردیف‌ها و
    // نوار مرحله‌ها می‌ماند.
    $itemRows = max(1, (int) ceil(count($items) / ($sheet['wide'] ? 2 : 1)));
    $notesHeight = max(14, 88 - 27 - (int) round(10.5 * $itemRows));
@endphp
<table class="card">
    <tr>
        <td class="ch">
            <span class="cn">{{ $sheet['number'] }}</span>
            <span class="cc"> &nbsp;{{ $sheet['customer'] }}</span>
        </td>
    </tr>
    <tr>
        <td class="ci">
            <table class="cols">
                <tr>
                    @foreach ($columns as $column)
                        <td class="colcell">
                            <table class="items">
                                @foreach ($column as $item)
                                    <tr>
                                        <td class="tk">&#9744;</td>
                                        <td class="nm">
                                            {{ $item['name'] }}
                                            @if ($item['returned'] > 0)<span class="pt">(مرجوعی {{ number_format($item['returned']) }})</span>@endif
                                            @if ($item['parts'] !== [])
                                                <div class="pt">
                                                    @foreach ($item['parts'] as $part)
                                                        {{ $part['name'] }} ×{{ number_format($part['qty']) }}@if (! $loop->last)، @endif
                                                    @endforeach
                                                </div>
                                            @endif
                                        </td>
                                        <td class="qt">{{ number_format($item['qty']) }} <span class="un">{{ $item['unit'] }}</span></td>
                                    </tr>
                                @endforeach
                            </table>
                        </td>
                    @endforeach
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="cs">
            <table class="steps">
                <tr>
                    <td><span class="stk">&#9744;</span> جمع‌آوری</td>
                    <td><span class="stk">&#9744;</span> بسته‌بندی</td>
                    <td><span class="stk">&#9744;</span> آماده ارسال</td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
        <td class="cw" style="height: {{ $notesHeight }}mm;">
            <span class="wl">توضیحات:</span>
            @if ($sheet['note'])<span class="pt"> مشتری: {{ $sheet['note'] }}</span>@endif
        </td>
    </tr>
</table>

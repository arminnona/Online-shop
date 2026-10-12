{{--
    برچسب پست — چهارتا در هر برگهٔ A4 افقی (دو ستون، دو ردیف).

    هر برچسب چهار قسمت دارد (از راست به چپ):

        بالا:  [ جای لوگو (کوچک) ] [ فرستنده (بزرگ) ]
        پایین: [ گیرنده (بزرگ)    ] [ باکس خالی (کوچک) ]

    زیر هر کادر فرستنده و گیرنده، دو کادر «کد پستی» و «تلفن تماس» است.
    فرستنده و گیرنده دقیقاً هم‌اندازه‌اند و باکس خالیِ پایین هم‌اندازهٔ
    جای لوگوی بالاست.

    شبکه پنج‌ستونه است (عرض‌ها به میلی‌متر): ۳۸ | ۱۲ | ۳۸ | ۱۲ | ۳۸.
    مرزها طوری‌اند که هر دو کادر بزرگ ۱۰۰ و هر دو کادر کوچک ۳۸ شوند و
    ردیف «کد پستی / تلفن» هر کدام دقیقاً نصف عرض کادر بزرگ باشد:
        بالا:  لوگو = ستون ۱ ؛ فرستنده = ستون ۲ تا ۵
               کد پستی = ۲ تا ۳ ؛ تلفن = ۴ تا ۵
        پایین: گیرنده = ستون ۱ تا ۴ ؛ باکس خالی = ستون ۵
               کد پستی = ۱ تا ۲ ؛ تلفن = ۳ تا ۴

    mPDF فقط زیرمجموعهٔ کوچکی از CSS را می‌فهمد، پس همه‌چیز جدول است و
    انتخابگرها تک‌سطحی. `table-layout: fixed` برای اعمال ارتفاع سلول‌ها
    لازم است. جهت سند راست‌به‌چپ است: اولین ستون سمت راست.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>خروجی پست</title>
    <style>
        body { font-family: vazir; font-size: 12pt; color: #000000; }

        table.sheet { width: 100%; border-collapse: separate; border-spacing: 4mm 3mm; }
        td.slot { width: 50%; vertical-align: top; padding: 0; }

        table.label { width: 100%; border-collapse: collapse; table-layout: fixed; border: 0.4mm solid #000000; }
        td.w38 { width: 38mm; }
        td.w12 { width: 12mm; }
        td.sp { border: none; padding: 0; height: 0; font-size: 1pt; }

        td.box { border: 0.4mm solid #000000; padding: 2mm 3mm; vertical-align: top; }
        td.info { height: 29mm; }
        td.meta { height: 9mm; vertical-align: middle; font-size: 10.5pt; }
        td.logo { text-align: center; vertical-align: middle; padding: 1mm; }
        td.logo img { width: 30mm; }

        div.tag { font-family: vaziratitr; font-size: 12pt; }
        div.name { font-family: vaziratitr; font-size: 15pt; margin: 1mm 0; }
        div.addr { font-size: 12pt; line-height: 1.5; }
        b.lbl { font-weight: bold; }
        div.num { font-size: 8pt; text-align: left; color: #555555; }
    </style>
</head>
<body>

@foreach ($pages as $labels)
    <table class="sheet">
        @foreach (array_chunk($labels, 2) as $row)
            <tr>
                @foreach ($row as $label)
                    <td class="slot">
                        <table class="label">
                            {{-- ردیف نامرئی: عرض پنج ستون را ثابت می‌کند --}}
                            <tr>
                                <td class="w38 sp"></td><td class="w12 sp"></td><td class="w38 sp"></td><td class="w12 sp"></td><td class="w38 sp"></td>
                            </tr>

                            {{-- ─── بالا: جای لوگو + فرستنده ─── --}}
                            <tr>
                                <td class="box logo" rowspan="2">
                                    @if ($logo)
                                        <img src="{{ $logo }}" alt="">
                                    @endif
                                </td>
                                <td class="box info" colspan="4">
                                    <div class="tag">فرستنده:</div>
                                    <div class="name">{{ $sender['name'] }}</div>
                                    <div class="addr"><b class="lbl">آدرس:</b> {{ $sender['address'] }}</div>
                                    @if ($sender['national_id'])
                                        <div class="addr"><b class="lbl">کد ملی:</b> {{ $sender['national_id'] }}</div>
                                    @endif
                                </td>
                            </tr>
                            <tr>
                                <td class="box meta" colspan="2"><b class="lbl">کد پستی:</b> {{ $sender['postal_code'] }}</td>
                                <td class="box meta" colspan="2"><b class="lbl">تلفن تماس:</b> {{ $sender['phone'] }}</td>
                            </tr>

                            {{-- ─── پایین: گیرنده + باکس خالی ─── --}}
                            <tr>
                                <td class="box info" colspan="4">
                                    <div class="tag">گیرنده:</div>
                                    <div class="name">{{ $label['name'] }}</div>
                                    <div class="addr"><b class="lbl">آدرس:</b> {{ $label['address'] }}</div>
                                </td>
                                <td class="box" rowspan="2">&nbsp;</td>
                            </tr>
                            <tr>
                                <td class="box meta" colspan="2"><b class="lbl">کد پستی:</b> {{ $label['postal_code'] }}</td>
                                <td class="box meta" colspan="2"><b class="lbl">تلفن تماس:</b> {{ $label['phone'] }}</td>
                            </tr>
                        </table>
                        <div class="num">{{ $label['number'] }}</div>
                    </td>
                @endforeach

                @if (count($row) === 1)
                    <td class="slot">&nbsp;</td>
                @endif
            </tr>
        @endforeach
    </table>

    @if (! $loop->last)
        <pagebreak />
    @endif
@endforeach

</body>
</html>

{{--
    فاکتورهای گروهی: دو فاکتور کوچک در هر A4.

    `$pages` آرایه‌ای از برگه‌هاست و هر برگه یا دو فاکتور فشرده دارد (با
    خط برش بینشان) یا یک فاکتور بلند که تنها یک برگهٔ کامل می‌گیرد.
    هر نیمه ارتفاع ثابت دارد تا دو فاکتور هیچ‌وقت روی هم نیفتند.
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>فاکتورها</title>
    @include('invoice-style')
</head>
<body>
@foreach ($pages as $page)
    @if ($page['full'])
        @foreach ($page['cards'] as $card)
            @include('invoice-card', $card + ['compact' => false])
        @endforeach
    @else
        <table style="width: 100%; border-collapse: collapse;">
            @foreach ($page['cards'] as $card)
                <tr>
                    <td style="height: 133mm; vertical-align: top; @if (! $loop->last) border-bottom: 0.3mm dashed #888; padding-bottom: 3mm; @else padding-top: 3mm; @endif">
                        @include('invoice-card', $card + ['compact' => true])
                    </td>
                </tr>
            @endforeach
        </table>
    @endif

    @if (! $loop->last)
        <pagebreak />
    @endif
@endforeach
</body>
</html>

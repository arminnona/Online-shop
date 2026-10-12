{{--
    فاکتور یا پیش‌فاکتور تک‌برگی. طرح در `invoice-card` است و خروجی
    گروهی (`invoices`) هم از همان استفاده می‌کند تا طرح دو جا ننشیند.

    @see docs/SPEC.md بخش ۱۶
--}}
<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    @include('invoice-style')
</head>
<body>
    @include('invoice-card', ['compact' => false])
</body>
</html>

{{--
    استایل فاکتور — باید در `<head>` باشد و انتخابگرها **دو سطحی** (mPDF
    انتخابگر چندسطحی روی سلول‌های جدول را نادیده می‌گیرد). نسخهٔ فشرده با
    پسوند `-c` برای خروجی دو فاکتور در هر A4 است و از همین قالب با مقدارهای
    کوچک‌تر ساخته می‌شود.
--}}
@php
    $variants = [
        '' => ['f' => '10.5pt', 'sm' => '9pt', 'brand' => '19pt', 'doc' => '62mm', 'dp' => '2.5mm', 'dt' => '15pt', 'ds' => '9.5pt', 'gap' => '4mm',
               'hp' => '3mm', 'bt' => '1.5mm 3mm', 'bb' => '2mm 3mm', 'th' => '9.5pt', 'thp' => '2mm 1.5mm', 'tdp' => '1.8mm 1.5mm',
               'tot' => '1.2mm 2.5mm', 'grand' => '12.5pt', 'sg' => '6mm', 'sgh' => '30mm', 'sgs' => '4mm', 'pm' => '2mm'],
        '-c' => ['f' => '9pt', 'sm' => '7.5pt', 'brand' => '14.5pt', 'doc' => '52mm', 'dp' => '1.5mm', 'dt' => '12pt', 'ds' => '8pt', 'gap' => '2mm',
               'hp' => '1.5mm', 'bt' => '0.8mm 2mm', 'bb' => '1.2mm 2mm', 'th' => '8pt', 'thp' => '1mm', 'tdp' => '0.9mm 1mm',
               'tot' => '0.7mm 2mm', 'grand' => '10pt', 'sg' => '2mm', 'sgh' => '17mm', 'sgs' => '2mm', 'pm' => '1mm'],
    ];
@endphp
<style>
@foreach ($variants as $s => $v)
    .inv{{ $s }} { font-family: vazir; color: #1b2433; font-size: {{ $v['f'] }}; }
    .muted{{ $s }} { color: #667085; }
    .sm{{ $s }} { font-size: {{ $v['sm'] }}; }
    .num{{ $s }} { text-align: center; }

    .head{{ $s }} { width: 100%; border-collapse: collapse; border-bottom: 0.9mm solid #1f3a5f; }
    .head{{ $s }} td { font-size: {{ $v['f'] }}; vertical-align: middle; padding: 0 0 {{ $v['hp'] }} 0; }
    .brand{{ $s }} { font-family: vaziratitr; font-size: {{ $v['brand'] }}; font-weight: bold; color: #1f3a5f; }
    .doc{{ $s }} { width: {{ $v['doc'] }}; background-color: #1f3a5f; color: #ffffff; text-align: center; padding: {{ $v['dp'] }}; }
    .t{{ $s }} { font-family: vaziratitr; font-size: {{ $v['dt'] }}; font-weight: bold; color: #ffffff; }
    .s{{ $s }} { font-size: {{ $v['ds'] }}; color: #d6e0ef; }
    .proforma{{ $s }} { margin-top: {{ $v['pm'] }}; color: #9a3412; font-weight: bold; }

    .parties{{ $s }} { width: 100%; table-layout: fixed; margin-top: {{ $v['gap'] }}; border-collapse: collapse; }
    .parties{{ $s }} td { font-size: {{ $v['f'] }}; width: 50%; vertical-align: top; padding: 0; }
    .box{{ $s }} { width: 100%; border-collapse: collapse; border: 0.25mm solid #cfd7e3; font-size: {{ $v['f'] }}; }
    .box-title{{ $s }} { font-size: {{ $v['f'] }}; background-color: #eef2f8; color: #1f3a5f; font-weight: bold; padding: {{ $v['bt'] }}; }
    .box-body{{ $s }} { font-size: {{ $v['f'] }}; line-height: 1.5; padding: {{ $v['bb'] }}; }

    .lines{{ $s }} { width: 100%; margin-top: {{ $v['gap'] }}; border-collapse: collapse; }
    .lines{{ $s }} th { background-color: #1f3a5f; color: #ffffff; font-size: {{ $v['th'] }}; padding: {{ $v['thp'] }}; }
    .lines{{ $s }} td { font-size: {{ $v['f'] }}; padding: {{ $v['tdp'] }}; border-bottom: 0.2mm solid #dde3ec; vertical-align: top; }
    .alt{{ $s }} td { background-color: #f6f8fb; }

    .bottom{{ $s }} { width: 100%; margin-top: {{ $v['gap'] }}; border-collapse: collapse; }
    .bt{{ $s }} { font-size: {{ $v['f'] }}; vertical-align: top; }
    .totals{{ $s }} { width: 100%; border-collapse: collapse; }
    .totals{{ $s }} td { font-size: {{ $v['f'] }}; padding: {{ $v['tot'] }}; border-bottom: 0.2mm solid #e3e8f0; }
    .grand{{ $s }} td { background-color: #1f3a5f; color: #ffffff; font-weight: bold; font-size: {{ $v['grand'] }}; }
    .rest{{ $s }} td { font-weight: bold; color: #9a3412; }

    .lg{{ $s }} { vertical-align: middle; text-align: right; padding: 0 0 {{ $v['hp'] }} 0; }
    .info{{ $s }} { width: 100%; margin-top: {{ $v['gap'] }}; border-collapse: collapse; background-color: #f6f8fb; border: 0.25mm solid #e3e8f0; }
    .info{{ $s }} td { font-size: {{ $v['sm'] }}; padding: {{ $v['bt'] }}; color: #344054; }
    .words{{ $s }} { color: #344054; padding-bottom: {{ $v['pm'] }}; }
    .bank{{ $s }} { width: 100%; margin-top: {{ $v['gap'] }}; border-collapse: collapse; border: 0.25mm solid #1f3a5f; }
    .bank{{ $s }} td { font-size: {{ $v['f'] }}; padding: {{ $v['tot'] }}; border-bottom: 0.2mm solid #e3e8f0; }
    .bank-title{{ $s }} { background-color: #1f3a5f; color: #ffffff; font-weight: bold; }
    .note{{ $s }} { margin-top: {{ $v['pm'] }}; color: #667085; }
    .stamp{{ $s }} { text-align: center; padding-top: 0.5mm; }
    .sign{{ $s }} { width: 100%; margin-top: {{ $v['sg'] }}; border-collapse: separate; border-spacing: {{ $v['sgs'] }} 0; }
    .sign{{ $s }} td { font-size: {{ $v['sm'] }}; height: {{ $v['sgh'] }}; width: 50%; vertical-align: top; border: 0.25mm dashed #aab4c4; padding: 1mm 2mm; color: #667085; }
@endforeach
</style>

# تصویرهای دستهٔ نمونه

این‌ها **داده آزمایشی‌اند** و `DemoCategorySeeder` از همین‌جا برشان
می‌دارد. قرار است با عکس واقعی کالا عوض شوند.

## تصویرهای فعلی — Healthicons

آیکون‌های پزشکیِ متن‌باز [Healthicons](https://healthicons.org)، نسخهٔ
`outline`، که طراحان حرفه‌ای برای سازمان‌های بهداشتی ساخته‌اند. **لایسنس
MIT** — استفادهٔ تجاری آزاد است و فقط نگه داشتن این متن را می‌خواهد:

> Copyright (c) 2021 Resolve to Save Lives
> Licensed under the MIT License.
> https://github.com/resolvetosavelives/healthicons/blob/main/LICENSE

رنگشان یکی است (`#1E3A66`) روی زمینهٔ `#EEF2F7`، و آیکون ۵۶٪ قاب را
می‌گیرد. **زمینهٔ خودِ تصویر، زمینهٔ دایره است** — تصویر قابِ پر دارد و
نه شفاف.

| فایل | دسته | آیکون اصلی |
| --- | --- | --- |
| `wheelchair` | ویلچر و واکر | `devices/wheelchair-alt` |
| `bandage` | باند و پانسمان | `objects/bandage-adhesive` |
| `gauge` | فشارسنج و تب‌سنج | `devices/blood-pressure_monitor` |
| `bed` | تخت و مبلمان بیمار | `devices/hospitalized` |
| `oxygen` | اکسیژن و تنفسی | `devices/oxygen-tank` |
| `crutch` | ارتوپدی و کمک حرکتی | `devices/crutches` |
| `mask` | ماسک و دستکش | `ppe/ppe-mask` |
| `stethoscope` | تشخیصی و معاینه | `devices/stethoscope` |
| `supplies` | نوار و مصرفی | `devices/syringe` |
| `glucose` | نوار قند خون | `devices/diabetes-measure` |

مجموعه بیش از ۷۰۰ آیکون پزشکی دارد؛ برای دستهٔ تازه، اول آنجا را
بگردید تا ردیف دسته‌ها یک‌دست بماند.

## مجموعه‌های کنار گذاشته‌شده

چهار مجموعهٔ دیگر هم ساخته شد و پسندیده نشد؛ برای برگرداندن هرکدام،
`*.png` آن پوشه را به همین پوشه بیاورید و seeder را با
`DEMO_ART=replace` اجرا کنید.

- `thin/` — همان آیکون‌های دست‌ساز `chunky/`، با خط نازک و تک‌رنگ.
- `chunky/` — آیکون‌های پرِ دورنگ (تیرهٔ برند + روشنِ همان) روی
  زمینه‌های پاستیلی. `*.svg` هم دارد.
- `flat/` — تصویرسازی تختِ چندرنگ با رنگ‌های بنر بالای صفحه (صورتی،
  کرم، سبز). `*.svg` هم دارد.
- `emoji3d/` — رندرهای سه‌بعدیِ
  [Fluent Emoji](https://github.com/microsoft/fluentui-emoji) مایکروسافت،
  PNG شفاف. **لایسنس MIT**، پس اگر برگشتند این متن باید بماند:

  > Copyright (c) Microsoft Corporation.
  > Licensed under the MIT License.
  > https://github.com/microsoft/fluentui-emoji/blob/main/LICENSE

## گذاشتن عکس واقعی

دو فایل برای هر دسته لازم است: `<name>.png` (۸۰۰ پیکسل) و
`<name>-thumb.png` (۴۰۰ پیکسل)، هر دو **مربع**.

تصویر در ریل دسته‌ها با `object-cover` تمام دایره را پر می‌کند، پس
کالا باید وسط قاب و با کمی حاشیه باشد: هرچه نزدیک لبه باشد، گوشهٔ
مربع که بریده می‌شود آن را هم می‌برد.

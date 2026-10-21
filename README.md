# فروشگاه عمده تجهیزات پزشکی

فروشگاه اینترنتی عمومی با قیمت‌گذاری بر اساس گروه مشتری، پکیج‌های وابسته به موجودی، و حسابداری سهم فروش و سود هر شریک برای هر کالا.

> **وضعیت:** فاز ۱ در حال ساخت. زیرساخت داکر و اسکلت بک‌اند و فرانت آماده است؛ کاتالوگ، قیمت، موجودی و سفارش در راه‌اند. چک‌لیست کامل در [docs/ROADMAP.md](docs/ROADMAP.md).

## اجرای لوکال

```bash
cp .env.example .env
make up          # یا روی ویندوز: .\dev.ps1 up
```

بعد از بالا آمدن:

| آدرس | چیست |
|---|---|
| <http://localhost:18180> | فروشگاه |
| <http://localhost:18180/health> | وضعیت سرویس‌ها |
| <http://localhost:18180/api/v1/health> | سلامت API (JSON) |
| <http://localhost:18100> | API بدون عبور از Caddy (فقط dev) |

`make help` (یا `.\dev.ps1`) همه دستورها را نشان می‌دهد: `logs`، `psql`، `test`، `lint`، `migrate`، `fresh`.

**پورت‌ها همه از `.env` قابل تنظیم‌اند.** پیش‌فرض‌ها در بازه `581xx` هستند تا با پورت‌های رایج (۸۰، ۳۰۰۰، ۵۴۳۲، ۶۳۷۹، ۸۰۰۰، ۸۰۸۰) و پروژه‌های داکری دیگر روی همان سیستم تداخل نکنند. نام پروژه داکر هم با `COMPOSE_PROJECT_NAME` عوض می‌شود.

## استقرار روی سرور

```bash
./install.sh          # دامنه و رمزها را می‌پرسد، همه چیز را بالا می‌آورد
./update.sh           # کد جدید، build و migration بدون از دست رفتن داده
./backup.sh           # پشتیبان فوری
./restore.sh <file>   # برگرداندن پشتیبان
./bundle.sh           # بسته نصب آفلاین برای سروری که اینترنت خارج ندارد
```

## ساختار

```
api/      Laravel (فقط JSON API) روی FrankenPHP
web/      Next.js (فروشگاه + پنل مشتری، شریک و ادمین)
deploy/   Caddyfile، توابع مشترک اسکریپت‌ها، راه‌اندازی postgres
docs/     طرح کامل سیستم
```

## مستندات

| فایل | محتوا |
|---|---|
| [docs/SPEC.md](docs/SPEC.md) | مشخصات کامل امکانات، صفحه‌ها و رفتار سیستم |
| [docs/ACCOUNTING.md](docs/ACCOUNTING.md) | قوانین محاسبه سهم، سود، کارمزد، ارزش افزوده و اعتبار با مثال عددی |
| [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) | تکنولوژی‌ها، سرویس‌های داکر، مدل داده و قراردادهای API |
| [docs/ROADMAP.md](docs/ROADMAP.md) | فازهای ساخت و چک‌لیست هر فاز |
| [docs/DECISIONS.md](docs/DECISIONS.md) | تصمیم‌های گرفته‌شده و دلیل هر کدام |
| [docs/GLOSSARY.md](docs/GLOSSARY.md) | واژه‌نامه فارسی ↔ نام‌های به‌کاررفته در کد |

## تکنولوژی (خلاصه)

- **بک‌اند:** Laravel 12 روی PHP 8.4 و FrankenPHP، فقط API
- **ظاهر:** Next.js 16 + Tailwind 4، راست‌به‌چپ، فونت وزیرمتن از روی خود سرور
- **دیتابیس:** PostgreSQL 16، و Redis 7 برای صف و کش
- **اجرا:** Docker Compose با Caddy برای SSL

جزئیات در [ARCHITECTURE.md](docs/ARCHITECTURE.md).

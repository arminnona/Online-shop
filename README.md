# فروشگاه عمده تجهیزات پزشکی

فروشگاه اینترنتی عمومی با قیمت‌گذاری بر اساس گروه مشتری، پکیج‌های وابسته به موجودی، و حسابداری سهم فروش و سود هر شریک برای هر کالا.

> **وضعیت:** مرحله طراحی. هنوز کدی نوشته نشده است. طرح کامل در پوشه [`docs/`](docs/) است.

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

- **بک‌اند:** Laravel (فقط API)
- **ظاهر:** Next.js + Tailwind، راست‌به‌چپ
- **دیتابیس:** PostgreSQL، و Redis برای صف و کش
- **اجرا:** Docker Compose با Caddy برای SSL

جزئیات در [ARCHITECTURE.md](docs/ARCHITECTURE.md).

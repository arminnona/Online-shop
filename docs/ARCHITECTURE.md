# معماری فنی (ARCHITECTURE)

## ۱. نمای کلی

```
                         ┌──────────────── Caddy (80/443, SSL خودکار) ────────────────┐
  shop.example.ir/*   →  │  web   : Next.js (فروشگاه + پنل مشتری + پنل شریک + پنل ادمین) │
  shop.example.ir/api →  │  api   : Laravel (فقط JSON API)                              │
  shop.example.ir/files→ │  فایل‌های عمومی (تصاویر محصول)                                │
                         └────────────────────────────────────────────────────────────┘
       api ──► postgres (داده)      api ──► redis (صف، کش، محدودیت نرخ)
       worker   : php artisan queue:work   (پیامک، اکسل، PDF)
       scheduler: php artisan schedule:work (پایان جشنواره، معوق‌ها، یادآوری چک، پشتیبان)
```

**تصمیم‌های کلیدی:**
- **یک دامنه برای همه:** فرانت و API روی **یک دامنه** هستند. پس به CORS نیازی نیست و احراز هویت با کوکی Sanctum کار می‌کند.
- **Next.js با رندر سمت سرور:** صفحه‌های فروشگاه سمت سرور رندر می‌شوند که برای سئو لازم است. پنل‌ها سمت کاربر اجرا می‌شوند.
- **منطق فقط در Laravel:** همه منطق تجاری در Laravel است. Next.js فقط نمایش می‌دهد و هیچ محاسبه قیمت یا موجودی انجام نمی‌دهد.

## ۲. تکنولوژی‌ها

| لایه | انتخاب | نسخه هدف |
|---|---|---|
| زبان بک‌اند | PHP | 8.3+ |
| فریم‌ورک | Laravel | 12 |
| احراز هویت | Laravel Sanctum (کوکی SPA) | |
| نقش و دسترسی | spatie/laravel-permission | |
| لاگ تغییرات | spatie/laravel-activitylog | |
| اکسل | maatwebsite/excel | |
| PDF فاکتور | فعلاً mPDF (پشتیبانی راست‌به‌چپ)؛ جایگزین: Chromium headless | |
| تاریخ شمسی | morilog/jalali | |
| مستندات API | Scribe (خروجی OpenAPI) | |
| تست بک‌اند | Pest | |
| فرانت | Next.js (App Router) + TypeScript | 15+ |
| استایل | Tailwind CSS | 4 |
| داده سمت کاربر | TanStack Query | |
| فرم | react-hook-form + zod | |
| کامپوننت پایه | Radix UI (سازگارشده برای راست‌به‌چپ) | |
| نمودار | Recharts | |
| دیتابیس | PostgreSQL | 16+ |
| کش و صف | Redis | 7 |
| وب‌سرور و SSL | Caddy | 2 |

## ۳. ساختار ریپو (پیشنهادی)

```
/
├── api/                 # پروژه Laravel
│   ├── app/Domain/      # منطق تجاری به تفکیک حوزه
│   │   ├── Catalog/     # دسته، مشخصات، محصول، پکیج
│   │   ├── Pricing/     # قیمت گروهی و پله‌ای، جشنواره، سقف‌ها
│   │   ├── Inventory/   # انبار، دسته موجودی، حرکت، تخصیص
│   │   ├── Ordering/    # سبد، سفارش، مراحل
│   │   ├── Payments/    # پرداخت، چک، درایورها
│   │   ├── Ledger/      # سهم، سود، کارمزد، اعتبار، تسویه
│   │   └── Identity/    # کاربر، OTP، نقش
│   └── tests/
├── web/                 # پروژه Next.js
│   └── src/app/
│       ├── (shop)/      # فروشگاه
│       ├── account/     # پنل مشتری
│       ├── partner/     # پنل شریک
│       └── admin/       # پنل ادمین
├── deploy/              # Caddyfile، اسکریپت‌ها، تنظیمات mirror
├── docker-compose.yml
├── docker-compose.dev.yml
├── .env.example
└── docs/
```

## ۴. مدل داده (جدول‌های اصلی)

جدول‌ها و ستون‌ها به انگلیسی نام‌گذاری می‌شوند (معادل فارسی در [GLOSSARY.md](GLOSSARY.md)). ستون `*_rial` یعنی مبلغ صحیح به ریال.

**هویت و مشتری**
- `users`: id، name، mobile (یکتا)، username (یکتا، اختیاری)، password، type (`customer`/`staff`/`partner`)، is_active
- `customer_groups`: id، name، is_default، allow_cheque، ship_before_cheque_clears، payment_deadline_hours
- `customers`: user_id، group_id، credit_rate_bp (درصد اعتبار به **واحد صدم درصد**)، invoice_name، national_id، economic_code
- `addresses`: customer_id، province، city، address، postal_code، phone، is_default
- `otp_codes`: mobile، code_hash، expires_at، attempts

**کاتالوگ**
- `categories`: id، parent_id، name، slug، sort، is_active
- `attribute_definitions`: id، category_id، name، type، options (jsonb)، is_required، is_filterable
- `products`: id، sku، name، slug، category_id، status، out_of_stock_behavior، is_tax_exempt، unit_id، base_price_rial، credit_cap_per_unit_rial، allocation_strategy، allocation_cursor، reserved_for_packages، low_stock_threshold، attributes (jsonb)، irc_code
- `units` و `product_units`: واحدها و ضریب تبدیل
- `packages`: id، name، slug، status، base_price_rial، credit_cap_per_unit_rial، share_mode (`auto`/`manual`)
- `package_items`: package_id، product_id، qty، manual_share_bp
- `media`: تصاویر

**قیمت‌گذاری**. در این جدول‌ها `priceable` یعنی محصول یا پکیج (رابطه چندریختی).
- `price_rows`: priceable، group_id، min_qty، unit_price_rial
- `price_changes`: تاریخچه تغییر قیمت (فقط درج)
- `festivals`: priceable، type (`percent`/`fixed`)، value، starts_at، ends_at
- `purchase_limits`: priceable، group_id، min_qty، max_per_order، max_per_month، step
- `visibility_rules`: priceable، group_id

**موجودی**
- `warehouses`: فعلاً یک ردیف
- `owners`: id، name، type (`core`/`regular`)، commission_rate_bp، core_share_bp، user_id
- `goods_receipts` و `goods_receipt_lines`
- `stock_lots`: id، product_id، owner_id، warehouse_id، unit_cost_rial، batch_no، expires_at، qty_on_hand، qty_reserved
- `stock_movements`: lot_id، type، qty (با علامت)، ref_type، ref_id، user_id، reason. **فقط درج (append-only).**

**سفارش و پرداخت**
- `orders`: number، customer_id، group_snapshot، status، payment_status، is_overdue، subtotal_rial، vat_rial، shipping_rial، credit_used_rial، total_rial، address_snapshot
- `order_lines`: order_id، priceable snapshot، qty، unit_price_rial، price_source، gross_rial، net_rial، vat_rial، credit_earned_rial
- `order_line_shares`: order_line_id، product_id، qty، gross_rial، net_rial، vat_rial، is_tax_exempt
- `order_allocations`: order_line_id، stock_lot_id، owner_id، qty، unit_cost_rial، net_share_rial
- `order_line_owner_shares`: سهم و سود هر مالک از هر ردیف سفارش
- `order_stage_changes`: order_id، from_stage، to_stage، user_id، note
- `payments`: order_id، method، amount_rial، status، reference، attachment، reviewed_by، reject_reason
- چک جدول جدا ندارد: ستون‌های `cheque_*` (number، sayad_id، bank، due_date، status) روی `payments` هستند

**دفتر مالی** (**فقط درج**)
- دفتر مالکیت از `order_allocations` و `order_line_owner_shares` و جدول‌های `order_allocation_reassignments`، `ownership_transfers`، `order_line_returns` و `settlements` ساخته می‌شود؛ جدول `ledger_entries` وجود ندارد
- `credit_entries`: customer_id، source (`purchase`/`spend`/`expire`/`refund`/`adjustment`)، status، amount_rial، expires_at، order_id، reason
- `credit_expiry_refunds`: بازگشت اعتبار منقضی‌شده
- `settlements`: owner_id، amount_rial، paid_at، method، note، idempotency_key

**سیستم**
- `settings` (کلید و مقدار)، `activity_log`، `reviews`، `wishlist_items`

## ۵. قراردادهای API

- **مسیر:** همه endpointها زیر `/api/v1` هستند.
- **گروه‌بندی:**
  - `/api/v1/shop/...`: عمومی
  - `/api/v1/account/...`: مشتری
  - `/api/v1/partner/...`: شریک
  - `/api/v1/admin/...`: کارمند، با بررسی دسترسی در هر endpoint
- **پاسخ موفق:** `{ "data": ..., "meta": {...} }`
- **پاسخ خطا:** `{ "message": "...", "errors": { "field": ["..."] }, "code": "LIMIT_MONTHLY_EXCEEDED" }`
  - `code` ثابت و انگلیسی است تا فرانت پیام فارسی مناسب نشان دهد.
- **مبالغ:** در API به **ریال و عدد صحیح** هستند. تبدیل به تومان و جداکننده هزارگان فقط در فرانت انجام می‌شود.
- **تاریخ:** در API به فرمت ISO-8601 (میلادی، UTC) است. نمایش شمسی فقط در فرانت انجام می‌شود. مرز «ماه شمسی» برای سقف ماهانه در بک‌اند و با منطقه زمانی `Asia/Tehran` حساب می‌شود.
- **صفحه‌بندی:** `?page=&per_page=`
- **درخواست‌های حساس** (ثبت سفارش، تأیید پرداخت) هدر `Idempotency-Key` می‌پذیرند تا ارسال دوباره باعث ثبت تکراری نشود.
- **مستندات:** مستندات OpenAPI خودکار در `/api/docs` قرار دارد (فقط برای ادمین).

## ۶. هم‌زمانی و درستی داده

- **ثبت سفارش، جابجایی مالکیت و مرجوعی** هر کدام در **یک تراکنش** انجام می‌شوند، با `SELECT … FOR UPDATE` روی `stock_lots` مرتبط (به ترتیب id، تا بن‌بست پیش نیاید).
- **محدودیت‌های دیتابیس:**
  - `qty_on_hand >= 0`
  - `qty_reserved >= 0`
  - `qty_reserved <= qty_on_hand`
- **دفاتر فقط درج:** دفتر مالی و حرکت موجودی هیچ `UPDATE` یا `DELETE` ندارند. جلوگیری از آن هم در سطح مدل و هم با trigger دیتابیس انجام می‌شود.
- **تست:** محاسبات بخش‌های ۲ تا ۶ [ACCOUNTING.md](ACCOUNTING.md) تست واحد دارند و مثال‌های عددی آن سند عیناً به تست تبدیل می‌شوند.

## ۷. امنیت

- **ورود و OTP:**
  - OTP با محدودیت نرخ و قفل بعد از ۵ تلاش اشتباه
  - رمزها با bcrypt یا argon2 ذخیره می‌شوند.
- **فایل‌ها:**
  - فیش، تصویر چک و مدارک در دیسک **خصوصی** ذخیره می‌شوند و فقط با لینک امضاشده و موقت قابل دریافت‌اند.
  - نوع و حجم فایل‌های آپلودی بررسی می‌شود (تصویر یا PDF، حداکثر ۵ مگابایت).
- **دسترسی:** در سمت API بررسی می‌شود. پنهان کردن دکمه در فرانت فقط برای راحتی است، نه امنیت.
- **هدرهای امنیتی و HTTPS اجباری** توسط Caddy اعمال می‌شوند.

## ۸. اجرا و استقرار

### سرویس‌های Docker Compose

| سرویس | کار |
|---|---|
| `caddy` | ورودی، SSL خودکار، مسیر‌دهی |
| `web` | Next.js (build از نوع standalone) |
| `api` | Laravel روی PHP-FPM و Nginx داخلی (یا FrankenPHP) |
| `worker` | صف |
| `scheduler` | کارهای زمان‌بندی‌شده |
| `postgres` | دیتابیس، volume دائمی |
| `redis` | کش و صف |
| `backup` | `pg_dump` شبانه به‌همراه آرشیو فایل‌های آپلودی، نگهداری ۱۴ روز |

### اسکریپت‌ها (برای کاربر کم‌تجربه)

| اسکریپت | کار |
|---|---|
| `./install.sh` | دامنه، ایمیل و رمز مدیر را می‌پرسد، `.env` را می‌سازد، سرویس‌ها را بالا می‌آورد، migration و داده اولیه را اجرا می‌کند |
| `./update.sh` | کد جدید را می‌گیرد، build و migration را اجرا می‌کند و سرویس‌ها را بدون از دست رفتن داده دوباره راه می‌اندازد |
| `./backup.sh` | پشتیبان فوری |
| `./restore.sh <file>` | برگرداندن پشتیبان |

### اجرای لوکال

```
cp .env.example .env
docker compose -f docker-compose.yml -f docker-compose.dev.yml up
```

- `web` و `api` با hot reload اجرا می‌شوند.
- داده نمونه با `make seed` ساخته می‌شود.

### ملاحظات سرور ایران

- **mirror داخلی:** آدرس mirror داخلی برای Docker registry، npm و Composer از `.env` قابل تنظیم است.
- **نصب آفلاین:** `./bundle.sh` ایمیج‌ها را با `docker save` به یک فایل تبدیل می‌کند و روی سرور با `docker load` بارگذاری می‌شوند. این‌طوری سرور به اینترنت خارج نیازی ندارد.
- **منابع خارجی:** هیچ منبع خارجی (فونت، CDN، آنالیتیکس) در زمان اجرا بارگذاری نمی‌شود.
- **پیامک و درگاه:** سرویس پیامک و درگاه پرداخت از طریق درایورهای قابل تعویض وصل می‌شوند.

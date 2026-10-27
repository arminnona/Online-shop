<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Account\ChequeController as AccountChequeController;
use App\Http\Controllers\Api\V1\Account\LoyaltyController as AccountLoyaltyController;
use App\Http\Controllers\Api\V1\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Api\V1\Account\ProfileController;
use App\Http\Controllers\Api\V1\Account\ReviewController as AccountReviewController;
use App\Http\Controllers\Api\V1\Account\TicketController as AccountTicketController;
use App\Http\Controllers\Api\V1\Account\WishlistController;
use App\Http\Controllers\Api\V1\Admin\ActivityLogController;
use App\Http\Controllers\Api\V1\Admin\AttributeDefinitionController;
use App\Http\Controllers\Api\V1\Admin\BannerController;
use App\Http\Controllers\Api\V1\Admin\BrandController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\ChequeController;
use App\Http\Controllers\Api\V1\Admin\CreditController;
use App\Http\Controllers\Api\V1\Admin\CustomerController;
use App\Http\Controllers\Api\V1\Admin\CustomerGroupController;
use App\Http\Controllers\Api\V1\Admin\CustomerLoyaltyController;
use App\Http\Controllers\Api\V1\Admin\CustomerOrderDeskController;
use App\Http\Controllers\Api\V1\Admin\ExcelController;
use App\Http\Controllers\Api\V1\Admin\GlobalSearchController;
use App\Http\Controllers\Api\V1\Admin\GoodsReceiptController;
use App\Http\Controllers\Api\V1\Admin\LoyaltyLevelController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\OrderController;
use App\Http\Controllers\Api\V1\Admin\OwnerController;
use App\Http\Controllers\Api\V1\Admin\OwnershipController;
use App\Http\Controllers\Api\V1\Admin\PackageController;
use App\Http\Controllers\Api\V1\Admin\PaymentController;
use App\Http\Controllers\Api\V1\Admin\PricingController;
use App\Http\Controllers\Api\V1\Admin\ProductController;
use App\Http\Controllers\Api\V1\Admin\ReportController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\RoleController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\SettlementController;
use App\Http\Controllers\Api\V1\Admin\StockController;
use App\Http\Controllers\Api\V1\Admin\TicketController as AdminTicketController;
use App\Http\Controllers\Api\V1\Admin\UnitController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Partner\PartnerController;
use App\Http\Controllers\Api\V1\Shop\AuthController;
use App\Http\Controllers\Api\V1\Shop\CartController;
use App\Http\Controllers\Api\V1\Shop\CatalogController;
use App\Http\Controllers\Api\V1\Shop\CheckoutController;
use App\Http\Controllers\Api\V1\Shop\ChequeShopController;
use App\Http\Controllers\Api\V1\Shop\ChequeTermsController;
use App\Http\Controllers\Api\V1\Shop\FestivalController;
use App\Http\Controllers\Api\V1\Shop\PageController;
use App\Http\Controllers\Api\V1\Shop\PriceListController;
use App\Http\Controllers\Api\V1\Shop\ReviewController as ShopReviewController;
use App\Http\Controllers\Api\V1\TelegramFileController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| مسیرهای API
|--------------------------------------------------------------------------
| همه endpointها زیر /api/v1 هستند و به چهار گروه تقسیم می‌شوند:
|
|   shop/    عمومی (مهمان قیمت پایه را می‌بیند)
|   account/ مشتری وارد‌شده
|   partner/ شریک
|   admin/   کارمند، با بررسی دسترسی در هر endpoint
|
| دسترسی همیشه سمت API بررسی می‌شود. پنهان کردن دکمه در فرانت فقط برای
| راحتی است، نه امنیت.
|
| @see docs/ARCHITECTURE.md بخش ۵
*/

Route::prefix('v1')->group(function (): void {

    // سلامت سرویس: اتصال دیتابیس و Redis را چک می‌کند.
    Route::get('health', HealthController::class)->name('health');

    // عکسی که تلگرام خودش برمی‌دارد (لینک امضاشده و چنددقیقه‌ای؛ TelegramFileLink).
    Route::get('telegram/file', TelegramFileController::class)
        ->middleware(['signed:relative', 'throttle:60,1,telegram-file'])
        ->name('telegram.file');

    // ─── عمومی ──────────────────────────────────────────────────────
    Route::prefix('shop')->name('shop.')->group(function (): void {

        Route::prefix('auth')->name('auth.')->group(function (): void {
            /*
             | محدودیت نرخ دو لایه دارد: اینجا روی IP، تا یک ربات نتواند
             | صدها شماره را امتحان کند؛ و در OtpService روی شماره، طبق
             | SPEC بخش ۱.
             |
             | **پارامتر سوم `throttle` (نام سطل) را حذف نکنید.** بدون آن، همهٔ
             | مسیرهای `throttle:N,1` برای یک IP (یا یک کاربر) **یک شمارنده
             | مشترک** دارند و سقف هر مسیر با شمارندهٔ همه سنجیده می‌شود: کاربری
             | که ده درخواست کاتالوگ زده بود، موقع ورود ۴۲۹ می‌گرفت. با نام
             | جدا، هر مسیر سطل خودش را دارد (تست بار نقطهٔ شکست آن را نشان داد).
             */
            Route::post('otp/request', [AuthController::class, 'requestOtp'])
                ->middleware('throttle:10,1,otp-request')
                ->name('otp.request');

            Route::post('otp/verify', [AuthController::class, 'verifyOtp'])
                ->middleware('throttle:20,1,otp-verify')
                ->name('otp.verify');

            Route::post('login', [AuthController::class, 'login'])
                ->middleware('throttle:10,1,login')
                ->name('login');

            Route::post('logout', [AuthController::class, 'logout'])
                ->middleware('auth:sanctum')
                ->name('logout');

            Route::get('me', [AuthController::class, 'me'])
                ->middleware('auth:sanctum')
                ->name('me');
        });

        /*
         | بخش «محصولات جشنواره» صفحه اصلی.
         |
         | بدون `auth`: مهمان هم جشنواره را می‌بیند، با قیمت گروه پیش‌فرض.
         | اگر کاربر وارد باشد، کوکی Sanctum خودش گروهش را می‌رساند.
         */
        Route::get('festival', FestivalController::class)
            ->middleware('shop.cache:30,group')
            ->name('festival');

        /*
         | بخش «خرید چکی» — هم نوار صفحه اصلی و هم فهرست کامل.
         |
         | بدون `auth` در مسیر، ولی خودِ کنترلر برای مهمان پاسخ خالی
         | می‌دهد: مهمان قیمت چکی نمی‌بیند (LOYALTY_PLAN تصمیم ۴). دلیل
         | باز بودن مسیر، همان دلیل بقیهٔ کاتالوگ است — کوکی Sanctum اگر
         | باشد گروه مشتری را می‌رساند و اگر نباشد صفحه نباید بشکند.
         */
        Route::get('cheque', ChequeShopController::class)
            ->middleware('throttle:120,1,cheque')
            ->name('cheque');

        /*
         | شرایط خرید چکی — پله‌ها و سقف هرکدام.
         |
         | عمومی است و نه پشت `auth`: مهمانی که نمی‌داند خرید چکی چه
         | شرایطی دارد، دلیلی برای ثبت‌نام هم ندارد. بخش مربوط به خودِ
         | مشتری در پاسخ فقط وقتی پر می‌شود که نشستی باشد.
         */
        Route::get('cheque/terms', ChequeTermsController::class)
            ->middleware('throttle:60,1,cheque-terms')
            ->name('cheque.terms');

        /*
         | ─── کاتالوگ عمومی ────────────────────────────────────────
         |
         | بدون احراز هویت: مهمان باید فروشگاه را ببیند و فقط برای
         | پرداخت وارد شود (SPEC بخش ۱۳). ولی مسیرها `auth:sanctum`
         | اختیاری دارند — اگر کوکی نشست بیاید، قیمت گروه همان مشتری
         | اعمال می‌شود.
         */
        Route::middleware('throttle:120,1,catalog')->group(function (): void {
            // کش کوتاه‌مدت؛ دامنهٔ هر مسیر در CacheShopResponse توضیح داده شده.
            Route::get('brand', [CatalogController::class, 'brand'])
                ->middleware('shop.cache:60,any')->name('brand');
            Route::get('home', [CatalogController::class, 'home'])
                ->middleware('shop.cache:30,group')->name('home');
            Route::get('categories', [CatalogController::class, 'categories'])
                ->middleware('shop.cache:60,any')->name('categories');
            Route::get('brands', [CatalogController::class, 'brands'])
                ->middleware('shop.cache:60,group')->name('brands');
            Route::get('brands/{slug}', [CatalogController::class, 'brandPage'])
                ->middleware('shop.cache:30,group')->name('brand-page');
            Route::get('categories/{slug}', [CatalogController::class, 'category'])
                ->middleware('shop.cache:30,group')->name('category');
            Route::get('products/{slug}', [CatalogController::class, 'product'])
                ->middleware('shop.cache:30,guest')->name('product');
            Route::get('packages/{slug}', [CatalogController::class, 'package'])
                ->middleware('shop.cache:30,guest')->name('package');

            Route::get('products/{slug}/reviews', [ShopReviewController::class, 'product'])
                ->middleware('shop.cache:30,guest')->name('products.reviews');

            Route::get('packages/{slug}/reviews', [ShopReviewController::class, 'package'])
                ->middleware('shop.cache:30,guest')->name('packages.reviews');
            Route::get('payment-info', [CatalogController::class, 'paymentInfo'])
                ->middleware('shop.cache:60,group')->name('payment-info');

            // درباره ما، قوانین و … — متنشان از تنظیمات (ShopPages).
            Route::get('pages/{slug}', [PageController::class, 'show'])
                ->middleware('shop.cache:60,any')->whereAlpha('slug')->name('page');
        });

        // «لیست کالا»: همهٔ کالاها با قیمت نقد و چکیِ ماهانه، موجودی و پیوند.
        Route::get('price-list', PriceListController::class)
            ->middleware(['throttle:120,1,price-list', 'search.limit', 'shop.cache:30,group'])
            ->name('price-list');

        // لیست قیمت PDF: همان داده و همان قاعدهٔ دیدن قیمت. سنگین‌تر از JSON است، پس سقف نرخ کمتر.
        Route::get('price-list/pdf', [PriceListController::class, 'pdf'])
            ->middleware(['throttle:20,1,price-list-pdf', 'search.limit'])
            ->name('price-list.pdf');

        Route::get('search/suggest', [CatalogController::class, 'suggest'])
            ->middleware(['throttle:240,1,suggest', 'search.limit', 'shop.cache:20,group'])
            ->name('search.suggest');

        Route::get('cards', [CatalogController::class, 'cards'])
            ->middleware(['throttle:120,1,cards', 'shop.cache:20,group'])
            ->name('cards');

        Route::get('search', [CatalogController::class, 'search'])
            ->middleware(['throttle:120,1,search', 'search.limit', 'shop.cache:20,group'])
            ->name('search');

        /*
         | ─── سبد خرید ──────────────────────────────────────────────
         |
         | بدون `auth`: **مهمان هم سبد دارد** (SPEC بخش ۱) و با کوکی
         | `cart_token` شناسایی می‌شود. اگر کاربر وارد باشد، کوکی
         | Sanctum خودش مشتری را می‌رساند و سبد همان مشتری است.
         |
         | ورود فقط برای **ثبت سفارش** لازم است، نه برای سبد.
         */
        Route::prefix('cart')->name('cart.')->group(function (): void {
            Route::get('/', [CartController::class, 'show'])->name('show');
            Route::post('items', [CartController::class, 'add'])->name('add');
            Route::put('items/{cartItem}', [CartController::class, 'update'])->name('update');
            Route::delete('items/{cartItem}', [CartController::class, 'remove'])->name('remove');
            Route::delete('/', [CartController::class, 'clear'])->name('clear');

            // انتقال سبد مهمان به حساب، پس از ورود
            Route::post('adopt', [CartController::class, 'adopt'])
                ->middleware('auth:sanctum')
                ->name('adopt');
        });

        /*
         | ─── صفحه پرداخت و ثبت سفارش ──────────────────────────────
         |
         | برخلاف سبد، اینجا ورود لازم است: مهمان کالا را در سبد
         | می‌گذارد ولی برای نهایی کردن خرید باید وارد شود (SPEC بخش ۱).
         */
        Route::prefix('checkout')->name('checkout.')
            ->middleware('auth:sanctum')
            ->group(function (): void {
                Route::get('/', [CheckoutController::class, 'show'])->name('show');

                /*
                 | ثبت سفارش محدودیت نرخ دارد: زدن دوباره دکمه نباید دو
                 | سفارش بسازد. تضمین واقعی با کلید یکتاست (فاز ۲)، ولی
                 | محدودیت نرخ همین حالا جلوی بیشترش را می‌گیرد.
                 */
                Route::post('/', [CheckoutController::class, 'place'])
                    ->middleware('throttle:20,1,checkout')
                    ->name('place');
            });

        // فاز ۱: دسته‌ها، محصول، پکیج و جستجو
    });

    // ─── پنل مشتری ──────────────────────────────────────────────────
    Route::prefix('account')->name('account.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            /*
             | ─── سفارش‌های من ──────────────────────────────────────
             |
             | مشتری خودش فیش و چک ثبت می‌کند (SPEC بخش ۱۸). دسترسی
             | نقشی لازم نیست: هر درخواست با شناسه خود مشتری فیلتر
             | می‌شود.
             */
            Route::prefix('orders')->name('orders.')->group(function (): void {
                Route::get('/', [AccountOrderController::class, 'index'])->name('index');
                Route::get('{order}', [AccountOrderController::class, 'show'])->name('show');

                Route::post('{order}/payments', [AccountOrderController::class, 'pay'])
                    ->middleware('throttle:30,1,order-pay')
                    ->name('pay');

                // چک + پرداخت نقدی با یک کلیک، اتمیک.
                Route::post('{order}/payments/batch', [AccountOrderController::class, 'payBatch'])
                    ->middleware('throttle:30,1,order-pay-batch')
                    ->name('pay-batch');

                Route::get('{order}/payments/{payment}/document', [AccountOrderController::class, 'paymentDocument'])
                    ->name('payment-document');

                // فاکتور یا پیش‌فاکتور؛ کدام‌یک، از خود سفارش درمی‌آید.
                Route::get('{order}/invoice', [AccountOrderController::class, 'invoice'])
                    ->name('invoice');

                // سفارش مجدد: اقلام همین سفارش را به سبد اضافه می‌کند.
                Route::post('{order}/reorder', [AccountOrderController::class, 'reorder'])
                    ->middleware('throttle:30,1,order-reorder')
                    ->name('reorder');
            });

            Route::get('dashboard', [ProfileController::class, 'dashboard'])->name('dashboard');

            // سطح، امتیاز و سقف چک (فقط خواندنی)
            Route::get('loyalty', [AccountLoyaltyController::class, 'show'])->name('loyalty');

            /*
             | چک‌های من و سررسیدشان.
             |
             | یادآوری پیامکی از قبل بود؛ این مسیر همان را در سایت هم
             | در دسترس می‌گذارد، برای مشتری‌ای که پیامک را از دست داده.
             */
            Route::get('cheques', [AccountChequeController::class, 'index'])->name('cheques');

            /*
             | کیف اعتبار: مانده و دفتر.
             |
             | مانده جمع زده می‌شود و ذخیره نمی‌شود (تصمیم ۴۸). مصرف
             | اعتبار فاز ۲ است؛ این مسیر فقط نشان می‌دهد.
             */
            Route::get('credit', [ProfileController::class, 'credit'])->name('credit');

            Route::prefix('addresses')->name('addresses.')->group(function (): void {
                Route::get('/', [ProfileController::class, 'addresses'])->name('index');
                Route::post('/', [ProfileController::class, 'storeAddress'])->name('store');
                Route::put('{address}', [ProfileController::class, 'updateAddress'])->name('update');
                Route::delete('{address}', [ProfileController::class, 'destroyAddress'])->name('destroy');
            });

            Route::get('profile', [ProfileController::class, 'profile'])->name('profile');
            Route::put('profile', [ProfileController::class, 'updateProfile'])->name('profile.update');

            Route::post('reviews', [AccountReviewController::class, 'store'])->name('reviews.store');

            // ─── پشتیبانی (تیکت) ───────────────────────────────────
            Route::prefix('tickets')->name('tickets.')->group(function (): void {
                Route::get('/', [AccountTicketController::class, 'index'])->name('index');
                Route::post('/', [AccountTicketController::class, 'store'])
                    ->middleware('throttle:10,1,ticket-create')
                    ->name('store');
                Route::get('{ticket}', [AccountTicketController::class, 'show'])->name('show');
                Route::post('{ticket}/messages', [AccountTicketController::class, 'reply'])
                    ->middleware('throttle:30,1,ticket-reply')
                    ->name('reply');
                Route::post('{ticket}/close', [AccountTicketController::class, 'close'])->name('close');
                Route::get('{ticket}/messages/{message}/attachment', [AccountTicketController::class, 'attachment'])
                    ->name('attachment');
            });

            Route::prefix('wishlist')->name('wishlist.')->group(function (): void {
                Route::get('/', [WishlistController::class, 'index'])->name('index');
                Route::post('{product}', [WishlistController::class, 'store'])->name('store');
                Route::delete('{product}', [WishlistController::class, 'destroy'])->name('destroy');
            });
        });

    // ─── پنل شریک ───────────────────────────────────────────────────
    Route::prefix('partner')->name('partner.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            // فقط خواندنی و فقط داده خود شریک؛ شریک از حساب واردشده پیدا می‌شود.
            Route::get('statement', [PartnerController::class, 'statement'])
                ->middleware('throttle:60,1,partner')
                ->name('statement');
            Route::get('settlements', [PartnerController::class, 'settlements'])->name('settlements');
        });

    // ─── پنل ادمین ──────────────────────────────────────────────────
    Route::prefix('admin')->name('admin.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {

            // ─── برندها (کنار دسته‌ها و مشخصات) ──────────────────────
            Route::prefix('brands')->name('brands.')->group(function (): void {
                Route::get('/', [BrandController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::get('{brand}', [BrandController::class, 'show'])
                    ->middleware('permission:catalog.view')
                    ->name('show');

                Route::post('/', [BrandController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::put('{brand}', [BrandController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                Route::delete('{brand}', [BrandController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('destroy');
            });

            // ─── دسته‌بندی و مشخصات ─────────────────────────────────
            Route::prefix('categories')->name('categories.')->group(function (): void {
                Route::get('/', [CategoryController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::post('reorder', [CategoryController::class, 'reorder'])
                    ->middleware('permission:catalog.edit')
                    ->name('reorder');

                Route::get('{category}', [CategoryController::class, 'show'])
                    ->middleware('permission:catalog.view')
                    ->name('show');

                Route::post('/', [CategoryController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::put('{category}', [CategoryController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                Route::delete('{category}', [CategoryController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('destroy');

                // مشخصه‌های یک دسته
                Route::get('{category}/attributes', [AttributeDefinitionController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('attributes.index');

                Route::post('{category}/attributes', [AttributeDefinitionController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('attributes.store');

                Route::put('{category}/attributes/{attribute}', [AttributeDefinitionController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('attributes.update');

                Route::delete('{category}/attributes/{attribute}', [AttributeDefinitionController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('attributes.destroy');
            });

            Route::get('attribute-types', [AttributeDefinitionController::class, 'types'])
                ->middleware('permission:catalog.view')
                ->name('attribute-types');

            // ─── محصول ──────────────────────────────────────────────
            Route::prefix('products')->name('products.')->group(function (): void {
                Route::get('/', [ProductController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::get('form-options', [ProductController::class, 'formOptions'])
                    ->middleware('permission:catalog.view')
                    ->name('form-options');

                /*
                 | ویرایش گروهی: یک ستون روی چند محصول.
                 |
                 | پیش از `{product}` می‌آید، وگرنه «bulk» شناسه محصول
                 | خوانده می‌شد.
                 */
                Route::post('bulk', [ProductController::class, 'bulk'])
                    ->middleware('permission:catalog.edit')
                    ->name('bulk');

                Route::get('{product}', [ProductController::class, 'show'])
                    ->middleware('permission:catalog.view')
                    ->name('show');

                Route::post('/', [ProductController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::put('{product}', [ProductController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                // بایگانی، نه حذف: فاکتورهای قبلی به محصول ارجاع دارند.
                Route::delete('{product}', [ProductController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('archive');
            });

            // ─── پکیج ───────────────────────────────────────────────
            Route::prefix('packages')->name('packages.')->group(function (): void {
                Route::get('/', [PackageController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::get('form-options', [PackageController::class, 'formOptions'])
                    ->middleware('permission:catalog.view')
                    ->name('form-options');

                Route::get('{package}', [PackageController::class, 'show'])
                    ->middleware('permission:catalog.view')
                    ->name('show');

                Route::post('/', [PackageController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::put('{package}', [PackageController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                Route::delete('{package}', [PackageController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('archive');
            });

            /*
             | ─── تصویر محصول، پکیج و دسته ──────────────────────────
             |
             | نوع کالا در مسیر است (`product` / `package` / `category`)
             | و جدول `media` چندریختی است، پس یک گروه مسیر برای هر سه
             | کافی است.
             |
             | دسترسی آپلود همان `catalog.edit` است: تصویر بخشی از خود
             | کالا است، نه چیزی جدا که نقش جدا بخواهد.
             */
            Route::prefix('media')->name('media.')->group(function (): void {
                Route::get('{type}/{id}', [MediaController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::post('{type}/{id}', [MediaController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::post('{type}/{id}/reorder', [MediaController::class, 'reorder'])
                    ->middleware('permission:catalog.edit')
                    ->name('reorder');

                Route::patch('{media}', [MediaController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                Route::delete('{media}', [MediaController::class, 'destroy'])
                    ->middleware('permission:catalog.edit')
                    ->name('destroy');
            });

            // ─── واحدهای فروش ───────────────────────────────────────
            Route::prefix('units')->name('units.')->group(function (): void {
                Route::get('/', [UnitController::class, 'index'])
                    ->middleware('permission:catalog.view')
                    ->name('index');

                Route::post('/', [UnitController::class, 'store'])
                    ->middleware('permission:catalog.edit')
                    ->name('store');

                Route::put('{unit}', [UnitController::class, 'update'])
                    ->middleware('permission:catalog.edit')
                    ->name('update');

                Route::delete('{unit}', [UnitController::class, 'destroy'])
                    ->middleware('permission:catalog.delete')
                    ->name('destroy');
            });

            /*
             | ─── قیمت، جشنواره و سقف ───────────────────────────────
             |
             | نوع کالا در مسیر است (`products` یا `packages`) چون قیمت
             | پکیج مستقل از اجزای آن است و همان ساختار را دارد.
             |
             | دسترسی: دیدن با `prices.view`. مسیر ذخیره «یکی از» سه دسترسی
             | `prices.edit` (قیمت و پله‌ها)، `festivals.edit` (جشنواره) و
             | `limits.edit` (سقف خرید و سقف اعتبار) را می‌خواهد، و خودِ
             | کنترلر هر بخش را جدا بررسی می‌کند: بخشی که دسترسی‌اش نیست و
             | در درخواست عوض شده باشد ۴۰۳ می‌دهد.
             */
            Route::prefix('pricing')->name('pricing.')->group(function (): void {
                Route::get('/', [PricingController::class, 'index'])
                    ->middleware('permission:prices.view')
                    ->name('index');

                Route::get('{type}/{id}', [PricingController::class, 'show'])
                    ->middleware('permission:prices.view')
                    ->whereNumber('id')
                    ->name('show');

                Route::put('{type}/{id}', [PricingController::class, 'update'])
                    ->middleware('permission:prices.edit|festivals.edit|limits.edit')
                    ->whereNumber('id')
                    ->name('update');
            });

            // ─── ورود و خروج اکسل ───────────────────────────────────
            Route::prefix('excel')->name('excel.')->middleware('throttle:30,1,excel')->group(function (): void {
                Route::get('products', [ExcelController::class, 'exportProducts'])
                    ->middleware('permission:catalog.view')
                    ->name('products.export');

                Route::post('products', [ExcelController::class, 'importProducts'])
                    ->middleware('permission:catalog.edit')
                    ->name('products.import');

                Route::get('prices', [ExcelController::class, 'exportPrices'])
                    ->middleware('permission:prices.view')
                    ->name('prices.export');

                Route::post('prices', [ExcelController::class, 'importPrices'])
                    ->middleware('permission:prices.edit')
                    ->name('prices.import');

                Route::get('inventory', [ExcelController::class, 'exportInventory'])
                    ->middleware('permission:inventory.view')
                    ->name('inventory.export');

                Route::post('inventory', [ExcelController::class, 'importInventory'])
                    ->middleware('permission:inventory.adjust')
                    ->name('inventory.import');
            });

            // ─── تنظیم‌های سراسری ───────────────────────────────────
            Route::prefix('settings')->name('settings.')->group(function (): void {
                Route::get('/', [SettingController::class, 'index'])
                    ->middleware('permission:settings.manage')
                    ->name('index');

                Route::put('/', [SettingController::class, 'update'])
                    ->middleware('permission:settings.manage')
                    ->name('update');

                Route::post('post-logo', [SettingController::class, 'uploadPostLogo'])
                    ->middleware('permission:settings.manage')
                    ->name('post_logo.upload');

                Route::delete('post-logo', [SettingController::class, 'deletePostLogo'])
                    ->middleware('permission:settings.manage')
                    ->name('post_logo.delete');

                Route::post('invoice-stamp', [SettingController::class, 'uploadInvoiceStamp'])
                    ->middleware('permission:settings.manage')
                    ->name('invoice_stamp.upload');

                Route::delete('invoice-stamp', [SettingController::class, 'deleteInvoiceStamp'])
                    ->middleware('permission:settings.manage')
                    ->name('invoice_stamp.delete');

                // عکس داخل متن صفحه‌های اطلاعاتی؛ مسیرش در متن صفحه نوشته می‌شود.
                Route::post('page-image', [SettingController::class, 'uploadPageImage'])
                    ->middleware('permission:settings.manage')
                    ->name('page_image.upload');

                // بنرهای صفحهٔ اصلی. ویرایش با POST است (فرم چندبخشی).
                Route::middleware('permission:settings.manage')
                    ->prefix('banners')
                    ->name('banners.')
                    ->group(function (): void {
                        Route::get('/', [BannerController::class, 'index'])->name('index');
                        Route::post('/', [BannerController::class, 'store'])->name('store');
                        Route::get('link-options', [BannerController::class, 'linkOptions'])->name('link_options');
                        Route::put('order', [BannerController::class, 'reorder'])->name('reorder');
                        Route::post('{banner}', [BannerController::class, 'update'])->name('update');
                        Route::delete('{banner}', [BannerController::class, 'destroy'])->name('destroy');
                    });
            });

            // ─── مشتری‌ها و گروه‌ها ──────────────────────────────────
            Route::prefix('customer-groups')->name('customer_groups.')->group(function (): void {
                Route::get('/', [CustomerGroupController::class, 'index'])
                    ->middleware('permission:customers.view')
                    ->name('index');

                Route::post('/', [CustomerGroupController::class, 'store'])
                    ->middleware('permission:customer_groups.edit')
                    ->name('store');

                Route::put('{group}', [CustomerGroupController::class, 'update'])
                    ->middleware('permission:customer_groups.edit')
                    ->name('update');

                Route::delete('{group}', [CustomerGroupController::class, 'destroy'])
                    ->middleware('permission:customer_groups.edit')
                    ->name('destroy');

                Route::post('{group}/apply-credit-default', [CreditController::class, 'applyGroupDefault'])
                    ->middleware('permission:customer_groups.edit')
                    ->name('apply-credit-default');
            });

            // جستجوی سراسری پنل (Ctrl+K)؛ هر گروه با دسترسی خودش در کنترلر بسته می‌شود.
            Route::get('search', GlobalSearchController::class)
                ->middleware('throttle:120,1,admin-search')
                ->name('search');

            Route::prefix('customers')->name('customers.')->group(function (): void {
                Route::post('/', [CustomerController::class, 'store'])
                    ->middleware(['permission:customers.edit', 'throttle:30,1,customers-edit'])
                    ->name('store');

                Route::get('/', [CustomerController::class, 'index'])
                    ->middleware('permission:customers.view')
                    ->name('index');

                Route::get('export', [CustomerController::class, 'export'])
                    ->middleware(['permission:customers.view', 'throttle:20,1,customers-view'])
                    ->name('export');

                Route::get('group-options', [CustomerController::class, 'groupOptions'])
                    ->middleware('permission:customers.view')
                    ->name('group-options');

                Route::get('{customer}', [CustomerController::class, 'show'])
                    ->middleware('permission:customers.view')
                    ->name('show');

                Route::put('{customer}', [CustomerController::class, 'update'])
                    ->middleware('permission:customers.edit')
                    ->name('update');

                Route::put('{customer}/password', [CustomerController::class, 'setPassword'])
                    ->middleware(['permission:customers.edit', 'throttle:20,1,customers-edit'])
                    ->name('password');

                Route::get('{customer}/credit', [CreditController::class, 'ledger'])
                    ->middleware('permission:credit.view')
                    ->name('credit');
            });

            // ─── گزارش‌ها ────────────────────────────────────────────
            Route::prefix('reports')->name('reports.')->middleware('throttle:60,1,reports')->group(function (): void {
                // ارزش موجودی به تفکیک مالک (همان خروجی stock/by-owner).
                Route::get('inventory', [StockController::class, 'byOwner'])
                    ->middleware(['permission:reports.inventory', 'permission:inventory.view_costs'])
                    ->name('inventory');

                Route::get('sales', [ReportController::class, 'sales'])
                    ->middleware('permission:reports.sales')
                    ->name('sales');

                Route::get('partner-profit', [ReportController::class, 'partnerProfit'])
                    ->middleware('permission:reports.finance')
                    ->name('partner-profit');

                Route::get('partner-profit/{owner}', [ReportController::class, 'partnerProfitDetail'])
                    ->middleware('permission:reports.finance')
                    ->name('partner-profit.detail');

                Route::get('vat', [ReportController::class, 'vat'])
                    ->middleware('permission:reports.finance')
                    ->name('vat');

                Route::get('cheques', [ReportController::class, 'cheques'])
                    ->middleware('permission:reports.finance')
                    ->name('cheques');

                Route::get('outstanding', [ReportController::class, 'outstanding'])
                    ->middleware('permission:reports.finance')
                    ->name('outstanding');

                Route::get('credit', [ReportController::class, 'credit'])
                    ->middleware('permission:reports.finance')
                    ->name('credit');
            });

            // ─── کاربران و نقش‌ها ───────────────────────────────────
            Route::prefix('users')->name('users.')->group(function (): void {
                Route::get('/', [UserController::class, 'index'])
                    ->middleware('permission:users.manage')
                    ->name('index');

                Route::post('/', [UserController::class, 'store'])
                    ->middleware('permission:users.manage')
                    ->name('store');

                Route::get('role-options', [UserController::class, 'roleOptions'])
                    ->middleware('permission:users.manage')
                    ->name('role-options');

                Route::put('{user}', [UserController::class, 'update'])
                    ->middleware('permission:users.manage')
                    ->name('update');

                Route::delete('{user}', [UserController::class, 'destroy'])
                    ->middleware('permission:users.manage')
                    ->name('destroy');
            });

            Route::prefix('roles')->name('roles.')->group(function (): void {
                Route::get('/', [RoleController::class, 'index'])
                    ->middleware('permission:roles.manage')
                    ->name('index');

                Route::post('/', [RoleController::class, 'store'])
                    ->middleware('permission:roles.manage')
                    ->name('store');

                Route::put('{role}', [RoleController::class, 'update'])
                    ->middleware('permission:roles.manage')
                    ->name('update');

                Route::delete('{role}', [RoleController::class, 'destroy'])
                    ->middleware('permission:roles.manage')
                    ->name('destroy');
            });

            // ─── لاگ تغییرات ────────────────────────────────────────
            Route::get('activity-log', [ActivityLogController::class, 'index'])
                ->middleware('permission:activity_log.view')
                ->name('activity-log');

            // ─── پشتیبانی (تیکت) ────────────────────────────────────
            Route::prefix('tickets')->name('tickets.')->group(function (): void {
                Route::middleware('permission:tickets.view')->group(function (): void {
                    Route::get('/', [AdminTicketController::class, 'index'])->name('index');
                    Route::get('summary', [AdminTicketController::class, 'summary'])->name('summary');
                    Route::get('{ticket}', [AdminTicketController::class, 'show'])->name('show');
                    Route::get('{ticket}/messages/{message}/attachment', [AdminTicketController::class, 'attachment'])
                        ->name('attachment');
                });

                Route::middleware('permission:tickets.reply')->group(function (): void {
                    Route::post('{ticket}/messages', [AdminTicketController::class, 'reply'])->name('reply');
                    Route::post('{ticket}/close', [AdminTicketController::class, 'close'])->name('close');
                    Route::post('{ticket}/reopen', [AdminTicketController::class, 'reopen'])->name('reopen');
                });
            });

            // ─── نظرات ──────────────────────────────────────────────
            Route::prefix('reviews')->name('reviews.')
                ->middleware('permission:reviews.moderate')
                ->group(function (): void {
                    Route::get('/', [AdminReviewController::class, 'index'])->name('index');
                    Route::post('{review}/approve', [AdminReviewController::class, 'approve'])->name('approve');
                    Route::post('{review}/reject', [AdminReviewController::class, 'reject'])->name('reject');
                    Route::delete('{review}', [AdminReviewController::class, 'destroy'])->name('destroy');
                });

            /*
             | ─── سطح و امتیاز مشتری ──────────────────────────────
             |
             | سطح‌ها (مدیریت)، دفتر امتیاز و تغییر دستی امتیاز، و قفل سطح
             | و سقف چک هر مشتری. سه دسترسی جداست: دیدن، مدیریت سطح و
             | تنظیم مشتری، و تغییر دستی امتیاز.
             |
             | @see docs/LOYALTY_PLAN.md
             */
            Route::prefix('loyalty/levels')->name('loyalty.levels.')->group(function (): void {
                Route::get('/', [LoyaltyLevelController::class, 'index'])
                    ->middleware('permission:loyalty.view')
                    ->name('index');

                Route::post('/', [LoyaltyLevelController::class, 'store'])
                    ->middleware('permission:loyalty.manage')
                    ->name('store');

                Route::put('{level}', [LoyaltyLevelController::class, 'update'])
                    ->middleware('permission:loyalty.manage')
                    ->whereNumber('level')
                    ->name('update');

                Route::delete('{level}', [LoyaltyLevelController::class, 'destroy'])
                    ->middleware('permission:loyalty.manage')
                    ->whereNumber('level')
                    ->name('destroy');
            });

            Route::prefix('customers/{customer}')->name('customers.')
                ->where(['customer' => '[0-9]+'])
                ->group(function (): void {
                    Route::get('points', [CustomerLoyaltyController::class, 'points'])
                        ->middleware('permission:loyalty.view')
                        ->name('points');

                    Route::post('points', [CustomerLoyaltyController::class, 'adjust'])
                        ->middleware('permission:loyalty.adjust')
                        ->name('points.adjust');

                    Route::put('loyalty', [CustomerLoyaltyController::class, 'update'])
                        ->middleware('permission:loyalty.manage')
                        ->name('loyalty.update');
                });

            /*
             | ─── انبار ─────────────────────────────────────────────
             |
             | شرکا، رسید ورود، موجودی و حرکت‌ها. دسترسی‌ها جدا هستند
             | چون نقش‌ها واقعاً جدا هستند: انباردار رسید می‌زند ولی
             | درصد سهم شریک را نمی‌بیند، و مدیر فروش موجودی را می‌بیند
             | ولی رسید نمی‌زند.
             */
            /*
             | ─── اعتبار مشتری‌ها ────────────────────────────────────
             |
             | اعتبار دستی حذف شد؛ این فقط جستجوی مشتری است — دفتر هر
             | مشتری از `customers.credit` بالا خوانده می‌شود.
             */
            Route::prefix('credit')->name('credit.')->group(function (): void {
                Route::get('/', [CreditController::class, 'index'])
                    ->middleware('permission:credit.view')
                    ->name('index');

                Route::get('customers', [CreditController::class, 'searchCustomers'])
                    ->middleware('permission:credit.view')
                    ->name('customers');
            });

            Route::prefix('owners')->name('owners.')->group(function (): void {
                Route::get('/', [OwnerController::class, 'index'])
                    ->middleware('permission:partners.view')
                    ->name('index');

                Route::post('/', [OwnerController::class, 'store'])
                    ->middleware('permission:partners.edit')
                    ->name('store');

                Route::put('{owner}', [OwnerController::class, 'update'])
                    ->middleware('permission:partners.edit')
                    ->name('update');

                // غیرفعال می‌کند؛ شریکی که موجودی دارد حذف نمی‌شود.
                Route::delete('{owner}', [OwnerController::class, 'destroy'])
                    ->middleware('permission:partners.edit')
                    ->name('destroy');
            });

            Route::prefix('receipts')->name('receipts.')->group(function (): void {
                Route::get('/', [GoodsReceiptController::class, 'index'])
                    ->middleware('permission:inventory.view')
                    ->name('index');

                Route::get('form-options', [GoodsReceiptController::class, 'formOptions'])
                    ->middleware('permission:inventory.receive')
                    ->name('form-options');

                Route::get('{receipt}', [GoodsReceiptController::class, 'show'])
                    ->middleware('permission:inventory.view')
                    ->name('show');

                // ویرایش و حذف ندارد: رسید ثبت‌شده تاریخ است.
                Route::post('/', [GoodsReceiptController::class, 'store'])
                    ->middleware('permission:inventory.receive')
                    ->name('store');
            });

            Route::prefix('stock')->name('stock.')->group(function (): void {
                Route::get('/', [StockController::class, 'index'])
                    ->middleware('permission:inventory.view')
                    ->name('index');

                Route::get('movements', [StockController::class, 'movements'])
                    ->middleware('permission:inventory.view')
                    ->name('movements');

                Route::get('by-owner', [StockController::class, 'byOwner'])
                    ->middleware(['permission:ownership.view', 'permission:inventory.view_costs'])
                    ->name('by-owner');

                Route::get('products/{product}/lots', [StockController::class, 'lots'])
                    ->middleware('permission:inventory.view')
                    ->name('lots');

                Route::post('lots/{lot}/adjust', [StockController::class, 'adjust'])
                    ->middleware('permission:inventory.adjust')
                    ->name('adjust');
            });

            /*
             | ─── ثبت سفارش برای مشتری ──────────────────────────────
             |
             | ادمین روی سبد و سفارش خود مشتری کار می‌کند. همهٔ مسیرها یک
             | دسترسی دارند؛ عبور از حد استاندارد چک دسترسی جدا
             | (`orders.exceed_limits`) می‌خواهد که در کنترلر بسته می‌شود،
             | چون فقط وقتی درخواست `exceed` دارد لازم است.
             */
            Route::prefix('order-desk')->name('order-desk.')
                ->middleware(['permission:orders.create_for_customer', 'throttle:240,1,order-desk'])
                ->group(function (): void {
                    Route::get('customers', [CustomerOrderDeskController::class, 'customers'])
                        ->name('customers');

                    Route::prefix('{customer}')->where(['customer' => '[0-9]+'])->group(function (): void {
                        Route::get('/', [CustomerOrderDeskController::class, 'show'])->name('show');
                        Route::get('items', [CustomerOrderDeskController::class, 'items'])->name('items');

                        Route::post('cart/items', [CustomerOrderDeskController::class, 'addItem'])->name('cart.add');
                        Route::put('cart/items/{cartItem}', [CustomerOrderDeskController::class, 'updateItem'])
                            ->whereNumber('cartItem')->name('cart.update');
                        Route::delete('cart/items/{cartItem}', [CustomerOrderDeskController::class, 'removeItem'])
                            ->whereNumber('cartItem')->name('cart.remove');
                        Route::delete('cart', [CustomerOrderDeskController::class, 'clear'])->name('cart.clear');

                        Route::post('addresses', [CustomerOrderDeskController::class, 'addAddress'])->name('addresses.store');
                        Route::post('preview', [CustomerOrderDeskController::class, 'preview'])->name('preview');
                        Route::post('orders', [CustomerOrderDeskController::class, 'place'])->name('orders.store');
                    });
                });

            /*
             | ─── سفارش‌ها ──────────────────────────────────────────
             |
             | یک مسیر برای همه گذارهای مرحله، و دسترسی لازم به
             | **مرحله مقصد** بسته است (نگاشت SPEC بخش ۱۷). بررسی‌اش در
             | کنترلر است، چون از روی مقصد تعیین می‌شود نه از روی مسیر.
             */
            Route::prefix('orders')->name('orders.')->group(function (): void {
                Route::get('/', [OrderController::class, 'index'])
                    ->middleware('permission:orders.view')
                    ->name('index');

                // پیش از `{order}` می‌آید، وگرنه «board» شناسه سفارش
                // خوانده می‌شود (همان نکته‌ای که مسیر bulk محصول دارد).
                Route::get('board', [OrderController::class, 'board'])
                    ->middleware('permission:orders.view')
                    ->name('board');

                // خروجی و عملیات گروهی — پیش از `{order}` تا «export» و
                // «bulk-stage» شناسه سفارش خوانده نشوند. دسترسی گذار
                // مرحله مثل تک‌سفارش در کنترلر و از روی مقصد بسته می‌شود.
                Route::post('export/{kind}', [OrderController::class, 'export'])
                    ->middleware('permission:orders.view')
                    ->name('export');

                Route::post('bulk-stage', [OrderController::class, 'bulkStage'])
                    ->middleware('permission:orders.view')
                    ->name('bulk_stage');

                Route::get('{order}', [OrderController::class, 'show'])
                    ->middleware('permission:orders.view')
                    ->name('show');

                Route::post('{order}/stage', [OrderController::class, 'advance'])
                    ->middleware('permission:orders.view')
                    ->name('stage');

                Route::post('{order}/payments', [PaymentController::class, 'store'])
                    ->middleware('permission:payments.review')
                    ->name('payments.store');

                Route::get('{order}/invoice', [OrderController::class, 'invoice'])
                    ->middleware('permission:orders.view')
                    ->name('invoice');

                Route::post('{order}/lines/{line}/return', [OrderController::class, 'returnLine'])
                    ->middleware('permission:orders.return')
                    ->name('lines.return');

                // استرداد پول مرجوعی: کار حسابدار، مثل بررسی پرداخت.
                Route::post('{order}/refunds', [OrderController::class, 'refund'])
                    ->middleware('permission:payments.review')
                    ->name('refunds.store');
            });

            // ─── دفتر مالکیت ────────────────────────────────────────
            Route::prefix('ownership')->name('ownership.')->group(function (): void {
                Route::get('lines/{line}/allocations', [OwnershipController::class, 'lineAllocations'])
                    ->middleware('permission:ownership.view')
                    ->name('allocations');

                Route::post('allocations/{allocation}/reassign', [OwnershipController::class, 'reassign'])
                    ->middleware('permission:ownership.transfer')
                    ->name('reassign');

                Route::get('transfers', [OwnershipController::class, 'transfers'])
                    ->middleware('permission:ownership.view')
                    ->name('transfers.index');

                Route::post('transfers', [OwnershipController::class, 'transfer'])
                    ->middleware('permission:ownership.transfer')
                    ->name('transfers.store');
            });

            // ─── شرکا و تسویه‌ها ────────────────────────────────────
            Route::prefix('settlements')->name('settlements.')->group(function (): void {
                Route::get('/', [SettlementController::class, 'index'])
                    ->middleware('permission:partners.view')
                    ->name('index');

                Route::get('{owner}', [SettlementController::class, 'show'])
                    ->middleware('permission:partners.view')
                    ->name('show');

                Route::post('{owner}', [SettlementController::class, 'store'])
                    ->middleware('permission:settlements.manage')
                    ->name('store');
            });

            // ─── میز چک: چک‌های نقدنشده، به ترتیب سررسید ──────────────
            Route::get('cheques', [ChequeController::class, 'index'])
                ->middleware('permission:payments.view')
                ->name('cheques.index');

            // ─── پرداخت‌ها و چک‌ها ─────────────────────────────────
            Route::prefix('payments')->name('payments.')->group(function (): void {
                Route::get('/', [PaymentController::class, 'index'])
                    ->middleware('permission:payments.view')
                    ->name('index');

                Route::get('{payment}/document', [PaymentController::class, 'document'])
                    ->middleware('permission:payments.view')
                    ->name('document');

                Route::post('{payment}/approve', [PaymentController::class, 'approve'])
                    ->middleware('permission:payments.review')
                    ->name('approve');

                Route::post('{payment}/reject', [PaymentController::class, 'reject'])
                    ->middleware('permission:payments.review')
                    ->name('reject');

                // مراحل بررسی چک؛ دسترسی هر مرحله در خود کنترلر سنجیده می‌شود.
                Route::post('{payment}/cheque-step', [PaymentController::class, 'chequeStep'])
                    ->middleware('permission:payments.view')
                    ->name('cheque-step');

                // وضعیت بانکی چک، دسترسی جدا دارد.
                Route::post('{payment}/cheque', [PaymentController::class, 'cheque'])
                    ->middleware('permission:cheques.manage')
                    ->name('cheque');

                // اصلاح تاریخ برگشت چکِ برگشتی (مبنای جریمه‌ی روزانه).
                Route::patch('{payment}/bounced-at', [PaymentController::class, 'bouncedAt'])
                    ->middleware('permission:cheques.manage')
                    ->name('bounced-at');
            });
        });
});

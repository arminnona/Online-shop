<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Account\OrderController as AccountOrderController;
use App\Http\Controllers\Api\V1\Account\ProfileController;
use App\Http\Controllers\Api\V1\Admin\AttributeDefinitionController;
use App\Http\Controllers\Api\V1\Admin\CategoryController;
use App\Http\Controllers\Api\V1\Admin\CreditController;
use App\Http\Controllers\Api\V1\Admin\CustomerLoyaltyController;
use App\Http\Controllers\Api\V1\Admin\GoodsReceiptController;
use App\Http\Controllers\Api\V1\Admin\LoyaltyLevelController;
use App\Http\Controllers\Api\V1\Admin\MediaController;
use App\Http\Controllers\Api\V1\Admin\OrderController;
use App\Http\Controllers\Api\V1\Admin\OwnerController;
use App\Http\Controllers\Api\V1\Admin\PackageController;
use App\Http\Controllers\Api\V1\Admin\PaymentController;
use App\Http\Controllers\Api\V1\Admin\PricingController;
use App\Http\Controllers\Api\V1\Admin\ProductController;
use App\Http\Controllers\Api\V1\Admin\SettingController;
use App\Http\Controllers\Api\V1\Admin\StockController;
use App\Http\Controllers\Api\V1\Admin\UnitController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\Shop\AuthController;
use App\Http\Controllers\Api\V1\Shop\CartController;
use App\Http\Controllers\Api\V1\Shop\CatalogController;
use App\Http\Controllers\Api\V1\Shop\CheckoutController;
use App\Http\Controllers\Api\V1\Shop\FestivalController;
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

    // ─── عمومی ──────────────────────────────────────────────────────
    Route::prefix('shop')->name('shop.')->group(function (): void {

        Route::prefix('auth')->name('auth.')->group(function (): void {
            /*
             | محدودیت نرخ دو لایه دارد: اینجا روی IP، تا یک ربات نتواند
             | صدها شماره را امتحان کند؛ و در OtpService روی شماره، طبق
             | SPEC بخش ۱.
             */
            Route::post('otp/request', [AuthController::class, 'requestOtp'])
                ->middleware('throttle:10,1')
                ->name('otp.request');

            Route::post('otp/verify', [AuthController::class, 'verifyOtp'])
                ->middleware('throttle:20,1')
                ->name('otp.verify');

            Route::post('login', [AuthController::class, 'login'])
                ->middleware('throttle:10,1')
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
        Route::get('festival', FestivalController::class)->name('festival');

        /*
         | ─── کاتالوگ عمومی ────────────────────────────────────────
         |
         | بدون احراز هویت: مهمان باید فروشگاه را ببیند و فقط برای
         | پرداخت وارد شود (SPEC بخش ۱۳). ولی مسیرها `auth:sanctum`
         | اختیاری دارند — اگر کوکی نشست بیاید، قیمت گروه همان مشتری
         | اعمال می‌شود.
         */
        Route::get('brand', [CatalogController::class, 'brand'])->name('brand');
        Route::get('home', [CatalogController::class, 'home'])->name('home');
        Route::get('categories', [CatalogController::class, 'categories'])->name('categories');
        Route::get('categories/{slug}', [CatalogController::class, 'category'])->name('category');
        Route::get('products/{slug}', [CatalogController::class, 'product'])->name('product');
        Route::get('packages/{slug}', [CatalogController::class, 'package'])->name('package');
        Route::get('search', [CatalogController::class, 'search'])->name('search');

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
                    ->middleware('throttle:20,1')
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
                    ->middleware('throttle:30,1')
                    ->name('pay');

                // فاکتور یا پیش‌فاکتور؛ کدام‌یک، از خود سفارش درمی‌آید.
                Route::get('{order}/invoice', [AccountOrderController::class, 'invoice'])
                    ->name('invoice');
            });

            Route::get('dashboard', [ProfileController::class, 'dashboard'])->name('dashboard');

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
        });

    // ─── پنل شریک ───────────────────────────────────────────────────
    Route::prefix('partner')->name('partner.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {
            // فاز ۲: موجودی من، فروش‌های من، سود و کارمزد، تسویه‌ها
        });

    // ─── پنل ادمین ──────────────────────────────────────────────────
    Route::prefix('admin')->name('admin.')
        ->middleware(['auth:sanctum'])
        ->group(function (): void {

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
             | دسترسی: دیدن با `prices.view`، و ذخیره با `prices.edit`.
             | جشنواره و سقف دسترسی جدا دارند (`festivals.edit` و
             | `limits.edit`)، ولی چون در یک فرم ذخیره می‌شوند، مسیر
             | ذخیره هر سه را می‌خواهد.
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

            // ─── تنظیم‌های سراسری ───────────────────────────────────
            Route::prefix('settings')->name('settings.')->group(function (): void {
                Route::get('/', [SettingController::class, 'index'])
                    ->middleware('permission:settings.manage')
                    ->name('index');

                Route::put('/', [SettingController::class, 'update'])
                    ->middleware('permission:settings.manage')
                    ->name('update');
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
             | ─── اعتبار دستی ───────────────────────────────────────
             |
             | جستجوی مشتری پیش از `{credit?}`‌دار نیست چون این
             | کنترلر شناسه در URL نمی‌گیرد؛ ترتیب مسیرها مهم نیست.
             */
            Route::prefix('credit')->name('credit.')->group(function (): void {
                Route::get('customers', [CreditController::class, 'searchCustomers'])
                    ->middleware('permission:credit.grant')
                    ->name('customers');

                Route::get('/', [CreditController::class, 'index'])
                    ->middleware('permission:credit.view')
                    ->name('index');

                Route::post('grant', [CreditController::class, 'grant'])
                    ->middleware('permission:credit.grant')
                    ->name('grant');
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
                    ->middleware('permission:ownership.view')
                    ->name('by-owner');

                Route::get('products/{product}/lots', [StockController::class, 'lots'])
                    ->middleware('permission:inventory.view')
                    ->name('lots');

                Route::post('lots/{lot}/adjust', [StockController::class, 'adjust'])
                    ->middleware('permission:inventory.adjust')
                    ->name('adjust');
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
            });

            // ─── پرداخت‌ها و چک‌ها ─────────────────────────────────
            Route::prefix('payments')->name('payments.')->group(function (): void {
                Route::get('/', [PaymentController::class, 'index'])
                    ->middleware('permission:payments.view')
                    ->name('index');

                Route::post('{payment}/approve', [PaymentController::class, 'approve'])
                    ->middleware('permission:payments.review')
                    ->name('approve');

                Route::post('{payment}/reject', [PaymentController::class, 'reject'])
                    ->middleware('permission:payments.review')
                    ->name('reject');

                // وضعیت بانکی چک، دسترسی جدا دارد.
                Route::post('{payment}/cheque', [PaymentController::class, 'cheque'])
                    ->middleware('permission:cheques.manage')
                    ->name('cheque');
            });
        });
});

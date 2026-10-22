<?php

declare(strict_types=1);

namespace App\Providers;

use App\Console\Commands\TelegramBotCommand;
use App\Domain\Identity\Roles;
use App\Domain\Ordering\OrderMonthlyTally;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Pricing\MonthlyPurchaseTally;
use App\Domain\Support\TicketMessageAdded;
use App\Domain\Telegram\Bot\AdminBot;
use App\Domain\Telegram\Bot\BotNotifier;
use App\Domain\Telegram\Bot\NotifyAdminJob;
use App\Domain\Telegram\TelegramClient;
use App\Models\Brand;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Package;
use App\Models\Payment;
use App\Models\Product;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\Settings;
use App\Support\ShopCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /*
         | بات مدیریت با **توکن جدا** کار می‌کند (`services.telegram_admin`).
         | هر کلاسی که با مدیر حرف می‌زند همان کلاینت را می‌گیرد؛ بقیه
         | (هم‌گام‌سازی کانال) کلاینت پیش‌فرض، یعنی بات کانال.
         */
        foreach ([AdminBot::class, BotNotifier::class, TelegramBotCommand::class] as $consumer) {
            $this->app->when($consumer)->needs(TelegramClient::class)
                ->give(fn (): TelegramClient => new TelegramClient('telegram_admin'));
        }

        /*
         | یک نمونه در هر درخواست، نه یک نمونه در کل عمر برنامه.
         |
         | `singleton` زیر FrankenPHP در حالت worker بین درخواست‌ها باقی
         | می‌ماند و تنظیمی که ادمین عوض کرده را تا راه‌اندازی دوباره
         | نمی‌دید. `scoped` با پایان هر درخواست دور ریخته می‌شود.
         */
        $this->app->scoped(Settings::class);

        /*
         | سقف ماهانه، از سفارش‌های واقعی.
         |
         | پیش از ساخته شدن جدول سفارش، `NoOrdersYetTally` اینجا بسته
         | بود و همیشه صفر برمی‌گرداند؛ قاعده سقف از همان موقع کامل
         | نوشته و تست شده بود و تنها چیزی که عوض شد همین یک خط است.
         | آن کلاس نگه داشته شده تا تستی که سابقه خرید برایش مهم نیست
         | بتواند جایش بگذارد.
         |
         | @see docs/DECISIONS.md تصمیم ۵۹
         */
        $this->app->bind(MonthlyPurchaseTally::class, OrderMonthlyTally::class);
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configureDates();
        $this->configureUrls();
        $this->configureAuthorization();
        $this->configureAdminBotNotifications();

        // تغییر کاتالوگ، کش پاسخ‌های عمومی را کهنه می‌کند.
        ShopCache::listen();
    }

    /**
     * فیش یا چک در انتظار تأیید و پیام تازه مشتری در تیکت، به بات مدیریت
     * خبر می‌دهند (در صف؛ بدون `TELEGRAM_ADMIN_CHAT_ID` کاری نمی‌کنند).
     *
     * فیش ۲۰ ثانیه دیرتر خبر می‌دهد: عکسش بعد از ساخته شدن پرداخت ضمیمه می‌شود.
     */
    private function configureAdminBotNotifications(): void
    {
        Payment::created(function (Payment $payment): void {
            if ($payment->status === PaymentStatus::Pending) {
                NotifyAdminJob::dispatch('payment', $payment->id)
                    ->delay(now()->addSeconds(20))
                    ->afterCommit();
            }
        });

        Event::listen(function (TicketMessageAdded $event): void {
            if ($event->message->fromCustomer()) {
                NotifyAdminJob::dispatch('ticket', $event->message->id)->afterCommit();
            }
        });
    }

    /**
     * سخت‌گیری روی مدل‌ها تا خطاها در توسعه زودتر پیدا شوند.
     */
    private function configureModels(): void
    {
        // خواندن رابطه بارگذاری‌نشده، نوشتن ستون ناموجود و دسترسی به
        // صفت غایب خطا می‌دهد — ولی در production خطا نمی‌دهیم تا
        // یک اشتباه کوچک صفحه را نخواباند.
        Model::shouldBeStrict(! $this->app->isProduction());

        // مبالغ ریال عدد صحیح‌اند؛ اتصال باید همیشه تراکنش را جدی بگیرد.
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->isProduction()) {
            DB::prohibitDestructiveCommands();
        }

        $this->configureMorphMap();
    }

    /**
     * نام کوتاه برای ستون‌های چندریختی.
     *
     * بدون این نقشه، نام کامل کلاس در دیتابیس می‌نشیند و جابجایی یک
     * کلاس، ردیف‌های قیمت و تصویر و سقف را بی‌معنا می‌کند.
     *
     * فقط مدل‌هایی که واقعاً در ستون چندریختی می‌نشینند فهرست شده‌اند.
     * `enforceMorphMap` را امتحان کردیم و درست کار نمی‌کند: آن حالت هر
     * مدلی را که در نقشه نباشد رد می‌کند، و لاگ فعالیت (activitylog)
     * موضوعش را هم چندریختی ذخیره می‌کند — یعنی **همه** مدل‌ها باید در
     * فهرست می‌آمدند و هر مدل تازه، تا ثبت نشدن، برنامه را می‌شکست.
     *
     * @see docs/DECISIONS.md تصمیم ۵۷
     */
    private function configureMorphMap(): void
    {
        Relation::morphMap([
            'product' => Product::class,
            'package' => Package::class,
            'category' => Category::class,
            'brand' => Brand::class,
            'receipt' => GoodsReceipt::class,
            'payment' => Payment::class,
            'ticket_message' => TicketMessage::class,
        ]);
    }

    /**
     * تاریخ‌ها تغییرناپذیر باشند تا محاسبه‌های مالی و سقف ماهانه با
     * دست‌کاری ناخواسته اشتباه نشوند.
     */
    private function configureDates(): void
    {
        Date::use(CarbonImmutable::class);
    }

    /**
     * پشت Caddy، لینک‌ها باید با همان دامنه و پروتکل بیرونی ساخته شوند.
     */
    private function configureUrls(): void
    {
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }
    }

    /**
     * «مدیر کل» همه دسترسی‌ها را دارد، بدون اینکه فهرستش نگه داشته شود.
     *
     * این‌طوری دسترسی تازه‌ای که در فازهای بعد اضافه می‌شود هم خودکار
     * شامل او می‌شود و جا نمی‌ماند.
     *
     * @see docs/SPEC.md بخش ۱۷
     */
    private function configureAuthorization(): void
    {
        Gate::before(function (User $user, string $ability): ?bool {
            // کاربر مسدود هیچ دسترسی‌ای ندارد، حتی اگر نقشش مدیر کل باشد.
            if (! $user->is_active) {
                return false;
            }

            return $user->hasRole(Roles::SUPER_ADMIN) ? true : null;
        });
    }
}

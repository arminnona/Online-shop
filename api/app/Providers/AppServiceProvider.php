<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->configureModels();
        $this->configureDates();
        $this->configureUrls();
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
}

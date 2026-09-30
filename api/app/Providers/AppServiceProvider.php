<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Identity\Roles;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $this->configureAuthorization();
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

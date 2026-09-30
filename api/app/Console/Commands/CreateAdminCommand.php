<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Mobile;
use App\Domain\Identity\Roles;
use App\Domain\Identity\UserType;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role;

/**
 * ساخت یا به‌روزرسانی حساب مدیر کل.
 *
 * `install.sh` این را بی‌تعامل صدا می‌زند و مقدارها را از متغیر محیطی
 * می‌دهد، تا رمز در تاریخ دستورهای shell نماند.
 *
 * @see docs/SPEC.md بخش ۱۷
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'shop:create-admin
        {--mobile= : شماره موبایل مدیر (یا متغیر ADMIN_MOBILE)}
        {--password= : رمز مدیر (یا متغیر ADMIN_PASSWORD)}
        {--name= : نام مدیر (یا متغیر ADMIN_NAME)}
        {--username= : نام کاربری (یا متغیر ADMIN_USERNAME)}';

    protected $description = 'ساخت حساب مدیر کل با نقش super-admin';

    public function handle(): int
    {
        $mobile = $this->value('mobile', 'ADMIN_MOBILE');
        $password = $this->value('password', 'ADMIN_PASSWORD');
        $name = $this->value('name', 'ADMIN_NAME') ?? 'مدیر';
        $username = $this->value('username', 'ADMIN_USERNAME');

        if ($mobile === null && $this->input->isInteractive()) {
            $mobile = (string) $this->ask('شماره موبایل مدیر');
        }

        if ($password === null && $this->input->isInteractive()) {
            $password = (string) $this->secret('رمز مدیر');
        }

        $normalized = Mobile::normalize($mobile);

        if ($normalized === null) {
            $this->components->error('شماره موبایل درست نیست. نمونه درست: 09123456789');

            return self::FAILURE;
        }

        $validator = Validator::make(
            ['password' => $password],
            ['password' => ['required', 'string', Password::min(8)]],
            ['password.required' => 'رمز اجباری است.', 'password.min' => 'رمز باید حداقل ۸ نویسه باشد.'],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        if (! Role::query()->where('name', Roles::SUPER_ADMIN)->exists()) {
            $this->components->error(
                'نقش مدیر کل وجود ندارد. اول داده اولیه را بسازید: php artisan db:seed'
            );

            return self::FAILURE;
        }

        // ساخت کاربر و دادن نقش با هم انجام می‌شوند، وگرنه ممکن است
        // کاربری بدون نقش بماند و نتواند وارد پنل شود.
        $user = DB::transaction(function () use ($normalized, $password, $name, $username): User {
            $existing = User::query()->where('mobile', $normalized)->first();

            $user = $existing ?? new User;
            $user->mobile = $normalized;
            $user->name = $existing !== null ? $existing->name : $name;
            $user->password = $password;
            $user->type = UserType::Staff;
            $user->is_active = true;

            if ($username !== null && $username !== '') {
                $user->username = $username;
            }

            $user->save();
            $user->assignRole(Roles::SUPER_ADMIN);

            return $user;
        });

        $this->components->info(sprintf(
            '%s حساب مدیر: %s (%s)',
            $user->wasRecentlyCreated ? 'ساخته شد —' : 'به‌روز شد —',
            $user->name,
            Mobile::mask($user->mobile),
        ));

        return self::SUCCESS;
    }

    /**
     * مقدار از گزینه دستور، وگرنه از متغیر محیطی.
     */
    private function value(string $option, string $envKey): ?string
    {
        $fromOption = $this->option($option);

        if (is_string($fromOption) && $fromOption !== '') {
            return $fromOption;
        }

        // getenv و نه env(): مقدار از `docker exec -e` می‌آید، نه از فایل
        // .env — و در حالت production که کانفیگ کش شده، env() فایل را
        // نمی‌خواند و null برمی‌گرداند.
        $fromEnv = getenv($envKey);

        return is_string($fromEnv) && $fromEnv !== '' ? $fromEnv : null;
    }
}

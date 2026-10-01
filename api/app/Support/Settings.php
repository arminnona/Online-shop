<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * خواندن و نوشتن تنظیم‌های سراسری.
 *
 * یک نمونه در هر درخواست ساخته می‌شود (`scoped` در AppServiceProvider)
 * و جدول را **یک بار** می‌خواند. بدون آن، بررسی سقف خرید برای هر ردیف
 * سبد یک پرسش اضافه می‌زد.
 *
 * کلیدی که در `config('shop.setting_defaults')` نباشد خطا می‌دهد، نه
 * null: غلط تایپی در نام کلید وگرنه بی‌صدا به مقدار خالی تبدیل می‌شد و
 * یک قاعده کسب‌وکار خاموش می‌ماند.
 *
 * @see docs/SPEC.md بخش ۸
 */
final class Settings
{
    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public function get(string $key): mixed
    {
        $defaults = $this->defaults();

        if (! array_key_exists($key, $defaults)) {
            throw new InvalidArgumentException("تنظیم ناشناخته: {$key}");
        }

        return $this->stored()[$key] ?? $defaults[$key];
    }

    public function bool(string $key): bool
    {
        return (bool) $this->get($key);
    }

    public function int(string $key): int
    {
        return (int) $this->get($key);
    }

    public function set(string $key, mixed $value): void
    {
        if (! array_key_exists($key, $this->defaults())) {
            throw new InvalidArgumentException("تنظیم ناشناخته: {$key}");
        }

        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);

        $this->flush();
    }

    /**
     * همه تنظیم‌ها: مقدار ذخیره‌شده روی پیش‌فرض.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return [...$this->defaults(), ...$this->stored()];
    }

    /** کش درون‌درخواستی را دور می‌ریزد؛ تست‌ها و دستورها لازمش دارند. */
    public function flush(): void
    {
        $this->stored = null;
    }

    /**
     * @return array<string, mixed>
     */
    private function stored(): array
    {
        if ($this->stored !== null) {
            return $this->stored;
        }

        /*
         | هنگام نصب، مهاجرت‌ها هنوز اجرا نشده‌اند و این جدول وجود ندارد.
         | دستورهایی که پیش از مهاجرت تنظیمی می‌خوانند نباید بخورند به
         | خطای «relation does not exist»؛ پیش‌فرض‌ها کافی‌اند.
         */
        if (! DB::getSchemaBuilder()->hasTable('settings')) {
            return $this->stored = [];
        }

        return $this->stored = Setting::query()
            ->pluck('value', 'key')
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function defaults(): array
    {
        /** @var array<string, mixed> */
        return config('shop.setting_defaults', []);
    }
}

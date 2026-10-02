<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Inventory\AllocationStrategyType;
use App\Support\Settings;

/**
 * پیش‌فرض کالای تازه، از تنظیم‌های سراسری.
 *
 * فرم ثبت محصول عمداً این فیلدها را **نمی‌پرسد**: «رفتار در ناموجودی»،
 * «آستانه هشدار کمبود» و «روش کسر موجودی» برای بیشتر کالاها یکی هستند و
 * در هر ثبت یک تصمیم اضافه می‌ساختند. ادمین یک بار در تنظیمات مقدارشان
 * را می‌گذارد.
 *
 * همین‌جا و نه در مدل: مقدار پیش‌فرض مدل (`$attributes`) باید همان
 * پیش‌فرض دیتابیس باشد تا ردیف ساخته‌شده با ردیف خوانده‌شده یکی باشد.
 * این‌ها پیش‌فرض **کسب‌وکار** هستند و ادمین عوضشان می‌کند.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۷
 */
final readonly class CatalogDefaults
{
    public function __construct(private Settings $settings) {}

    /**
     * فیلدهایی که فرم نمی‌پرسد و کالای تازه باید داشته باشد.
     *
     * فقط برای **ساخت** به کار می‌رود، نه ویرایش: کالایی که ادمین
     * رفتارش را دستی عوض کرده، با هر ذخیره بعدی به پیش‌فرض برنمی‌گردد.
     *
     * @return array<string, mixed>
     */
    public function forNewProduct(): array
    {
        return [
            'out_of_stock_behavior' => $this->outOfStockBehavior(),
            'low_stock_threshold' => $this->settings->int('catalog.default_low_stock_threshold'),
            'allocation_strategy' => $this->allocationStrategy(),
        ];
    }

    /**
     * پکیج موجودی خودش را ندارد (ظرفیتش از اجزا می‌آید)، پس نه آستانه
     * کمبود دارد و نه روش تخصیص.
     *
     * @return array<string, mixed>
     */
    public function forNewPackage(): array
    {
        return [
            'out_of_stock_behavior' => $this->outOfStockBehavior(),
        ];
    }

    private function outOfStockBehavior(): OutOfStockBehavior
    {
        $value = (string) $this->settings->get('catalog.default_out_of_stock_behavior');

        // تنظیم خراب نباید ثبت کالا را بخواباند؛ رفتار محافظه‌کارانه
        // «نمایش با برچسب ناموجود» است، چون کالا را از فروشگاه حذف
        // نمی‌کند.
        return OutOfStockBehavior::tryFrom($value) ?? OutOfStockBehavior::ShowLabel;
    }

    private function allocationStrategy(): AllocationStrategyType
    {
        $value = (string) $this->settings->get('inventory.default_allocation_strategy');

        // تنظیم خراب نباید ثبت کالا را بخواباند؛ همان قاعده‌ای که
        // «رفتار در ناموجودی» بالا دارد.
        return AllocationStrategyType::tryFrom($value) ?? AllocationStrategyType::EqualRoundRobin;
    }
}

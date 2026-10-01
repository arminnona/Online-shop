<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductStatus;
use App\Models\Product;
use App\Support\Digits;
use App\Support\Slug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * اعتبارسنجی فرم محصول.
 *
 * فرم **چهار فیلد اجباری** دارد و بس: نام، دسته، واحد و قیمت پایه.
 * بقیه ستون‌ها در قاعده‌ها هستند چون API باید بتواند آن‌ها را بگیرد
 * (ویرایش گروهی، ورود اکسل، تغییر تک‌کالایی)، ولی فرم نمی‌پرسدشان:
 *
 *   • کد کالا و نامک خودکار ساخته می‌شوند
 *   • رفتار در ناموجودی، آستانه کمبود و روش تخصیص از تنظیم‌های سراسری
 *     می‌آیند (`CatalogDefaults`)
 *   • جای کشور سازنده و گارانتی و مانند آن، یادداشت آزاد «عنوان +
 *     توضیح» آمده که ادمین هر چه لازم داشت خودش می‌سازد
 *
 * ذخیره پیش‌نویس هم ممکن است، پس «اجباری» تنها وقتی اعمال می‌شود که
 * وضعیت پیش‌نویس نباشد.
 *
 * @see docs/SPEC.md بخش ۴ — docs/DECISIONS.md تصمیم ۶۲ و ۶۶ و ۶۷
 */
class ProductRequest extends FormRequest
{
    /**
     * مقدارهای عددی ممکن است با ارقام فارسی و جداکننده هزارگان بیایند.
     */
    protected function prepareForValidation(): void
    {
        $money = ['base_price_rial', 'credit_cap_per_unit_rial'];
        $counts = ['reserved_for_packages', 'low_stock_threshold'];

        $clean = [];

        foreach (array_merge($money, $counts) as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);

            if ($value === null || $value === '') {
                $clean[$field] = null;

                continue;
            }

            // «۱٬۲۵۰٬۰۰۰» و «1,250,000» هر دو باید عدد شوند.
            $clean[$field] = preg_replace('/[^0-9-]/', '', Digits::toLatin((string) $value));
        }

        if ($clean !== []) {
            $this->merge($clean);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $product = $this->route('product');
        $id = $product instanceof Product ? $product->id : null;

        return [
            // نام و وضعیت فقط هنگام ساخت اجباری‌اند؛ دلیلش پایین.
            'name' => [$this->requirednessOnCreateOnly(), 'string', 'max:200'],
            'sku' => [
                'nullable', 'string', 'max:64',
                Rule::unique('products', 'sku')->ignore($id),
            ],
            'slug' => [
                'nullable', 'string', 'max:220',
                Rule::unique('products', 'slug')->ignore($id),
            ],
            'description' => ['nullable', 'string', 'max:20000'],

            'category_id' => [$this->requiredness('category_id'), 'integer', 'exists:categories,id'],
            'unit_id' => [$this->requiredness('unit_id'), 'integer', 'exists:units,id'],

            /*
             | وضعیت هم برای محصول موجود اجباری نیست.
             |
             | فرم دو دکمه دارد و همیشه وضعیت می‌فرستد، ولی درخواست‌های
             | تک‌فیلدی (یادداشت، تغییر وضعیت از فهرست، ویرایش گروهی)
             | فقط همان یک فیلد را می‌فرستند و نباید رد شوند.
             */
            'status' => [$this->requirednessOnCreateOnly(), Rule::enum(ProductStatus::class)],
            'out_of_stock_behavior' => ['nullable', Rule::enum(OutOfStockBehavior::class)],

            'is_tax_exempt' => ['nullable', 'boolean'],

            // مبالغ ریال و عدد صحیح؛ اعشار پذیرفته نمی‌شود.
            'base_price_rial' => [$this->requiredness('base_price_rial'), 'integer', 'min:0', 'max:999999999999'],
            'credit_cap_per_unit_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],

            'allocation_strategy' => [
                'nullable', 'string',
                Rule::in(config('shop.allocation_strategies')),
            ],
            'reserved_for_packages' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:999999'],

            'irc_code' => ['nullable', 'string', 'max:32'],
            'brand' => ['nullable', 'string', 'max:120'],
            'origin_country' => ['nullable', 'string', 'max:80'],

            // مقدار مشخصه‌ها جداگانه و بر اساس تعریف دسته سنجیده می‌شود.
            'attributes' => ['nullable', 'array'],

            /*
             | یادداشت‌های آزاد: «عنوان + توضیح» که خود ادمین می‌سازد.
             |
             | جای ستون‌هایی را گرفت که برای بیشتر کالاها خالی می‌ماندند
             | (کشور سازنده، گارانتی و مانند آن) ولی در هر فرم یک ردیف
             | می‌گرفتند. عنوان اجباری است چون یادداشتِ بی‌عنوان در
             | صفحه محصول قابل نمایش نیست.
             */
            'notes' => ['nullable', 'array', 'max:20'],
            'notes.*.title' => ['required', 'string', 'max:120'],
            'notes.*.body' => ['nullable', 'string', 'max:2000'],

            // گروه‌های مجاز برای دیدن؛ آرایه خالی یعنی همه گروه‌ها.
            'visible_group_ids' => ['nullable', 'array'],
            'visible_group_ids.*' => ['integer', 'exists:customer_groups,id'],

            // واحدهای فروش اضافی و ضریب تبدیل
            'sales_units' => ['nullable', 'array', 'max:20'],
            'sales_units.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'sales_units.*.factor' => ['required', 'integer', 'min:1', 'max:999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'نام محصول را وارد کنید.',
            'sku.unique' => 'این کد کالا قبلاً استفاده شده است.',
            'slug.unique' => 'این نامک قبلاً استفاده شده است.',
            'category_id.required' => 'دسته محصول را انتخاب کنید.',
            'category_id.exists' => 'دسته انتخاب‌شده پیدا نشد.',
            'unit_id.required' => 'واحد فروش را انتخاب کنید.',
            'base_price_rial.required' => 'قیمت پایه را وارد کنید.',
            'notes.*.title.required' => 'عنوان یادداشت را وارد کنید.',
            'base_price_rial.integer' => 'قیمت باید عدد صحیح به ریال باشد.',
            'allocation_strategy.in' => 'روش کسر موجودی شناخته نشد.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                // یک واحد نمی‌تواند دو بار در فهرست واحدهای فروش بیاید.
                $unitIds = array_column($this->input('sales_units') ?? [], 'unit_id');

                if (count($unitIds) !== count(array_unique($unitIds))) {
                    $validator->errors()->add(
                        'sales_units',
                        'هر واحد فقط یک بار می‌تواند در فهرست واحدهای فروش بیاید.'
                    );
                }

                // واحد پایه ضریب ندارد؛ آوردنش در فهرست واحدها یعنی دو
                // ضریب متفاوت برای یک واحد.
                $baseUnitId = $this->input('unit_id');

                if ($baseUnitId !== null && in_array((int) $baseUnitId, array_map('intval', $unitIds), true)) {
                    $validator->errors()->add(
                        'sales_units',
                        'واحد پایه خودش ضریب ندارد و در فهرست واحدهای فروش نمی‌آید.'
                    );
                }
            },
        ];
    }

    /**
     * این ذخیره، پیش‌نویس است.
     *
     * اگر درخواست وضعیت نفرستاده باشد، وضعیت **ذخیره‌شده** ملاک است.
     * بدون این، یک درخواست تک‌فیلدی روی پیش‌نویس ناقص (مثلاً فقط
     * یادداشت) غیرپیش‌نویس حساب می‌شد و دسته و واحد و قیمت را لازم
     * می‌دانست — چیزی که آن درخواست اصلاً قرار نبود بفرستد.
     */
    public function isDraft(): bool
    {
        $status = $this->input('status');

        if ($status !== null) {
            return $status === ProductStatus::Draft->value;
        }

        $product = $this->route('product');

        return $product instanceof Product && $product->status === ProductStatus::Draft;
    }

    /**
     * فیلد اجباری است یا نه.
     *
     * پیش‌نویس هیچ فیلد اجباری ندارد. برای بقیه وضعیت‌ها، فیلدی که
     * **از قبل روی محصول ذخیره شده** اجباری نیست — تا درخواستی که فقط
     * بخشی از فیلدها را می‌فرستد (ویرایش گروهی، یا فرمی که آن فیلد را
     * نشان نمی‌دهد) مقدار ذخیره‌شده را لازم نداند.
     */
    /**
     * فیلدی که فقط هنگام **ساخت** اجباری است.
     *
     * برای `name` و `status`، که ستونشان در دیتابیس NOT NULL است و
     * معافیت پیش‌نویس به آن‌ها نمی‌خورد: پیش‌نویس بی‌نام پاسخ ۵۰۰
     * می‌داد، نه خطای اعتبارسنجی.
     *
     * ولی برای محصول موجود اجباری نیستند، تا درخواست تک‌فیلدی رد نشود.
     */
    private function requirednessOnCreateOnly(): string
    {
        $product = $this->route('product');

        return $product instanceof Product ? 'nullable' : 'required';
    }

    private function requiredness(string $field): string
    {
        if ($this->isDraft()) {
            return 'nullable';
        }

        $product = $this->route('product');

        if ($product instanceof Product && $product->getAttribute($field) !== null) {
            return 'nullable';
        }

        return 'required';
    }

    /**
     * فیلدهای خود محصول، آماده ذخیره.
     *
     * @return array<string, mixed>
     */
    public function productAttributes(): array
    {
        $data = $this->safe()->except([
            'attributes',
            'visible_group_ids',
            'sales_units',
        ]);

        // کد کالا و نامک خالی یعنی «خودت بساز».
        if (($data['sku'] ?? null) === null || $data['sku'] === '') {
            unset($data['sku']);
        }

        if (($data['slug'] ?? null) === null || $data['slug'] === '') {
            unset($data['slug']);
        } else {
            $data['slug'] = Slug::make($data['slug']);
        }

        // فیلد نافرستاده نباید مقدار قبلی را پاک کند: فرم فقط بخشی از
        // ستون‌ها را می‌فرستد و بقیه دست‌نخورده می‌مانند.
        return array_filter(
            $data,
            fn (string $key): bool => $this->has($key) || in_array($key, ['slug'], true),
            ARRAY_FILTER_USE_KEY,
        );
    }
}

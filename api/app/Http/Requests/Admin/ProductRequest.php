<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Inventory\AllocationStrategyType;
use App\Exceptions\ApiException;
use App\Models\Product;
use App\Support\Digits;
use App\Support\Slug;
use App\Support\UniqueCi;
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
    /** ستون‌هایی که در دیتابیس NOT NULL (یا دارای پیش‌فرض) هستند. */
    private const NOT_NULL_COLUMNS = [
        'name', 'category_id', 'unit_id', 'status', 'out_of_stock_behavior',
        'is_tax_exempt', 'base_price_rial', 'allocation_strategy',
        'reserved_for_packages', 'low_stock_threshold',
    ];

    /**
     * مقدارهای عددی ممکن است با ارقام فارسی و جداکننده هزارگان بیایند.
     */
    protected function prepareForValidation(): void
    {
        $money = ['base_price_rial', 'base_cheque_price_rial', 'credit_cap_per_unit_rial'];
        $counts = ['reserved_for_packages', 'low_stock_threshold', 'base_cheque_max_days'];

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

            $clean[$field] = self::normaliseInteger($value);
        }

        // نامک پیش از بررسی یکتایی یکسان می‌شود، وگرنه «A b» و «a-b» دو
        // نامک متفاوت به نظر می‌آمدند ولی یکی ذخیره می‌شدند.
        $slug = $this->input('slug');

        if (is_string($slug) && trim($slug) !== '') {
            $clean['slug'] = Slug::make($slug);
            $this->slugRejected = $clean['slug'] === '';
        }

        if ($clean !== []) {
            $this->merge($clean);
        }
    }

    private bool $slugRejected = false;

    /**
     * «۱٬۲۵۰٬۰۰۰»، «1,250,000» و «1500000.00» همه باید عدد صحیح درست شوند.
     *
     * ارقام فارسی به لاتین می‌روند و جداکننده هزارگان حذف می‌شود، ولی
     * «.» **حذف نمی‌شود** (حذفش «1500000.00» را صد برابر می‌کرد). اعشارِ
     * صفر («.00») بریده می‌شود؛ اعشار واقعی یا هر نوشته غیرعددی همان‌طور
     * می‌ماند تا قاعده `integer` ردش کند، نه این‌که بی‌صدا عدد دیگری شود.
     */
    public static function normaliseInteger(mixed $value): string
    {
        $text = Digits::toLatin(trim((string) $value));
        $text = str_replace('٫', '.', $text);
        $text = str_replace(['،', '٬', ',', ' ', "\u{00A0}", "\u{200C}"], '', $text);

        if (preg_match('/^([+-]?\d+)\.0+$/', $text, $m) === 1) {
            $text = $m[1];
        }

        return $text;
    }

    /**
     * تغییر قیمت پایه یک محصول **موجود** نیاز به `prices.edit` دارد؛ قیمت
     * جای خودش را دارد (صفحه «قیمت‌ها») چون تاریخچه به آن وصل است. ساخت
     * محصول تازه با قیمت اولیه آزاد است (فقط `catalog.edit`).
     */
    public function authorize(): bool
    {
        $product = $this->route('product');
        $canEditPrices = $this->user()?->can('prices.edit') === true;

        if ($canEditPrices) {
            return true;
        }

        // سقف اعتبار و معافیت مالیاتی هم قیمتی‌اند و prices.edit می‌خواهند.
        $creditCap = $this->input('credit_cap_per_unit_rial');
        $taxExempt = $this->input('is_tax_exempt');

        if (! $product instanceof Product) {
            // ساخت محصول تازه: قیمت اولیه (نقدی و چکی) آزاد است، ولی سقف
            // اعتبار و معافیت مالیاتی نه.
            return ($creditCap === null || $creditCap === '')
                && ($taxExempt === null || $taxExempt === ''
                    || filter_var($taxExempt, FILTER_VALIDATE_BOOLEAN) === false);
        }

        if ($this->has('credit_cap_per_unit_rial')) {
            $same = ($creditCap === null || $creditCap === '')
                ? $product->credit_cap_per_unit_rial === null
                : (is_numeric($creditCap) && $product->credit_cap_per_unit_rial !== null
                    && (int) $creditCap === (int) $product->credit_cap_per_unit_rial);

            if (! $same) {
                return false;
            }
        }

        if ($taxExempt !== null && $taxExempt !== ''
            && filter_var($taxExempt, FILTER_VALIDATE_BOOLEAN) !== (bool) $product->is_tax_exempt) {
            return false;
        }

        if (ChequePlanRules::changes($this, $product)) {
            return false;
        }

        // قیمت پایه چکی هم قیمت است: تغییرش prices.edit می‌خواهد.
        foreach (['base_cheque_price_rial', 'base_cheque_max_days'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);
            $current = $product->getAttribute($field);

            if ($value === null || $value === '') {
                if ($current !== null) {
                    return false;
                }
            } elseif (! is_numeric($value) || $current === null || (int) $value !== (int) $current) {
                return false;
            }
        }

        if (! $this->has('base_price_rial')) {
            return true;
        }

        $submitted = $this->input('base_price_rial');

        // نفرستادن یا خالی‌فرستادن، قیمت را تغییر نمی‌دهد.
        if ($submitted === null || $submitted === '') {
            return true;
        }

        return is_numeric($submitted) && (int) $submitted === (int) $product->base_price_rial;
    }

    protected function failedAuthorization(): never
    {
        throw ApiException::forbidden('برای تغییر قیمت، سقف اعتبار یا معافیت مالیاتی دسترسی «ویرایش قیمت» لازم است.');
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
                UniqueCi::rule('products', 'sku', $id, 'این کد کالا قبلاً استفاده شده است.'),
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

            // قیمت پایه چکی و مدتش با هم می‌آیند یا هر دو خالی‌اند (در `after`).
            'base_cheque_price_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'base_cheque_max_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            ...ChequePlanRules::rules(),

            'allocation_strategy' => ['nullable', Rule::enum(AllocationStrategyType::class)],
            'reserved_for_packages' => ['nullable', 'integer', 'min:0', 'max:999999'],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:999999'],

            'irc_code' => ['nullable', 'string', 'max:32'],
            // یک خط زیر نام کالا در «لیست کالا».
            'price_list_note' => ['nullable', 'string', 'max:300'],
            'brand_id' => ['nullable', 'integer', 'exists:brands,id'],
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
                if ($this->slugRejected) {
                    $validator->errors()->add('slug', 'نامک معتبر نیست؛ حداقل یک حرف یا رقم لازم است.');
                }

                $this->checkChequeBasePair($validator);
                $current = $this->route('product');
                ChequePlanRules::after($this, $validator, $current instanceof Product ? $current : null);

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
     * قیمت پایه چکی و مدتش: یا هر دو، یا هیچ‌کدام.
     *
     * اگر فقط یکی فرستاده شود، دیگری از مقدار ذخیره‌شده می‌آید؛ پس
     * «فقط مدت را عوض کن» روی کالایی که قیمت چکی دارد مجاز است.
     */
    private function checkChequeBasePair(Validator $validator): void
    {
        if (! $this->has('base_cheque_price_rial') && ! $this->has('base_cheque_max_days')) {
            return;
        }

        $product = $this->route('product');

        $value = fn (string $field): mixed => $this->has($field)
            ? $this->input($field)
            : ($product instanceof Product ? $product->getAttribute($field) : null);

        $price = $value('base_cheque_price_rial');
        $days = $value('base_cheque_max_days');

        if ((($price === null || $price === '') !== ($days === null || $days === ''))) {
            $validator->errors()->add('base_cheque_price_rial', 'قیمت پایه چکی و حداکثر مدت چک باید با هم وارد شوند یا هر دو خالی بمانند.');
        }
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
        } else {
            $data['sku'] = trim((string) $data['sku']);
        }

        if (($data['slug'] ?? null) === null || $data['slug'] === '') {
            unset($data['slug']);
        } else {
            $data['slug'] = Slug::make($data['slug']);
        }

        // ستون‌های NOT NULL: null یا رشته خالی یعنی «دست نزن»، نه «خالی کن».
        // وگرنه UPDATE با NULL خطای ۵۰۰ دیتابیس می‌داد.
        foreach (self::NOT_NULL_COLUMNS as $column) {
            if (array_key_exists($column, $data) && ($data[$column] === null || $data[$column] === '')) {
                unset($data[$column]);
            }
        }

        // فیلد نافرستاده نباید مقدار قبلی را پاک کند: فرم فقط بخشی از
        // ستون‌ها را می‌فرستد و بقیه دست‌نخورده می‌مانند.
        $data = ChequePlanRules::normalize($data);

        return array_filter(
            $data,
            fn (string $key): bool => $this->has($key) || in_array($key, ['slug'], true),
            ARRAY_FILTER_USE_KEY,
        );
    }
}

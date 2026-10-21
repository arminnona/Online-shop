<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Catalog\OutOfStockBehavior;
use App\Domain\Catalog\PackageShareMode;
use App\Domain\Catalog\ProductStatus;
use App\Exceptions\ApiException;
use App\Models\Package;
use App\Support\Digits;
use App\Support\Slug;
use App\Support\UniqueCi;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * اعتبارسنجی فرم پکیج.
 *
 * @see docs/SPEC.md بخش ۵ — docs/ACCOUNTING.md بخش ۳
 */
class PackageRequest extends FormRequest
{
    /** جمع سهم‌های دستی باید دقیقاً ۱۰۰٪ باشد. */
    private const FULL_SHARE_BP = 10_000;

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (['base_price_rial', 'base_cheque_price_rial', 'base_cheque_max_days', 'credit_cap_per_unit_rial'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);

            $clean[$field] = ($value === null || $value === '')
                ? null
                : preg_replace('/[^0-9-]/', '', Digits::toLatin((string) $value));
        }

        // نامک پیش از بررسی یکتایی یکسان می‌شود.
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
     * تغییر قیمت پایه یا سقف اعتبار پکیج `prices.edit` می‌خواهد؛ ساخت
     * پکیج تازه با قیمت اولیه آزاد است (فقط سقف اعتبار نه).
     */
    public function authorize(): bool
    {
        if ($this->user()?->can('prices.edit') === true) {
            return true;
        }

        $package = $this->route('package');
        $cap = $this->input('credit_cap_per_unit_rial');
        $capGiven = $cap !== null && $cap !== '';

        if (! $package instanceof Package) {
            return ! $capGiven;
        }

        if ($this->has('credit_cap_per_unit_rial')) {
            $same = $capGiven
                ? $package->credit_cap_per_unit_rial !== null && (int) $cap === (int) $package->credit_cap_per_unit_rial
                : $package->credit_cap_per_unit_rial === null;

            if (! $same) {
                return false;
            }
        }

        if (ChequePlanRules::changes($this, $package)) {
            return false;
        }

        // قیمت پایه چکی هم قیمت است: تغییرش prices.edit می‌خواهد.
        foreach (['base_cheque_price_rial', 'base_cheque_max_days'] as $field) {
            if (! $this->has($field)) {
                continue;
            }

            $value = $this->input($field);
            $current = $package->getAttribute($field);

            if ($value === null || $value === '') {
                if ($current !== null) {
                    return false;
                }
            } elseif (! is_numeric($value) || $current === null || (int) $value !== (int) $current) {
                return false;
            }
        }

        $price = $this->input('base_price_rial');

        if ($this->has('base_price_rial') && $price !== null && $price !== '') {
            return is_numeric($price) && (int) $price === (int) $package->base_price_rial;
        }

        return true;
    }

    protected function failedAuthorization(): never
    {
        throw ApiException::forbidden('برای تغییر قیمت یا سقف اعتبار دسترسی «ویرایش قیمت» لازم است.');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $package = $this->route('package');
        $id = $package instanceof Package ? $package->id : null;

        $required = $this->isDraft() ? 'nullable' : 'required';

        return [
            'name' => ['required', 'string', 'max:200'],
            'sku' => ['nullable', 'string', 'max:64', UniqueCi::rule('packages', 'sku', $id, 'این کد پکیج قبلاً استفاده شده است.')],
            'slug' => ['nullable', 'string', 'max:220', Rule::unique('packages', 'slug')->ignore($id)],
            'description' => ['nullable', 'string', 'max:20000'],

            // یادداشت‌های آزاد، مثل محصول: جای ستون‌هایی که برای بیشتر
            // پکیج‌ها خالی می‌ماندند.
            'notes' => ['nullable', 'array', 'max:20'],
            'notes.*.title' => ['required', 'string', 'max:120'],
            'notes.*.body' => ['nullable', 'string', 'max:2000'],

            'status' => ['required', Rule::enum(ProductStatus::class)],
            'out_of_stock_behavior' => ['nullable', Rule::enum(OutOfStockBehavior::class)],

            'base_price_rial' => [$required, 'integer', 'min:0', 'max:999999999999'],
            'credit_cap_per_unit_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],

            // قیمت پایه چکی و مدتش با هم می‌آیند یا هر دو خالی‌اند (در `after`).
            'base_cheque_price_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'base_cheque_max_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            ...ChequePlanRules::rules(),

            'share_mode' => ['nullable', Rule::enum(PackageShareMode::class)],

            // پکیج بدون جزء قابل فروش نیست، ولی پیش‌نویس می‌تواند خالی
            // بماند تا فرم نیمه‌تمام ذخیره شود.
            'items' => [$this->isDraft() ? 'nullable' : 'required', 'array', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:999999'],
            'items.*.manual_share_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],

            'visible_group_ids' => ['nullable', 'array'],
            'visible_group_ids.*' => ['integer', 'exists:customer_groups,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'نام پکیج را وارد کنید.',
            'notes.*.title.required' => 'عنوان یادداشت را وارد کنید.',
            'sku.unique' => 'این کد پکیج قبلاً استفاده شده است.',
            'base_price_rial.required' => 'قیمت پکیج را وارد کنید.',
            'items.required' => 'پکیج باید حداقل یک جزء داشته باشد.',
            'items.*.product_id.exists' => 'یکی از محصول‌های انتخاب‌شده پیدا نشد.',
            'items.*.qty.min' => 'تعداد هر جزء باید حداقل ۱ باشد.',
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
                $current = $this->route('package');
                ChequePlanRules::after($this, $validator, $current instanceof Package ? $current : null);

                $items = $this->input('items');

                if (! is_array($items) || $items === []) {
                    return;
                }

                $this->checkDuplicateProducts($validator, $items);
                $this->checkManualShares($validator, $items);
            },
        ];
    }

    /**
     * قیمت پایه چکی و مدتش: یا هر دو، یا هیچ‌کدام (مقدار نفرستاده از ذخیره‌شده می‌آید).
     */
    private function checkChequeBasePair(Validator $validator): void
    {
        if (! $this->has('base_cheque_price_rial') && ! $this->has('base_cheque_max_days')) {
            return;
        }

        $package = $this->route('package');

        $value = fn (string $field): mixed => $this->has($field)
            ? $this->input($field)
            : ($package instanceof Package ? $package->getAttribute($field) : null);

        $price = $value('base_cheque_price_rial');
        $days = $value('base_cheque_max_days');

        if ((($price === null || $price === '') !== ($days === null || $days === ''))) {
            $validator->errors()->add('base_cheque_price_rial', 'قیمت پایه چکی و حداکثر مدت چک باید با هم وارد شوند یا هر دو خالی بمانند.');
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function checkDuplicateProducts(Validator $validator, array $items): void
    {
        $productIds = array_column($items, 'product_id');

        // یک محصول دو بار در یک پکیج نمی‌آید؛ تعدادش زیاد می‌شود.
        if (count($productIds) !== count(array_unique($productIds))) {
            $validator->errors()->add(
                'items',
                'هر محصول فقط یک بار می‌تواند در پکیج بیاید. برای تعداد بیشتر، عدد تعداد را زیاد کنید.'
            );
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function checkManualShares(Validator $validator, array $items): void
    {
        if ($this->input('share_mode') !== PackageShareMode::Manual->value) {
            return;
        }

        // پیش‌نویس می‌تواند سهم‌های نیمه‌تمام داشته باشد.
        if ($this->isDraft()) {
            return;
        }

        $sum = 0;

        foreach ($items as $index => $item) {
            $share = $item['manual_share_bp'] ?? null;

            if ($share === null) {
                $validator->errors()->add(
                    "items.{$index}.manual_share_bp",
                    'در روش دستی، سهم همه اجزا باید تعیین شود.'
                );

                continue;
            }

            $sum += (int) $share;
        }

        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        /*
         | جمع سهم‌ها باید دقیقاً ۱۰۰٪ باشد. اگر کمتر یا بیشتر باشد،
         | تقسیم مبلغ ردیف بین اجزا با کل ردیف نمی‌خواند و سود شرکا
         | اشتباه حساب می‌شود.
         */
        if ($sum !== self::FULL_SHARE_BP) {
            $validator->errors()->add(
                'items',
                sprintf(
                    'جمع سهم اجزا باید ۱۰۰ درصد باشد؛ الان %s درصد است.',
                    rtrim(rtrim(number_format($sum / 100, 2), '0'), '.'),
                ),
            );
        }
    }

    public function isDraft(): bool
    {
        return $this->input('status') === ProductStatus::Draft->value;
    }

    /**
     * @return array<string, mixed>
     */
    public function packageAttributes(): array
    {
        $data = $this->safe()->except(['items', 'visible_group_ids']);

        if (($data['sku'] ?? null) === null || $data['sku'] === '') {
            unset($data['sku']);
        }

        if (($data['slug'] ?? null) === null || $data['slug'] === '') {
            unset($data['slug']);
        } else {
            $data['slug'] = Slug::make($data['slug']);
        }

        // ستون‌های NOT NULL: null یا رشته خالی یعنی «دست نزن».
        foreach (['name', 'status', 'out_of_stock_behavior', 'base_price_rial', 'share_mode'] as $column) {
            if (array_key_exists($column, $data) && ($data[$column] === null || $data[$column] === '')) {
                unset($data[$column]);
            }
        }

        $data = ChequePlanRules::normalize($data);

        return array_filter(
            $data,
            fn (string $key): bool => $this->has($key) || $key === 'slug',
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * @return list<array{product_id: int, qty: int, manual_share_bp: int|null}>|null
     */
    public function packageItems(): ?array
    {
        if (! $this->has('items')) {
            return null;
        }

        $items = $this->input('items') ?? [];

        return array_values(array_map(
            static fn (array $item): array => [
                'product_id' => (int) $item['product_id'],
                'qty' => (int) $item['qty'],
                'manual_share_bp' => isset($item['manual_share_bp'])
                    ? (int) $item['manual_share_bp']
                    : null,
            ],
            $items,
        ));
    }
}

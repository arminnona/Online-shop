<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Domain\Pricing\DiscountType;
use App\Support\Digits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ذخیره قیمت، جشنواره و سقف یک کالا — همه با هم.
 *
 * یک درخواست و نه سه تا: فرم یک صفحه است و ادمین نباید سه بار ذخیره
 * کند. اگر یکی از سه بخش رد شود، هیچ‌کدام ثبت نمی‌شوند.
 *
 * @see docs/SPEC.md بخش ۶ و ۷ و ۸
 */
class PricingRequest extends FormRequest
{
    /**
     * مسیر فقط «یکی از سه دسترسی» را می‌خواهد؛ دسترسی هر بخش
     * (قیمت، جشنواره، سقف) در `PricingController::update` جدا بررسی
     * می‌شود.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * ارقام فارسی و جداکننده هزارگان را از مبالغ پاک می‌کند.
     *
     * فرم ممکن است «۲٬۵۰۰٬۰۰۰» بفرستد. بدون این، اعتبارسنجی عدد صحیح
     * ردش می‌کرد و پیام خطا به ادمین نمی‌گفت مشکل از قالب عدد است.
     */
    protected function prepareForValidation(): void
    {
        /*
         | ورودی می‌تواند هم رشته باشد («۲٬۵۰۰٬۰۰۰») و هم عدد (2500000)؛
         | JSON هر دو را می‌فرستد. امضای `?string` با عدد خطای TypeError
         | می‌داد و پاسخ ۵۰۰ می‌شد.
         */
        $replace = static fn (mixed $value): ?string => $value === null
            ? null
            : str_replace([',', '٬', ' ', '_'], '', Digits::toLatin((string) $value));

        $data = [];

        if ($this->has('base_price_rial')) {
            $data['base_price_rial'] = $replace($this->input('base_price_rial'));
        }

        if ($this->has('credit_cap_per_unit_rial')) {
            $data['credit_cap_per_unit_rial'] = $replace($this->input('credit_cap_per_unit_rial'));
        }

        // قیمت پایه چکی و مدتش؛ خالی‌فرستادن یعنی «قیمت چکی ندارد».
        foreach (['base_cheque_price_rial', 'base_cheque_max_days'] as $field) {
            if ($this->has($field)) {
                $value = $replace($this->input($field));
                $data[$field] = $value === '' ? null : $value;
            }
        }

        /** @var array<int, array<string, mixed>> $groups */
        $groups = $this->input('groups', []);

        /*
         | کل ساختار گروه بازنویسی می‌شود، نه فقط ردیف‌های پولی.
         |
         | `merge` زیردرخت را **جایگزین** می‌کند، نه ترکیب. نسخه اول فقط
         | `groups[i]['rows']` را می‌ساخت و `group_id` را از دست می‌داد؛
         | نتیجه، خطای «group_id لازم است» روی درخواستی که آن را فرستاده
         | بود.
         */
        foreach ($groups as $groupIndex => $group) {
            /** @var array<int, array<string, mixed>> $rows */
            $rows = $group['rows'] ?? [];

            $data['groups'][$groupIndex] = [
                ...$group,
                'rows' => array_map(
                    static fn (array $row): array => [
                        ...$row,
                        'min_qty' => $replace($row['min_qty'] ?? null),
                        'price_rial' => $replace($row['price_rial'] ?? null),
                    ],
                    $rows,
                ),
            ];

            /*
             | `cheque_rows` جدا از `rows` است: کلاینت فقط‌نقدی آن را
             | نمی‌فرستد و ردیف چکی‌اش دست نمی‌خورد. کلید فقط وقتی بازنویسی
             | می‌شود که فرستاده شده باشد، وگرنه «نفرستاده» با «خالی» یکی
             | می‌شد و ردیف‌های چکی پاک می‌شدند.
             */
            if (array_key_exists('cheque_rows', $group) && is_array($group['cheque_rows'])) {
                $data['groups'][$groupIndex]['cheque_rows'] = array_map(
                    static fn (array $row): array => [
                        ...$row,
                        'min_qty' => $replace($row['min_qty'] ?? null),
                        'price_rial' => $replace($row['price_rial'] ?? null),
                        'max_cheque_days' => $replace($row['max_cheque_days'] ?? null),
                    ],
                    $group['cheque_rows'],
                );
            }
        }

        /** @var array<string, mixed>|null $festival */
        $festival = $this->input('festival');

        // همان نکته بالا: کل آرایه جشنواره بازنویسی می‌شود، وگرنه
        // `discount_type` با جایگزینی زیردرخت گم می‌شد.
        if (is_array($festival) && array_key_exists('amount_rial', $festival)) {
            $data['festival'] = [
                ...$festival,
                'amount_rial' => $replace($festival['amount_rial']),
            ];
        }

        if ($data !== []) {
            $this->merge($data);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // کاربری که فقط جشنواره یا سقف را ویرایش می‌کند، قیمت را نمی‌فرستد.
        $canPrices = $this->user()?->can('prices.edit') ?? false;

        return [
            'base_price_rial' => [$canPrices ? 'required' : 'sometimes', 'integer', 'min:0', 'max:999999999999'],

            /*
             | خالی یعنی این کالا اعتبار نمی‌دهد (`LineAccounting::earnedCredit`).
             | یک عدد مشترک برای همه گروه‌هاست، نه پله‌ای: فرمول اعتبار
             | خودش با `net_rial` هر گروه کم‌وزیاد می‌شود، پس سقف جدا به
             | ازای هر گروه لازم نیست.
             */
            'credit_cap_per_unit_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],

            // پله‌های هر گروه. گروهی که نیامده، پله‌هایش دست نمی‌خورد.
            'groups' => ['nullable', 'array', 'max:50'],
            'groups.*.group_id' => ['required', 'integer', 'exists:customer_groups,id'],
            'groups.*.rows' => ['nullable', 'array', 'max:20'],
            'groups.*.rows.*.min_qty' => ['required', 'integer', 'min:1', 'max:999999'],
            'groups.*.rows.*.price_rial' => ['required', 'integer', 'min:0', 'max:999999999999'],

            /*
             | قیمت چکی: پایه (روی خود کالا) و پله‌های هر گروه. پایه و مدتش
             | با هم می‌آیند یا با هم خالی‌اند (در `withValidator`).
             */
            'base_cheque_price_rial' => ['nullable', 'integer', 'min:0', 'max:999999999999'],
            'base_cheque_max_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'groups.*.cheque_rows' => ['nullable', 'array', 'max:20'],
            'groups.*.cheque_rows.*.min_qty' => ['required', 'integer', 'min:1', 'max:999999'],
            'groups.*.cheque_rows.*.price_rial' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'groups.*.cheque_rows.*.max_cheque_days' => ['required', 'integer', 'min:1', 'max:3650'],

            // جشنواره: null یعنی جشنواره‌ای نیست (یا حذف شود).
            'festival' => ['nullable', 'array'],
            'festival.discount_type' => ['required_with:festival', Rule::enum(DiscountType::class)],
            'festival.percent_bp' => [
                'nullable',
                'required_if:festival.discount_type,percent',
                'integer', 'min:0', 'max:10000',
            ],
            'festival.amount_rial' => [
                'nullable',
                'required_if:festival.discount_type,fixed',
                'integer', 'min:0', 'max:999999999999',
            ],
            'festival.starts_at' => ['nullable', 'date'],
            'festival.ends_at' => ['nullable', 'date', 'after:festival.starts_at'],
            'festival.is_active' => ['nullable', 'boolean'],

            // سقف‌ها، برای هر گروه یک ردیف.
            'limits' => ['nullable', 'array', 'max:50'],
            'limits.*.group_id' => ['required', 'integer', 'exists:customer_groups,id'],
            'limits.*.min_qty' => ['nullable', 'integer', 'min:1', 'max:999999'],
            /*
             | ترتیب سقف‌ها در `withValidator` بررسی می‌شود، نه با `gte`.
             | قاعده `gte` با فیلد خالی هم مقایسه می‌کند و ردیفی که
             | حداقلش پاک شده بود را بی‌دلیل رد می‌کرد.
             */
            'limits.*.max_per_order' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'limits.*.max_per_month' => ['nullable', 'integer', 'min:1', 'max:999999'],
            'limits.*.step' => ['nullable', 'integer', 'min:1', 'max:999999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'base_price_rial.required' => 'قیمت پایه را وارد کنید.',
            'base_price_rial.integer' => 'قیمت باید عدد باشد.',
            'groups.*.rows.*.min_qty.required' => 'حداقل تعداد پله را وارد کنید.',
            'groups.*.rows.*.min_qty.min' => 'حداقل تعداد پله باید دست‌کم ۱ باشد.',
            'groups.*.rows.*.price_rial.required' => 'قیمت پله را وارد کنید.',
            'groups.*.cheque_rows.*.min_qty.required' => 'حداقل تعداد پله چکی را وارد کنید.',
            'groups.*.cheque_rows.*.price_rial.required' => 'قیمت پله چکی را وارد کنید.',
            'groups.*.cheque_rows.*.max_cheque_days.required' => 'حداکثر مدت چک پله چکی را وارد کنید.',
            'groups.*.cheque_rows.*.max_cheque_days.min' => 'حداکثر مدت چک باید دست‌کم ۱ روز باشد.',
            'base_cheque_max_days.min' => 'حداکثر مدت چک باید دست‌کم ۱ روز باشد.',
            'festival.percent_bp.required_if' => 'درصد تخفیف را وارد کنید.',
            'festival.percent_bp.max' => 'تخفیف بیشتر از ۱۰۰٪ ممکن نیست.',
            'festival.amount_rial.required_if' => 'مبلغ تخفیف را وارد کنید.',
            'festival.ends_at.after' => 'تاریخ پایان جشنواره باید بعد از تاریخ شروع باشد.',
        ];
    }

    /**
     * دو پله با یک «حداقل تعداد» در یک گروه، قاعده یکتای دیتابیس را
     * می‌شکند. خطای کلید تکراری به ادمین نمی‌گوید کدام ردیف را درست
     * کند، پس خودمان بررسی می‌کنیم.
     *
     * همین‌طور سقف ماهانه کمتر از سقف یک سفارش: قاعده CHECK دیتابیس
     * هست، ولی پیامش قابل خواندن نیست.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            /** @var array<int, array<string, mixed>> $groups */
            $groups = $this->input('groups', []);

            foreach ($groups as $index => $group) {
                /** @var array<int, array<string, mixed>> $rows */
                $rows = $group['rows'] ?? [];

                $quantities = array_map(
                    static fn (array $row): int => (int) ($row['min_qty'] ?? 0),
                    $rows,
                );

                if (count($quantities) !== count(array_unique($quantities))) {
                    $validator->errors()->add(
                        "groups.{$index}.rows",
                        'دو پله با یک «حداقل تعداد» در یک گروه ممکن نیست.',
                    );
                }

                // پله نقدی و چکی با یک حداقل تعداد مجازند؛ تکرار فقط درون یک نوع خطاست.
                /** @var array<int, array<string, mixed>> $chequeRows */
                $chequeRows = $group['cheque_rows'] ?? [];

                $chequeQuantities = array_map(
                    static fn (array $row): int => (int) ($row['min_qty'] ?? 0),
                    $chequeRows,
                );

                if (count($chequeQuantities) !== count(array_unique($chequeQuantities))) {
                    $validator->errors()->add(
                        "groups.{$index}.cheque_rows",
                        'دو پله چکی با یک «حداقل تعداد» در یک گروه ممکن نیست.',
                    );
                }
            }

            // قیمت پایه چکی و مدتش: یا هر دو، یا هیچ‌کدام.
            if ($this->has('base_cheque_price_rial') || $this->has('base_cheque_max_days')) {
                $price = $this->input('base_cheque_price_rial');
                $days = $this->input('base_cheque_max_days');

                if (($price === null) !== ($days === null)) {
                    $validator->errors()->add(
                        'base_cheque_price_rial',
                        'قیمت پایه چکی و حداکثر مدت چک باید با هم وارد شوند یا هر دو خالی بمانند.',
                    );
                }
            }

            /** @var array<int, array<string, mixed>> $limits */
            $limits = $this->input('limits', []);

            foreach ($limits as $index => $limit) {
                $minQty = $limit['min_qty'] ?? null;
                $perOrder = $limit['max_per_order'] ?? null;
                $perMonth = $limit['max_per_month'] ?? null;

                if ($minQty !== null && $perOrder !== null && (int) $perOrder < (int) $minQty) {
                    $validator->errors()->add(
                        "limits.{$index}.max_per_order",
                        'حداکثر هر سفارش نمی‌تواند کمتر از حداقل تعداد باشد.',
                    );
                }

                if ($perOrder !== null && $perMonth !== null && (int) $perMonth < (int) $perOrder) {
                    $validator->errors()->add(
                        "limits.{$index}.max_per_month",
                        'سقف ماهانه نمی‌تواند کمتر از سقف هر سفارش باشد.',
                    );
                }
            }
        });
    }
}

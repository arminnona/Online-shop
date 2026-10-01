<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Support\Digits;
use Illuminate\Foundation\Http\FormRequest;

/**
 * اعتبارسنجی رسید ورود.
 *
 * فرم یک صفحه است و خود رسید **هیچ فیلد اجباری ندارد**: تاریخ پیش‌فرض
 * «همین حالا» است و یادداشت اختیاری. هر چه اجباری است در ردیف‌هاست و
 * چهار چیز بیشتر نیست — کالا، تعداد، مالک، قیمت خرید. سری ساخت و
 * تاریخ انقضا اختیاری‌اند و در بخش «بیشتر» هر ردیف.
 *
 * @see docs/SPEC.md بخش ۹ — docs/DECISIONS.md تصمیم ۶۲
 */
class GoodsReceiptRequest extends FormRequest
{
    /**
     * تعداد و مبلغ ممکن است با ارقام فارسی و جداکننده هزارگان بیایند.
     */
    protected function prepareForValidation(): void
    {
        $lines = $this->input('lines');

        if (! is_array($lines)) {
            return;
        }

        foreach ($lines as $index => $line) {
            if (! is_array($line)) {
                continue;
            }

            foreach (['qty', 'unit_cost_rial'] as $field) {
                if (! array_key_exists($field, $line)) {
                    continue;
                }

                $value = $line[$field];

                $lines[$index][$field] = ($value === null || $value === '')
                    ? null
                    : preg_replace('/[^0-9-]/', '', Digits::toLatin((string) $value));
            }
        }

        // کلید `lines` یکجا جایگزین می‌شود: `merge` زیردرخت را ترکیب
        // نمی‌کند و ردیف‌های دست‌نخورده را می‌انداخت.
        $this->merge(['lines' => $lines]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'received_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],

            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'lines.*.owner_id' => ['required', 'integer', 'exists:owners,id'],
            'lines.*.qty' => ['required', 'integer', 'min:1', 'max:9999999'],
            'lines.*.unit_cost_rial' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:64'],
            'lines.*.expires_at' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'lines.required' => 'حداقل یک ردیف کالا به رسید اضافه کنید.',
            'lines.min' => 'حداقل یک ردیف کالا به رسید اضافه کنید.',
            'lines.*.product_id.required' => 'کالای این ردیف را انتخاب کنید.',
            'lines.*.owner_id.required' => 'مالک این ردیف را انتخاب کنید.',
            'lines.*.qty.required' => 'تعداد این ردیف را وارد کنید.',
            'lines.*.qty.min' => 'تعداد باید حداقل ۱ باشد.',
            'lines.*.unit_cost_rial.required' => 'قیمت خرید هر واحد را وارد کنید.',
        ];
    }

    /**
     * ردیف‌ها، آماده برای `ReceiveGoods`.
     *
     * @return list<array{product_id: int, owner_id: int, qty: int, unit_cost_rial: int, batch_no: string|null, expires_at: string|null}>
     */
    public function lines(): array
    {
        /** @var list<array<string, mixed>> $lines */
        $lines = $this->validated('lines');

        return array_map(fn (array $line): array => [
            'product_id' => (int) $line['product_id'],
            'owner_id' => (int) $line['owner_id'],
            'qty' => (int) $line['qty'],
            'unit_cost_rial' => (int) $line['unit_cost_rial'],
            'batch_no' => isset($line['batch_no']) && $line['batch_no'] !== ''
                ? (string) $line['batch_no']
                : null,
            'expires_at' => isset($line['expires_at']) && $line['expires_at'] !== ''
                ? (string) $line['expires_at']
                : null,
        ], $lines);
    }
}

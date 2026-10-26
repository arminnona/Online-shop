<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Payments\PayBatch;
use App\Domain\Payments\PaymentMethod;
use App\Http\Controllers\Api\V1\Concerns\ReadsChequeInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ثبت هم‌زمان چک و پرداخت نقدی یک سفارش از پنل مشتری (یک کلیک، اتمیک).
 *
 * `cheque` و `cash` هرکدام شیء جدا با فیلدهای همان `AccountPaymentRequest`اند؛
 * عکس‌ها به‌صورت فایل چندبخشی (`cheque[document]`، `cash[document]`) می‌آیند.
 * اینکه کدام طرف‌ها الزامی‌اند به بدهی واقعی سفارش بستگی دارد و در
 * `PayBatch` زیر قفل سنجیده می‌شود، نه اینجا.
 *
 * `cheques` (فهرست، همان شکل صفحهٔ پرداخت) به‌جای `cheque`: چند چک یک‌جا در
 * مرحلهٔ «چک و تسویه» پس از رزرو.
 *
 * @see PayBatch
 */
class AccountBatchPaymentRequest extends FormRequest
{
    use ReadsChequeInput;

    protected function prepareForValidation(): void
    {
        $this->normalizeCheques($this);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cheque' => ['nullable', 'array'],
            'cheque.cheque_number' => ['nullable', 'string', 'max:32'],
            'cheque.cheque_sayad_id' => ['nullable', 'string', 'size:16'],
            'cheque.cheque_bank' => ['nullable', 'string', 'max:64'],
            'cheque.cheque_due_date' => ['nullable', 'date'],
            'cheque.note' => ['nullable', 'string', 'max:500'],
            'cheque.document' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],

            'cheques' => ['nullable', 'array', 'max:100', 'prohibits:cheque'],
            'cheques.*.amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'cheques.*.due_date' => ['required', 'date_format:Y-m-d'],
            'cheques.*.sayad_id' => ['required', 'string', 'size:16'],
            'cheques.*.bank' => ['required', 'string', 'max:64'],
            'cheques.*.number' => ['nullable', 'string', 'max:32'],
            'cheques.*.image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],

            'cash' => ['nullable', 'array'],
            'cash.use_credit' => ['nullable', 'boolean'],
            'cash.method' => ['nullable', Rule::in([PaymentMethod::Receipt->value, PaymentMethod::CardTransfer->value])],
            'cash.reference' => ['nullable', 'string', 'max:64'],
            'cash.card_last4' => ['nullable', 'string', 'size:4'],
            'cash.note' => ['nullable', 'string', 'max:500'],
            'cash.document' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cheque.cheque_sayad_id.size' => 'شناسه صیادی ۱۶ رقم است.',
            'cash.card_last4.size' => 'چهار رقم آخر کارت را وارد کنید.',
            'cash.method.in' => 'روش پرداخت نقدی را فیش یا کارت‌به‌کارت انتخاب کنید.',
            'cheque.document.image' => 'فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.',
            'cash.document.image' => 'فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.',
            'cheque.document.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
            'cash.document.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
            'cheques.*.amount_rial.required' => 'مبلغ چک را وارد کنید.',
            'cheques.*.due_date.required' => 'تاریخ چک را وارد کنید.',
            'cheques.*.sayad_id.required' => 'شناسهٔ صیادی را وارد کنید.',
            'cheques.*.sayad_id.size' => 'شناسهٔ صیادی ۱۶ رقم است.',
            'cheques.*.bank.required' => 'بانک را انتخاب کنید.',
            'cheques.*.image.required' => 'عکس چک را بارگذاری کنید.',
            'cheques.*.image.image' => 'فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.',
            'cheques.*.image.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! is_array($this->input('cheque')) && ! is_array($this->input('cheques')) && ! is_array($this->input('cash'))) {
                    $validator->errors()->add('cheque', 'اطلاعات پرداخت را وارد کنید.');

                    return;
                }

                if (is_array($this->input('cheque'))) {
                    $this->requireFilled($validator, 'cheque', 'cheque_number', 'شماره چک را وارد کنید.');
                    $this->requireFilled($validator, 'cheque', 'cheque_due_date', 'تاریخ سررسید چک را وارد کنید.');

                    if ($this->hasFile('cheque.document') === false) {
                        $validator->errors()->add('cheque.document', 'عکس چک را بارگذاری کنید.');
                    }
                }

                if (is_array($this->input('cash'))) {
                    $method = $this->input('cash.method');

                    if ($method === PaymentMethod::CardTransfer->value) {
                        $this->requireFilled($validator, 'cash', 'card_last4', 'برای کارت‌به‌کارت، چهار رقم آخر کارت لازم است.');
                    }

                    if ($method === PaymentMethod::Receipt->value && $this->hasFile('cash.document') === false) {
                        $validator->errors()->add('cash.document', 'عکس فیش را بارگذاری کنید.');
                    }
                }
            },
        ];
    }

    private function requireFilled(Validator $validator, string $side, string $field, string $message): void
    {
        if ($this->filled("{$side}.{$field}") === false) {
            $validator->errors()->add("{$side}.{$field}", $message);
        }
    }

    /**
     * @return list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number: string|null, image: UploadedFile|null}>
     */
    public function chequeList(): array
    {
        $cheques = $this->validated('cheques');

        return is_array($cheques) ? $this->cheques($this, $cheques) : [];
    }

    /**
     * @return array{data: array<string, mixed>, document: ?UploadedFile}|null
     */
    public function chequeSide(): ?array
    {
        if (! is_array($this->input('cheque'))) {
            return null;
        }

        $data = $this->safe()->only([
            'cheque.cheque_number', 'cheque.cheque_sayad_id', 'cheque.cheque_bank',
            'cheque.cheque_due_date', 'cheque.note',
        ]);

        return [
            'data' => $data['cheque'] ?? [],
            'document' => $this->file('cheque.document'),
        ];
    }

    /**
     * @return array{use_credit: bool, method: ?PaymentMethod, data: array<string, mixed>, document: ?UploadedFile}|null
     */
    public function cashSide(): ?array
    {
        if (! is_array($this->input('cash'))) {
            return null;
        }

        $safe = $this->safe()->only(['cash.reference', 'cash.card_last4', 'cash.note']);
        $data = $safe['cash'] ?? [];

        $method = $this->input('cash.method');

        if ($method !== PaymentMethod::CardTransfer->value) {
            unset($data['card_last4']);
        }

        return [
            'use_credit' => $this->boolean('cash.use_credit'),
            'method' => $method === null ? null : PaymentMethod::from($method),
            'data' => $data,
            'document' => $this->file('cash.document'),
        ];
    }
}

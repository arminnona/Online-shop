<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Payments\PaymentMethod;
use App\Support\Digits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * ثبت یک پرداخت.
 *
 * **سه فیلد اجباری** و بس: روش، مبلغ، و چیزی که آن روش لازم دارد.
 * بقیه (تاریخ، شماره پیگیری، یادداشت) اختیاری‌اند، و تاریخ خالی یعنی
 * «همین حالا».
 *
 * قاعده‌های مخصوص هر روش در `withValidator` هستند و نه در `rules`،
 * چون `required_if` روی مقدار enum رشته‌ای پیام‌های گیج‌کننده می‌دهد و
 * برای چک سه فیلد را با هم لازم داریم.
 *
 * @see docs/SPEC.md بخش ۱۴ — docs/DECISIONS.md تصمیم ۶۲
 */
class PaymentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('amount_rial')) {
            $value = $this->input('amount_rial');

            $this->merge([
                'amount_rial' => $value === null || $value === ''
                    ? null
                    : preg_replace('/[^0-9]/', '', Digits::toLatin((string) $value)),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],

            'paid_at' => ['nullable', 'date'],
            'reference' => ['nullable', 'string', 'max:64'],

            // چهار رقم آخر کارت؛ بیشترش را نگه نمی‌داریم.
            'card_last4' => ['nullable', 'string', 'size:4'],

            'cheque_number' => ['nullable', 'string', 'max:32'],
            // شناسه صیادی دقیقاً ۱۶ رقم است.
            'cheque_sayad_id' => ['nullable', 'string', 'size:16'],
            'cheque_bank' => ['nullable', 'string', 'max:64'],
            'cheque_due_date' => ['nullable', 'date'],

            'media_id' => ['nullable', 'integer', 'exists:media,id'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'method.required' => 'روش پرداخت را انتخاب کنید.',
            'amount_rial.required' => 'مبلغ پرداخت را وارد کنید.',
            'amount_rial.min' => 'مبلغ پرداخت باید بیشتر از صفر باشد.',
            'card_last4.size' => 'چهار رقم آخر کارت را وارد کنید.',
            'cheque_sayad_id.size' => 'شناسه صیادی ۱۶ رقم است.',
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $method = $this->input('method');

                if ($method === PaymentMethod::CardTransfer->value) {
                    if ($this->filled('card_last4') === false) {
                        $validator->errors()->add(
                            'card_last4',
                            'برای کارت‌به‌کارت، چهار رقم آخر کارت لازم است.',
                        );
                    }
                }

                if ($method === PaymentMethod::Cheque->value) {
                    // شماره و سررسید: بدون این دو، چک در گزارش ردیفی
                    // است که هیچ‌کس نمی‌تواند پیگیری‌اش کند.
                    if ($this->filled('cheque_number') === false) {
                        $validator->errors()->add('cheque_number', 'شماره چک را وارد کنید.');
                    }

                    if ($this->filled('cheque_due_date') === false) {
                        $validator->errors()->add('cheque_due_date', 'تاریخ سررسید چک را وارد کنید.');
                    }
                }
            },
        ];
    }

    /**
     * داده پرداخت، آماده برای `RecordPayment`.
     *
     * فیلدهای مخصوص روش‌های دیگر پاک می‌شوند: دیتابیس هم CHECK می‌کند
     * که «فیشِ دارای شناسه صیادی» ثبت نشود، و این پاک‌سازی باعث می‌شود
     * پیام خطا به‌جای آن CHECK، همان‌جا که معنا دارد داده شود.
     *
     * @return array<string, mixed>
     */
    public function paymentData(): array
    {
        $data = $this->safe()->except(['method']);

        if ($this->input('method') !== PaymentMethod::Cheque->value) {
            unset(
                $data['cheque_number'],
                $data['cheque_sayad_id'],
                $data['cheque_bank'],
                $data['cheque_due_date'],
            );
        }

        if ($this->input('method') !== PaymentMethod::CardTransfer->value) {
            unset($data['card_last4']);
        }

        return $data;
    }

    /**
     * روش پرداخت این درخواست.
     *
     * نامش `paymentMethod` است و نه `method`: آن یکی روی `Request` فعل
     * HTTP را برمی‌گرداند و بازنویسی‌اش کل مسیریابی را خراب می‌کرد.
     */
    public function paymentMethod(): PaymentMethod
    {
        return PaymentMethod::from($this->string('method')->toString());
    }
}

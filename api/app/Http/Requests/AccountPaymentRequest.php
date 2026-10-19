<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Payments\PaymentMethod;
use App\Models\Order;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * پرداخت یک سفارش از پنل مشتری.
 *
 * برخلاف `PaymentRequest` (که ادمین هم با آن پرداخت دستی ثبت می‌کند)،
 * اینجا **مبلغ از مشتری گرفته نمی‌شود** — اعتبار قابل‌خرج خودکار از
 * بدهی سفارش کم می‌شود و مبلغ باقیمانده را `PayOutstanding` از روی
 * خودِ سفارش حساب می‌کند؛ مشتری فقط ممکن است لازم باشد روش پرداخت
 * باقیمانده (و مدرکش) را بدهد. `method` چون بسته به اینکه اعتبار کل
 * بدهی را پوشانده باشد یا نه ممکن است لازم نباشد، اینجا nullable است و
 * اجباری‌بودنش در `PayOutstanding` (که مبلغ باقیمانده را می‌داند) سنجیده
 * می‌شود، نه این‌جا.
 *
 * @see docs/SPEC.md بخش ۱۴ و ۱۸ — docs/ACCOUNTING.md بخش ۶
 */
class AccountPaymentRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // پیش‌فرض خاموش است: اعتبار فقط وقتی مشتری صریحاً تیک بزند
            // اعمال می‌شود (خواسته کاربر، ۱۴۰۵/۰۷/۱۳).
            'use_credit' => ['nullable', 'boolean'],

            'method' => ['nullable', Rule::enum(PaymentMethod::class)],

            'reference' => ['nullable', 'string', 'max:64'],

            // چهار رقم آخر کارت؛ بیشترش را نگه نمی‌داریم.
            'card_last4' => ['nullable', 'string', 'size:4'],

            'cheque_number' => ['nullable', 'string', 'max:32'],
            // شناسه صیادی دقیقاً ۱۶ رقم است.
            'cheque_sayad_id' => ['nullable', 'string', 'size:16'],
            'cheque_bank' => ['nullable', 'string', 'max:64'],
            'cheque_due_date' => ['nullable', 'date'],

            'note' => ['nullable', 'string', 'max:500'],

            // عکس فیش یا چک — فقط همین دو روش لازمش دارند (بعد در after).
            'document' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'card_last4.size' => 'چهار رقم آخر کارت را وارد کنید.',
            'cheque_sayad_id.size' => 'شناسه صیادی ۱۶ رقم است.',
            'document.image' => 'فقط تصویر JPG و PNG و WebP پذیرفته می‌شود.',
            'document.max' => 'حجم تصویر نباید بیشتر از ۵ مگابایت باشد.',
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

                if ($method === PaymentMethod::Credit->value) {
                    // اعتبار دیگر یک «روش» قابل‌انتخاب نیست؛ خودکار و
                    // همیشه اول اعمال می‌شود — انتخابش اینجا بی‌معناست.
                    $validator->errors()->add(
                        'method',
                        'اعتبار خودکار از بدهی کم می‌شود؛ لازم نیست جدا انتخابش کنید.',
                    );

                    return;
                }

                // چک برای گروه بی‌چک، پیش از هر خطای فیلد دیگر رد می‌شود
                // (قاعده اصلی در `RecordPayment` است؛ این فقط پیام را زودتر می‌دهد).
                $order = $this->route('order');

                if (
                    $method === PaymentMethod::Cheque->value
                    && $order instanceof Order
                    && ! $order->loadMissing('group')->group->allow_cheque
                ) {
                    $validator->errors()->add('method', 'پرداخت با چک برای گروه شما فعال نیست.');

                    return;
                }

                if ($method === PaymentMethod::CardTransfer->value && $this->filled('card_last4') === false) {
                    $validator->errors()->add(
                        'card_last4',
                        'برای کارت‌به‌کارت، چهار رقم آخر کارت لازم است.',
                    );
                }

                if ($method === PaymentMethod::Cheque->value) {
                    if ($this->filled('cheque_number') === false) {
                        $validator->errors()->add('cheque_number', 'شماره چک را وارد کنید.');
                    }

                    if ($this->filled('cheque_due_date') === false) {
                        $validator->errors()->add('cheque_due_date', 'تاریخ سررسید چک را وارد کنید.');
                    }
                }

                $needsDocument = $method === PaymentMethod::Receipt->value
                    || $method === PaymentMethod::Cheque->value;

                if ($needsDocument && $this->hasFile('document') === false) {
                    $validator->errors()->add(
                        'document',
                        'عکس فیش یا چک را بارگذاری کنید.',
                    );
                }
            },
        ];
    }

    /**
     * داده پرداخت روش باقیمانده، آماده برای `PayOutstanding`؛ فیلدهای
     * مخصوص روش‌های دیگر پاک می‌شوند — همان منطق `PaymentRequest`.
     *
     * @return array<string, mixed>
     */
    public function paymentData(): array
    {
        $data = $this->safe()->except(['method', 'document']);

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

    public function paymentMethod(): ?PaymentMethod
    {
        $value = $this->input('method');

        return $value === null ? null : PaymentMethod::from($value);
    }

    /** آیا مشتری تیک «استفاده از اعتبار» را زده. */
    public function useCredit(): bool
    {
        return $this->boolean('use_credit');
    }
}

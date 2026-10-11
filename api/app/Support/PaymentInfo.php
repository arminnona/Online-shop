<?php

declare(strict_types=1);

namespace App\Support;

use App\Domain\Payments\PaymentMethod;
use App\Models\CustomerGroup;

/**
 * اطلاعات پرداخت فروشگاه برای مشتری: شماره کارت، گیرنده چک و توضیح هر روش.
 *
 * مقدارها از تنظیم‌های `payment.*` می‌آیند. فقط روشی که چیزی برایش پر
 * شده برمی‌گردد؛ اعتبار (کیف پول) هیچ‌وقت نیست چون مقصد پرداخت ندارد.
 */
final class PaymentInfo
{
    /**
     * روش‌هایی که گروه می‌تواند با آن‌ها پرداخت کند (بدون اعتبار، که مقصد
     * پرداخت ندارد و با گزینه جدا اعمال می‌شود). چک فقط اگر گروه
     * `allow_cheque` داشته باشد. گروه خالی یعنی بدون محدودیت گروه.
     *
     * `$chequeOrder = false` (سفارش نقدی) چک را برمی‌دارد: چک فقط روی
     * سفارش چکی پذیرفته می‌شود.
     *
     * `$cashAllowed = false` (سفارش چکیِ فقط‌چک) فیش و کارت‌به‌کارت را
     * برمی‌دارد.
     *
     * @return list<string>
     */
    public static function allowedMethods(?CustomerGroup $group = null, bool $chequeOrder = true, bool $cashAllowed = true): array
    {
        $allowed = [];

        foreach (PaymentMethod::cases() as $method) {
            if ($method === PaymentMethod::Credit) {
                continue;
            }
            if ($method === PaymentMethod::Cheque && ! $chequeOrder) {
                continue;
            }
            if ($method !== PaymentMethod::Cheque && ! $cashAllowed) {
                continue;
            }
            if ($method === PaymentMethod::Cheque && $group !== null && ! $group->allow_cheque) {
                continue;
            }
            $allowed[] = $method->value;
        }

        return $allowed;
    }

    /**
     * @return list<array<string, string>>
     */
    public static function all(?Settings $settings = null, ?CustomerGroup $group = null, bool $chequeOrder = true, bool $cashAllowed = true): array
    {
        $settings ??= app(Settings::class);

        $text = fn (string $key): string => trim((string) $settings->get($key));

        $methods = [];

        foreach (PaymentMethod::cases() as $method) {
            if (! in_array($method->value, self::allowedMethods($group, $chequeOrder, $cashAllowed), true)) {
                continue;
            }

            $entry = ['method' => $method->value, 'label' => $method->label()];

            $instructions = $text('payment.instructions.'.$method->value);

            if ($method === PaymentMethod::CardTransfer) {
                if (($card = $text('payment.card_number')) !== '') {
                    $entry['card_number'] = $card;
                }
                if (($holder = $text('payment.card_holder')) !== '') {
                    $entry['card_holder'] = $holder;
                }
            }

            if ($method === PaymentMethod::Cheque) {
                if (($payee = $text('payment.cheque_payee')) !== '') {
                    $entry['payee'] = $payee;
                }
                $note = $text('payment.cheque_note');
                $instructions = trim($instructions."\n".$note);
            }

            if ($method === PaymentMethod::Receipt) {
                $instructions = trim($instructions."\n".$text('payment.receipt_note'));
            }

            if ($instructions !== '') {
                $entry['instructions'] = $instructions;
            }

            if (count($entry) > 2) {
                $methods[] = $entry;
            }
        }

        return $methods;
    }
}

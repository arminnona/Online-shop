<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Concerns;

use App\Support\Digits;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * خواندن چک‌های فرم پرداخت (ارقام فارسی، فایل عکس)؛ مشترک بین صفحهٔ پرداخت
 * مشتری و ثبت سفارش ادمین برای مشتری.
 */
trait ReadsChequeInput
{
    /**
     * ارقام فارسی و جداکننده‌ها از مبلغ و شناسهٔ صیاد پاک می‌شوند.
     */
    protected function normalizeCheques(Request $request): void
    {
        foreach (['cheque_portion_rial', 'cheque_term_days', 'markup_percent'] as $field) {
            if ($request->filled($field)) {
                $request->merge([$field => Digits::toLatin((string) $request->input($field))]);
            }
        }

        $cheques = $request->input('cheques');

        if (! is_array($cheques)) {
            return;
        }

        foreach ($cheques as $index => $cheque) {
            if (! is_array($cheque)) {
                continue;
            }

            foreach (['amount_rial', 'sayad_id'] as $field) {
                if (isset($cheque[$field])) {
                    $cheques[$index][$field] = preg_replace('/\D/', '', Digits::toLatin((string) $cheque[$field])) ?? '';
                }
            }
        }

        $request->merge(['cheques' => $cheques]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cheques
     * @return list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number: string|null, image: UploadedFile|null}>
     */
    protected function cheques(Request $request, array $cheques): array
    {
        $list = [];

        foreach (array_values($cheques) as $index => $cheque) {
            $image = $request->file("cheques.{$index}.image");

            $list[] = [
                'amount_rial' => (int) $cheque['amount_rial'],
                'due_date' => (string) $cheque['due_date'],
                'sayad_id' => (string) $cheque['sayad_id'],
                'bank' => (string) $cheque['bank'],
                'number' => isset($cheque['number']) ? (string) $cheque['number'] : null,
                'image' => $image instanceof UploadedFile ? $image : null,
            ];
        }

        return $list;
    }
}

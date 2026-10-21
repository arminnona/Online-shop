<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Ordering\ChequeTerms;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentChequeEvent;
use App\Support\ErrorCode;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * چک‌هایی که مشتری در صفحهٔ پرداخت می‌دهد.
 *
 * قاعده‌ها (`validate`):
 *
 *   • **جمع چک‌ها = سهم چکی سفارش**، نه بیشتر و نه کمتر.
 *   • **رأس چک‌ها ≤ تاریخ تسویه**: میانگین روزها، وزنی بر اساس مبلغ. یک چک
 *     زودتر جای چک دیرتر را باز می‌کند.
 *   • **هیچ چکی دیرتر از سقف تک‌چک نیست** و هیچ‌کدام در گذشته نیست.
 *   • تعداد و حداقل مبلغ از تنظیمات (صفر = بی‌محدودیت).
 *   • شناسهٔ صیاد ۱۶ رقم و یکتا (در همین فهرست و در همهٔ چک‌های ردنشده).
 *
 * چک‌ها «در انتظار بررسی» و در مرحلهٔ «ثبت‌شده» ساخته می‌شوند؛ بقیه کار
 * ادمین است (`ReviewChequeStep`).
 *
 * @see docs/CHEQUE_PLAN.md
 */
final class SubmitCheques
{
    public function __construct(
        private readonly Settings $settings,
        private readonly PayOutstanding $documents,
    ) {}

    /** امروز به وقت فروشگاه؛ روزِ هر چک از همین شمرده می‌شود. */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('shop.timezone', 'Asia/Tehran'))->startOfDay();
    }

    /** روزِ یک تاریخ سررسید، از امروز. */
    public static function dayOf(string $dueDate, ?CarbonImmutable $from = null): int
    {
        $from ??= self::today();
        $due = CarbonImmutable::parse($dueDate, $from->getTimezone())->startOfDay();

        return (int) $from->diffInDays($due, false);
    }

    /**
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @param  bool  $lenient  ثبت سفارش برای مشتری با اجازهٔ عبور: تاریخِ دورتر از سقف تک‌چک و رأسِ بیشتر
     *                         خطا نیست و به‌صورت هشدار برمی‌گردد
     * @return list<string> هشدارهای عبور از حد استاندارد؛ بدون `$lenient` همیشه خالی است
     */
    public function validate(array $cheques, int $portionRial, int $termDays, int $singleMaxDays, ?CarbonImmutable $from = null, bool $lenient = false): array
    {
        $notes = [];
        $errors = [];
        $maxCount = $this->settings->int('cheque.max_count');
        $minAmount = $this->settings->int('cheque.min_amount_rial');

        if ($cheques === []) {
            throw $this->fail('دست‌کم یک چک وارد کنید.', ['cheques' => ['چکی وارد نشده است.']]);
        }

        if ($maxCount > 0 && count($cheques) > $maxCount) {
            throw $this->fail(sprintf('حداکثر %d چک می‌شود داد.', $maxCount), ['cheques' => ['تعداد چک‌ها بیش از حد مجاز است.']]);
        }

        $schedule = [];
        $seen = [];

        foreach ($cheques as $index => $cheque) {
            $amount = $cheque['amount_rial'];
            $day = self::dayOf($cheque['due_date'], $from);

            if ($amount < 1) {
                $errors["cheques.{$index}.amount_rial"][] = 'مبلغ چک را وارد کنید.';
            } elseif ($minAmount > 0 && $amount < $minAmount) {
                $errors["cheques.{$index}.amount_rial"][] = sprintf('مبلغ هر چک دست‌کم %s ریال است.', number_format($minAmount));
            }

            if ($day < 0) {
                $errors["cheques.{$index}.due_date"][] = 'تاریخ چک نمی‌تواند گذشته باشد.';
            } elseif ($day > $singleMaxDays) {
                if ($lenient) {
                    $notes[] = sprintf('چک %d: سررسید %d روز بعد است و از حداکثر استاندارد (%d روز) دورتر است.', $index + 1, $day, $singleMaxDays);
                } else {
                    $errors["cheques.{$index}.due_date"][] = sprintf('تاریخ هر چک حداکثر %d روز بعد است.', $singleMaxDays);
                }
            }

            $sayad = $cheque['sayad_id'];

            if (preg_match('/^\d{16}$/', $sayad) !== 1) {
                $errors["cheques.{$index}.sayad_id"][] = 'شناسهٔ صیادی ۱۶ رقم است.';
            } elseif (isset($seen[$sayad])) {
                $errors["cheques.{$index}.sayad_id"][] = 'این شناسهٔ صیادی دو بار وارد شده است.';
            } elseif ($this->sayadTaken($sayad)) {
                $errors["cheques.{$index}.sayad_id"][] = 'این شناسهٔ صیادی قبلاً برای چک دیگری ثبت شده است.';
            }

            $seen[$sayad] = true;

            if (trim($cheque['bank']) === '') {
                $errors["cheques.{$index}.bank"][] = 'بانک را انتخاب کنید.';
            }

            $schedule[] = ['amount' => $amount, 'day' => $day];
        }

        if ($errors !== []) {
            throw $this->fail('مشخصات چک‌ها را بررسی کنید.', $errors);
        }

        $sum = array_sum(array_column($schedule, 'amount'));

        if ($sum !== $portionRial) {
            throw $this->fail(
                sprintf('جمع چک‌ها باید %s ریال باشد؛ الان %s ریال است.', number_format($portionRial), number_format($sum)),
                ['cheques' => ['جمع چک‌ها با مبلغ چکی سفارش برابر نیست.']],
                ['portion_rial' => $portionRial, 'sum_rial' => $sum],
            );
        }

        // «پول × روز» چک‌ها از «مبلغ × تاریخ تسویه» بیشتر نشود؛ عدد صحیح، بی‌خطای گرد کردن.
        $moneyDays = array_sum(array_map(fn (array $c): int => $c['amount'] * $c['day'], $schedule));

        if ($moneyDays > $portionRial * $termDays && $lenient) {
            $notes[] = sprintf(
                'رأس چک‌ها %s روز می‌شود و از تاریخ تسویه سفارش (%d روز) دیرتر است.',
                number_format(ChequeTerms::weightedDay($schedule), 1),
                $termDays,
            );
        } elseif ($moneyDays > $portionRial * $termDays) {
            throw $this->fail(
                sprintf(
                    'رأس چک‌ها %s روز می‌شود ولی حداکثر %d روز است؛ تاریخ یکی از چک‌ها را جلوتر بیاورید یا مبلغ چک زودتر را بیشتر کنید.',
                    number_format(ChequeTerms::weightedDay($schedule), 1),
                    $termDays,
                ),
                ['cheques' => ['رأس چک‌ها از تاریخ تسویه دیرتر است.']],
                ['weighted_day' => ChequeTerms::weightedDay($schedule), 'term_days' => $termDays],
            );
        }

        return $notes;
    }

    /**
     * چک‌ها را روی سفارش می‌سازد. سفارش باید زیر قفل باشد.
     *
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @param  list<string>  $written  فایل‌های نوشته‌شده، برای پاک‌سازی اگر تراکنش برگشت
     * @return list<Payment>
     */
    public function create(Order $order, array $cheques, ?int $userId, array &$written): array
    {
        $payments = [];

        foreach ($cheques as $cheque) {
            $number = trim((string) ($cheque['number'] ?? ''));

            $payment = Payment::query()->create([
                'order_id' => $order->id,
                'method' => PaymentMethod::Cheque,
                'status' => PaymentStatus::Pending,
                'amount_rial' => $cheque['amount_rial'],
                'paid_at' => now(),
                'cheque_number' => $number === '' ? null : $number,
                'cheque_sayad_id' => $cheque['sayad_id'],
                'cheque_bank' => trim($cheque['bank']),
                'cheque_due_date' => $cheque['due_date'],
                // وضعیت بانکی از «نزد ما» شروع می‌شود ولی تا مراحل بررسی
                // تمام نشود جلو نمی‌رود (`UpdateChequeStatus`).
                'cheque_status' => ChequeStatus::Received,
                'cheque_step' => ChequeStep::Submitted,
                'created_by' => $userId,
            ]);

            PaymentChequeEvent::query()->create([
                'payment_id' => $payment->id,
                'action' => 'submit',
                'step' => ChequeStep::Submitted,
                'user_id' => $userId,
            ]);

            $image = $cheque['image'] ?? null;

            if ($image instanceof UploadedFile) {
                $this->documents->attachDocument($payment, $image, $written);
            }

            $payments[] = $payment;
        }

        return $payments;
    }

    private function sayadTaken(string $sayad): bool
    {
        return Payment::query()
            ->where('cheque_sayad_id', $sayad)
            ->where('status', '<>', PaymentStatus::Rejected->value)
            ->exists();
    }

    /**
     * @param  array<string, list<string>>  $errors
     * @param  array<string, mixed>  $meta
     */
    private function fail(string $message, array $errors, array $meta = []): ApiException
    {
        return ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, $errors, $meta);
    }
}

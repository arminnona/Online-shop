<?php

declare(strict_types=1);

namespace App\Domain\Telegram\Bot;

use App\Domain\Inventory\FreeStock;
use App\Domain\Ordering\OrderStage;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Support\TicketStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\Fa;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * متن، عکس و دکمه‌های همه پیام‌های بات مدیریت.
 *
 * هم پاسخ دستورها از اینجا می‌آید و هم اعلان‌های خودکار، تا یک
 * «کارت فیش» همه‌جا یک شکل باشد.
 *
 * متن‌ها **ساده** هستند (بدون قالب‌بندی): نام مشتری و متن تیکت هر چیزی
 * می‌تواند باشد و قالب‌بندی، با یک نویسه نامناسب، ارسال را می‌شکند.
 *
 * @phpstan-type Keyboard list<list<array{text: string, callback_data: string}>>
 * @phpstan-type Card array{text: string, photo: string|null, keyboard: Keyboard}
 */
final class BotViews
{
    private const TZ = 'Asia/Tehran';

    public function __construct(private readonly FreeStock $freeStock) {}

    /* ─── منو ───────────────────────────────────────────────────── */

    /**
     * @return Keyboard
     */
    public function menu(): array
    {
        return [
            [['text' => '📊 امروز', 'callback_data' => 'm:today'], ['text' => '💳 فیش‌ها', 'callback_data' => 'm:pay']],
            [['text' => '🧾 چک‌ها', 'callback_data' => 'm:chq'], ['text' => '🎫 تیکت‌ها', 'callback_data' => 'm:tkt']],
            [['text' => '📦 سفارش‌ها', 'callback_data' => 'm:ord'], ['text' => '⚠️ موجودی', 'callback_data' => 'm:stk']],
        ];
    }

    /* ─── فیش و چک ───────────────────────────────────────────────── */

    /**
     * @return Card
     */
    public function payment(Payment $payment): array
    {
        $payment->loadMissing(['order.customer.user', 'document']);

        $isCheque = $payment->method === PaymentMethod::Cheque;
        $order = $payment->order;

        $lines = [
            ($isCheque ? '🧾 چک در انتظار تأیید' : '💳 پرداخت در انتظار تأیید').' #'.Fa::digits($payment->id),
            'سفارش '.Fa::digits($order->number).' — '.$this->customerName($order),
            'مبلغ: '.Fa::toman($payment->amount_rial),
            'روش: '.$payment->method->label(),
        ];

        if ($isCheque) {
            $lines = [...$lines, ...$this->chequeDetails($payment)];
        } elseif ($payment->reference !== null && $payment->reference !== '') {
            $lines[] = 'مرجع: '.Fa::digits($payment->reference);
        }

        if ($payment->card_last4 !== null) {
            $lines[] = 'چهار رقم آخر کارت: '.Fa::digits($payment->card_last4);
        }

        $lines[] = 'مانده بدهی سفارش: '.Fa::toman($order->outstandingRial());

        return [
            'text' => implode("\n", $lines),
            'photo' => $this->documentPath($payment),
            'keyboard' => $this->paymentKeyboard($payment),
        ];
    }

    /**
     * @return Keyboard
     */
    public function paymentKeyboard(Payment $payment): array
    {
        if ($payment->status !== PaymentStatus::Pending) {
            return [];
        }

        return [[
            ['text' => '✅ تأیید', 'callback_data' => 'pa:'.$payment->id],
            ['text' => '❌ رد', 'callback_data' => 'pr:'.$payment->id],
        ]];
    }

    /**
     * کارت یک چک تأییدشده که هنوز نقد نشده.
     *
     * @return Card
     */
    public function cheque(Payment $payment): array
    {
        $payment->loadMissing(['order.customer.user', 'document']);
        $order = $payment->order;

        $lines = [
            '🧾 چک #'.Fa::digits($payment->id).' — '.$payment->cheque_status?->label(),
            'سفارش '.Fa::digits($order->number).' — '.$this->customerName($order),
            'مبلغ: '.Fa::toman($payment->amount_rial),
            ...$this->chequeDetails($payment),
        ];

        return [
            'text' => implode("\n", $lines),
            'photo' => $this->documentPath($payment),
            'keyboard' => $this->chequeKeyboard($payment),
        ];
    }

    /**
     * @return Keyboard
     */
    public function chequeKeyboard(Payment $payment): array
    {
        $row = [];

        if ($payment->cheque_status === ChequeStatus::Received) {
            $row[] = ['text' => '🏦 به بانک رفت', 'callback_data' => 'cd:'.$payment->id];
        }

        if ($payment->cheque_status?->isUncleared() === true && $payment->status === PaymentStatus::Approved) {
            $row[] = ['text' => '✅ پاس شد', 'callback_data' => 'cc:'.$payment->id];
            $row[] = ['text' => '❌ برگشت', 'callback_data' => 'cb:'.$payment->id];
        }

        return $row === [] ? [] : [$row];
    }

    /**
     * @return list<string>
     */
    private function chequeDetails(Payment $payment): array
    {
        $lines = [];

        if ($payment->cheque_number !== null) {
            $lines[] = 'شماره چک: '.Fa::digits($payment->cheque_number);
        }

        if ($payment->cheque_sayad_id !== null) {
            $lines[] = 'صیاد: '.Fa::digits($payment->cheque_sayad_id);
        }

        if ($payment->cheque_bank !== null) {
            $lines[] = 'بانک: '.$payment->cheque_bank;
        }

        if ($payment->cheque_due_date !== null) {
            $lines[] = 'سررسید: '.Fa::date($payment->cheque_due_date).' ('.$this->relativeDay($payment->cheque_due_date).')';
        }

        return $lines;
    }

    /** مسیر فایل فیش یا تصویر چک روی دیسک، یا null. */
    private function documentPath(Payment $payment): ?string
    {
        $media = $payment->document;

        if ($media === null) {
            return null;
        }

        foreach (['private', 'media'] as $disk) {
            if (Storage::disk($disk)->exists($media->path)) {
                return Storage::disk($disk)->path($media->path);
            }
        }

        return null;
    }

    /* ─── تیکت ───────────────────────────────────────────────────── */

    /**
     * @return Card
     */
    public function ticket(Ticket $ticket, ?TicketMessage $message = null): array
    {
        $ticket->loadMissing(['customer.user', 'order']);
        $message ??= $ticket->messages()->latest('id')->first();

        $lines = [
            '🎫 تیکت #'.Fa::digits($ticket->id).' — '.($ticket->customer->invoice_name ?? $ticket->customer->user->displayName()),
            'موضوع: '.$ticket->subject,
        ];

        if ($ticket->order !== null) {
            $lines[] = 'سفارش: '.Fa::digits($ticket->order->number);
        }

        $lines[] = 'وضعیت: '.$ticket->status->label();

        if ($message !== null) {
            $lines[] = '';
            $lines[] = ($message->fromCustomer() ? '👤 مشتری' : '🛠 پشتیبانی').':';
            $lines[] = $message->body;
        }

        return [
            'text' => $this->clip(implode("\n", $lines), 1000),
            'photo' => $message !== null ? $this->attachmentPath($message) : null,
            'keyboard' => $this->ticketKeyboard($ticket),
        ];
    }

    /**
     * @return Keyboard
     */
    public function ticketKeyboard(Ticket $ticket): array
    {
        if ($ticket->status === TicketStatus::Closed) {
            return [];
        }

        return [[
            ['text' => '💬 پاسخ', 'callback_data' => 'tr:'.$ticket->id],
            ['text' => '📖 مکالمه', 'callback_data' => 'tv:'.$ticket->id],
            ['text' => '✖ بستن', 'callback_data' => 'tc:'.$ticket->id],
        ]];
    }

    /** چند پیام آخر تیکت، برای «مکالمه». */
    public function conversation(Ticket $ticket): string
    {
        $ticket->loadMissing('customer.user');
        $messages = $ticket->messages()->latest('id')->limit(8)->get()->reverse();

        $lines = ['🎫 تیکت #'.Fa::digits($ticket->id).' — '.$ticket->subject, ''];

        foreach ($messages as $message) {
            $lines[] = ($message->fromCustomer() ? '👤 ' : '🛠 ').Fa::dateTime($message->created_at).':';
            $lines[] = $message->body.($message->media_id !== null ? ' 📎' : '');
            $lines[] = '';
        }

        return $this->clip(implode("\n", $lines), 3800);
    }

    private function attachmentPath(TicketMessage $message): ?string
    {
        $media = $message->attachment;

        if ($media === null) {
            return null;
        }

        $disk = Storage::disk('private');

        return $disk->exists($media->path) ? $disk->path($media->path) : null;
    }

    /* ─── گزارش‌ها ──────────────────────────────────────────────── */

    public function today(): string
    {
        $now = CarbonImmutable::now(self::TZ);
        $start = $now->startOfDay();

        $sales = Order::query()
            ->where('placed_at', '>=', $start)
            ->whereNotIn('stage', [OrderStage::Placed->value, OrderStage::Cancelled->value]);

        $count = (clone $sales)->count();
        $total = (int) (clone $sales)->sum('total_rial');

        $toShip = Order::query()
            ->whereIn('stage', [OrderStage::Confirmed->value, OrderStage::Picking->value, OrderStage::Packing->value])
            ->count();

        $shipped = Order::query()->where('stage', OrderStage::Shipped->value)->count();

        $pendingPayments = Payment::query()->where('status', PaymentStatus::Pending)->count();
        $today = $now->toDateString();
        $tomorrow = $now->addDay()->toDateString();

        $dueToday = $this->unclearedCheques()->whereDate('cheque_due_date', $today)->count();
        $dueTomorrow = $this->unclearedCheques()->whereDate('cheque_due_date', $tomorrow)->count();
        $overdue = $this->unclearedCheques()->whereDate('cheque_due_date', '<', $today)->count();

        $tickets = Ticket::query()->where('status', TicketStatus::AwaitingStaff)->count();

        return implode("\n", [
            '📊 خلاصه امروز — '.Fa::date($now),
            '',
            '🛒 سفارش امروز: '.Fa::digits($count).' — '.Fa::toman($total),
            '📦 منتظر ارسال: '.Fa::digits($toShip).' | در راه: '.Fa::digits($shipped),
            '',
            '💳 فیش در انتظار تأیید: '.Fa::digits($pendingPayments),
            '🧾 چک سررسید امروز: '.Fa::digits($dueToday).' | فردا: '.Fa::digits($dueTomorrow).' | معوق: '.Fa::digits($overdue),
            '🎫 تیکت بی‌پاسخ: '.Fa::digits($tickets),
        ]);
    }

    public function orders(): string
    {
        $lines = ['📦 سفارش‌ها'];

        $byStage = Order::query()
            ->whereNotIn('stage', [OrderStage::Closed->value, OrderStage::Cancelled->value, OrderStage::Placed->value])
            ->selectRaw('stage, count(*) as c')
            ->groupBy('stage')
            ->pluck('c', 'stage');

        foreach (OrderStage::cases() as $stage) {
            if (($byStage[$stage->value] ?? 0) > 0) {
                $lines[] = '• '.$stage->label().': '.Fa::digits((int) $byStage[$stage->value]);
            }
        }

        $lines[] = '';
        $lines[] = 'آخرین سفارش‌ها:';

        $recent = Order::query()
            ->with('customer.user')
            ->whereNot('stage', OrderStage::Placed->value)
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        foreach ($recent as $order) {
            $lines[] = '• '.Fa::digits($order->number).' | '.$this->customerName($order).' | '
                .Fa::toman($order->total_rial).' | '.$order->stage->label();
        }

        return implode("\n", $lines);
    }

    public function stock(): string
    {
        $products = Product::query()->visibleInShop()->get(['id', 'name', 'low_stock_threshold']);
        $free = $this->freeStock->forSingleSale($products->modelKeys());

        $out = [];
        $low = [];

        foreach ($products as $product) {
            $qty = $free[$product->id] ?? 0;

            if ($qty <= 0) {
                $out[] = '• '.$product->name;
            } elseif ($product->low_stock_threshold > 0 && $qty <= $product->low_stock_threshold) {
                $low[] = '• '.$product->name.' — '.Fa::digits($qty).' عدد';
            }
        }

        $lines = ['⚠️ موجودی', ''];
        $lines[] = 'ناموجود ('.Fa::digits(count($out)).'):';
        $lines = [...$lines, ...($out === [] ? ['—'] : array_slice($out, 0, 20))];
        $lines[] = '';
        $lines[] = 'رو به اتمام ('.Fa::digits(count($low)).'):';
        $lines = [...$lines, ...($low === [] ? ['—'] : array_slice($low, 0, 20))];

        return $this->clip(implode("\n", $lines), 3800);
    }

    /**
     * چک‌های تأییدشده‌ای که هنوز نقد نشده‌اند، به ترتیب سررسید.
     *
     * @return Builder<Payment>
     */
    public function unclearedCheques(): Builder
    {
        return Payment::query()
            ->where('method', PaymentMethod::Cheque)
            ->where('status', PaymentStatus::Approved)
            ->whereIn('cheque_status', [ChequeStatus::Received->value, ChequeStatus::Deposited->value]);
    }

    /** خلاصه چک‌ها: معوق، امروز، فردا، این هفته. */
    public function chequeSummary(): string
    {
        $now = CarbonImmutable::now(self::TZ);
        $today = $now->toDateString();

        $sum = fn (Builder $q): array => [(clone $q)->count(), (int) (clone $q)->sum('amount_rial')];

        [$overdueN, $overdueSum] = $sum($this->unclearedCheques()->whereDate('cheque_due_date', '<', $today));
        [$todayN, $todaySum] = $sum($this->unclearedCheques()->whereDate('cheque_due_date', $today));
        [$tomorrowN, $tomorrowSum] = $sum($this->unclearedCheques()->whereDate('cheque_due_date', $now->addDay()->toDateString()));
        [$weekN, $weekSum] = $sum($this->unclearedCheques()
            ->whereDate('cheque_due_date', '>', $now->addDay()->toDateString())
            ->whereDate('cheque_due_date', '<=', $now->addDays(7)->toDateString()));

        return implode("\n", [
            '🧾 چک‌ها — '.Fa::date($now),
            '',
            '🔴 معوق: '.Fa::digits($overdueN).' چک — '.Fa::toman($overdueSum),
            '🟠 امروز: '.Fa::digits($todayN).' چک — '.Fa::toman($todaySum),
            '🟡 فردا: '.Fa::digits($tomorrowN).' چک — '.Fa::toman($tomorrowSum),
            '🟢 ۷ روز آینده: '.Fa::digits($weekN).' چک — '.Fa::toman($weekSum),
        ]);
    }

    /* ─── کمک‌ها ───────────────────────────────────────────────── */

    private function customerName(Order $order): string
    {
        $customer = $order->customer;

        return $customer->invoice_name ?? $customer->user->displayName();
    }

    private function relativeDay(CarbonImmutable $date): string
    {
        // سررسید «تاریخ» است؛ هر دو سر نیمه‌شبِ تهران، وگرنه روز یکی جابه‌جا می‌شود.
        $days = (int) round(CarbonImmutable::now(self::TZ)->startOfDay()
            ->diffInDays(CarbonImmutable::parse($date->toDateString(), self::TZ)->startOfDay(), false));

        return match (true) {
            $days === 0 => 'امروز',
            $days === 1 => 'فردا',
            $days === -1 => 'دیروز',
            $days > 1 => Fa::digits($days).' روز دیگر',
            default => Fa::digits(abs($days)).' روز پیش',
        };
    }

    private function clip(string $text, int $limit): string
    {
        return mb_strlen($text) > $limit ? mb_substr($text, 0, $limit - 1).'…' : $text;
    }
}

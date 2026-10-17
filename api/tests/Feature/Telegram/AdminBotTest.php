<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\PaymentStatus;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Support\TicketDesk;
use App\Domain\Support\TicketStatus;
use App\Domain\Telegram\Bot\AdminBot;
use App\Domain\Telegram\Bot\BotNotifier;
use App\Models\Payment;
use App\Models\TicketMessage;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

use function Tests\Feature\Ordering\makeChequeOrder;
use function Tests\Feature\Ordering\placeTestOrder;

/**
 * بات مدیریت تلگرام: فقط مدیر، با تأیید فیش، وضعیت چک و پاسخ به تیکت.
 *
 * تلگرام با `Http::fake` شبیه‌سازی می‌شود.
 */
beforeEach(function (): void {
    Storage::fake('media');
    Storage::fake('private');
    Cache::flush();

    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    config([
        'services.telegram.token' => 'CHANNEL',
        'services.telegram_admin.token' => 'ADMIN',
        'services.telegram.admin_chat_id' => '555',
    ]);

    Http::fake(fn () => Http::response(['ok' => true, 'result' => ['message_id' => 9]]));

    $this->admin = User::factory()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);

    $placed = placeTestOrder();
    $this->customer = $placed['customer'];
    $this->order = $placed['order'];

    $this->bot = app(AdminBot::class);

    $this->say = fn (string $text, string $chat = '555') => $this->bot->handle([
        'update_id' => 1,
        'message' => ['message_id' => 1, 'chat' => ['id' => (int) $chat, 'type' => 'private'], 'text' => $text],
    ]);

    $this->tap = fn (string $data, string $chat = '555') => $this->bot->handle([
        'update_id' => 2,
        'callback_query' => [
            'id' => 'cb1',
            'data' => $data,
            'message' => ['message_id' => 77, 'chat' => ['id' => (int) $chat, 'type' => 'private']],
        ],
    ]);

    $this->sentTo = fn (string $method): int => Http::recorded(
        fn (Request $r): bool => str_ends_with($r->url(), '/'.$method),
    )->count();
});

function pendingReceipt(): Payment
{
    return app(RecordPayment::class)(test()->order->fresh(), PaymentMethod::Receipt, [
        'amount_rial' => test()->order->total_rial,
    ]);
}

it('ignores everybody except the admin chat, without saying a word', function (): void {
    ($this->say)('/today', '999');
    ($this->tap)('m:today', '999');

    Http::assertNothingSent();
});

it('shows the chat id while no admin is configured yet', function (): void {
    config(['services.telegram.admin_chat_id' => '']);

    ($this->say)('/start', '999');

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r['text'], 'TELEGRAM_ADMIN_CHAT_ID=999'));
});

it('answers /today with a summary and the menu', function (): void {
    ($this->say)('/today');

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r['text'], 'خلاصه امروز')
        && str_contains((string) $r['reply_markup'], 'm:pay'));
});

describe('payments', function (): void {
    it('asks before approving and then approves through the same domain action', function (): void {
        $payment = pendingReceipt();

        ($this->tap)('pa:'.$payment->id);

        // هنوز تأیید نشده؛ فقط دکمه «مطمئنید؟» آمده.
        expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
            ->and(($this->sentTo)('editMessageReplyMarkup'))->toBe(1);

        ($this->tap)('pa!:'.$payment->id);

        expect($payment->fresh()->status)->toBe(PaymentStatus::Approved)
            ->and($payment->fresh()->reviewed_by)->toBe($this->admin->id)
            ->and($this->order->fresh()->paid_rial)->toBe($this->order->total_rial);
    });

    it('cancelling the confirmation puts the original buttons back', function (): void {
        $payment = pendingReceipt();

        ($this->tap)('pa:'.$payment->id);
        ($this->tap)('n:pa'.$payment->id);

        expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
            ->and(($this->sentTo)('editMessageReplyMarkup'))->toBe(2);
    });

    it('rejects with the next text as the reason', function (): void {
        $payment = pendingReceipt();

        ($this->tap)('pr:'.$payment->id);
        ($this->say)('فیش خوانا نیست');

        $payment = $payment->fresh();

        expect($payment->status)->toBe(PaymentStatus::Rejected)
            ->and($payment->reject_reason)->toBe('فیش خوانا نیست');
    });

    it('reports a domain refusal instead of crashing', function (): void {
        $payment = pendingReceipt();
        app(ReviewPayment::class)->approve($payment);

        ($this->tap)('pa!:'.$payment->id);

        Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['text'] ?? ''), '⚠️'));
    });

    it('lists pending payments as cards with approve and reject buttons', function (): void {
        pendingReceipt();

        ($this->say)('/payments');

        Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['text'] ?? ''), 'پرداخت در انتظار تأیید')
            && str_contains((string) ($r['reply_markup'] ?? ''), 'pa:')
            && str_contains((string) ($r['reply_markup'] ?? ''), 'pr:'));
    });
});

describe('cheques', function (): void {
    beforeEach(function (): void {
        $this->order->group->update(['allow_cheque' => true]);
        $order = makeChequeOrder($this->order);

        $this->cheque = app(RecordPayment::class)($order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => $order->total_rial,
            'cheque_number' => '777',
            // «فردا» به وقت تهران است (ربات همان را می‌خواند)؛ `now()` به UTC است و
            // بین ۲۰:۳۰ تا ۲۴ UTC یک روز عقب می‌افتد.
            'cheque_due_date' => now('Asia/Tehran')->addDay()->toDateString(),
        ]);
        app(ReviewPayment::class)->approve($this->cheque);
    });

    it('marks a received cheque as cleared through deposited, after confirmation', function (): void {
        ($this->tap)('cc:'.$this->cheque->id);
        expect($this->cheque->fresh()->cheque_status)->toBe(ChequeStatus::Received);

        ($this->tap)('cc!:'.$this->cheque->id);

        expect($this->cheque->fresh()->cheque_status)->toBe(ChequeStatus::Cleared);
    });

    it('marks a cheque as bounced and the order owes again', function (): void {
        ($this->tap)('cb!:'.$this->cheque->id);

        expect($this->cheque->fresh()->cheque_status)->toBe(ChequeStatus::Bounced)
            ->and($this->order->fresh()->paid_rial)->toBe(0);
    });

    it('moves a received cheque to deposited with one tap', function (): void {
        ($this->tap)('cd:'.$this->cheque->id);

        expect($this->cheque->fresh()->cheque_status)->toBe(ChequeStatus::Deposited);
    });

    it('lists cheques due within a week with the summary', function (): void {
        ($this->say)('/cheques');

        Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['text'] ?? ''), 'چک‌ها —'));
        Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['text'] ?? ''), 'فردا')
            && str_contains((string) ($r['reply_markup'] ?? ''), 'cc:'));
    });

    it('sends the morning digest only when a cheque is near, with its buttons', function (): void {
        $this->artisan('shop:telegram-digest')->assertSuccessful();

        Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['reply_markup'] ?? ''), 'cb:'));

        Http::fake(fn () => Http::response(['ok' => true, 'result' => ['message_id' => 9]]));
        Payment::query()->update(['cheque_due_date' => now()->addMonths(2)->toDateString()]);

        $this->artisan('shop:telegram-digest')->assertSuccessful();

        Http::assertNothingSent();
    });
});

describe('tickets', function (): void {
    beforeEach(function (): void {
        $this->ticket = app(TicketDesk::class)->open($this->customer, 'کالا خراب است', 'سلام، بسته شکسته بود.');
    });

    it('replies to the ticket with the next text, as staff via telegram', function (): void {
        ($this->tap)('tr:'.$this->ticket->id);
        ($this->say)('عذرخواهی می‌کنیم، جایگزین می‌فرستیم.');

        $reply = TicketMessage::query()->where('ticket_id', $this->ticket->id)->latest('id')->first();

        expect($reply->author)->toBe('staff')
            ->and($reply->via)->toBe('telegram')
            ->and($reply->user_id)->toBe($this->admin->id)
            ->and($this->ticket->fresh()->status)->toBe(TicketStatus::AwaitingCustomer);
    });

    it('does not treat a plain text as a reply when nothing was asked', function (): void {
        ($this->say)('سلام');

        expect(TicketMessage::query()->count())->toBe(1);
    });

    it('cancels a pending reply with /cancel', function (): void {
        ($this->tap)('tr:'.$this->ticket->id);
        ($this->say)('/cancel');
        ($this->say)('متنی که نباید ثبت شود');

        expect(TicketMessage::query()->count())->toBe(1);
    });

    it('closes the ticket from a button', function (): void {
        ($this->tap)('tc:'.$this->ticket->id);

        expect($this->ticket->fresh()->status)->toBe(TicketStatus::Closed);
    });

    it('notifies the admin of a new customer message, but not of staff replies', function (): void {
        // باز کردن تیکت در beforeEach (صف sync) همان اعلان را فرستاده است.
        Http::assertSent(fn (Request $r): bool => ($r['chat_id'] ?? null) === '555'
            && str_contains((string) ($r['text'] ?? ''), 'کالا خراب است')
            && str_contains((string) $r['reply_markup'], 'tr:'));

        $before = ($this->sentTo)('sendMessage');

        app(TicketDesk::class)->reply($this->ticket, TicketMessage::AUTHOR_STAFF, 'در حال بررسی');

        expect(($this->sentTo)('sendMessage'))->toBe($before);
    });
});

it('notifies the admin of a pending payment with approve and reject buttons', function (): void {
    pendingReceipt();

    // صف sync است، پس تأخیر ۲۰ ثانیه‌ای در تست فوراً اجرا می‌شود.
    Http::assertSent(fn (Request $r): bool => ($r['chat_id'] ?? null) === '555'
        && str_contains((string) ($r['text'] ?? ''), 'پرداخت در انتظار تأیید')
        && str_contains((string) ($r['reply_markup'] ?? ''), 'pa:'));
});

it('stays silent without an admin chat configured', function (): void {
    config(['services.telegram.admin_chat_id' => '']);

    pendingReceipt();

    expect(app(BotNotifier::class)->isConfigured())->toBeFalse();
    Http::assertNothingSent();
});

it('does not announce a payment that was decided before the job ran', function (): void {
    config(['services.telegram.admin_chat_id' => '']);
    $payment = pendingReceipt();
    app(ReviewPayment::class)->approve($payment);

    config(['services.telegram.admin_chat_id' => '555']);
    app(BotNotifier::class)->payment($payment->fresh());

    Http::assertNothingSent();
});

it('can bounce and clear through the same rules as the panel (no skipping states)', function (): void {
    $this->order->group->update(['allow_cheque' => true]);
    $order = makeChequeOrder($this->order);
    $cheque = app(RecordPayment::class)($order->fresh(), PaymentMethod::Cheque, [
        'amount_rial' => $order->total_rial,
        'cheque_number' => '888',
        'cheque_due_date' => now()->addDays(3)->toDateString(),
    ]);
    app(ReviewPayment::class)->approve($cheque);
    ($this->tap)('cb!:'.$cheque->id);

    // برگشتی دیگر پاس نمی‌شود: بات هم همان خطای پنل را می‌گیرد.
    ($this->tap)('cc!:'.$cheque->id);

    expect($cheque->fresh()->cheque_status)->toBe(ChequeStatus::Bounced);
    Http::assertSent(fn (Request $r): bool => str_contains((string) ($r['text'] ?? ''), '⚠️'));
});

it('talks to the admin only through the admin bot token, never the channel bot', function (): void {
    ($this->say)('/today');

    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), '/botADMIN/'));
    Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), '/botCHANNEL/'));
});

it('is off without the admin bot token even if the channel bot has one', function (): void {
    config(['services.telegram_admin.token' => '']);

    pendingReceipt();

    expect(app(BotNotifier::class)->isConfigured())->toBeFalse();
    Http::assertNothingSent();
});

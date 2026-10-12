<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Support\TicketAttachment;
use App\Domain\Support\TicketDesk;
use App\Domain\Support\TicketPresenter;
use App\Domain\Support\TicketStatus;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تیکت‌های پشتیبانی در پنل ادمین.
 *
 * دیدن با `tickets.view` و پاسخ، بستن و باز کردن با `tickets.reply`
 * (مسیرها در routes). پیش‌فرض فهرست «در انتظار پاسخ ما» است و
 * قدیمی‌ترین بی‌پاسخ بالاتر می‌آید.
 */
class TicketController extends Controller
{
    public function __construct(
        private readonly TicketDesk $desk,
        private readonly TicketPresenter $presenter,
        private readonly TicketAttachment $attachments,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['nullable', 'string', Rule::in(['all', ...array_column(TicketStatus::cases(), 'value')])],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        $status = $validated['status'] ?? TicketStatus::AwaitingStaff->value;

        $query = Ticket::query()->with(['customer.user', 'order']);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if (($validated['search'] ?? '') !== '') {
            $term = '%'.trim($validated['search']).'%';
            $query->where(fn ($q) => $q
                ->where('subject', 'like', $term)
                ->orWhereHas('customer.user', fn ($u) => $u->where('name', 'like', $term)->orWhere('mobile', 'like', $term)));
        }

        // بی‌پاسخ‌ها: قدیمی‌ترین اول (کسی که بیشتر منتظر مانده)؛ بقیه: تازه‌ترین اول.
        if ($status === TicketStatus::AwaitingStaff->value) {
            $query->orderBy('last_message_at');
        } else {
            $query->orderByDesc('last_message_at');
        }

        $tickets = $query->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $tickets->setCollection($tickets->getCollection()->map(
                fn (Ticket $ticket): array => $this->presenter->summary($ticket, false),
            )),
            [
                'statuses' => array_map(
                    fn (TicketStatus $s): array => ['value' => $s->value, 'label' => $s->label()],
                    TicketStatus::cases(),
                ),
                'awaiting_staff_count' => Ticket::query()
                    ->where('status', TicketStatus::AwaitingStaff)
                    ->count(),
            ],
        );
    }

    /**
     * شمارنده‌ی ایکون بالای پنل: چند تیکت پیام خوانده‌نشده دارند و چند
     * تیکت منتظر پاسخ ما هستند. سبک است و هر چند ثانیه صدا زده می‌شود.
     */
    public function summary(): JsonResponse
    {
        return ApiResponse::ok([
            'unread' => Ticket::query()
                ->where('unread_by_staff', true)
                ->where('status', '!=', TicketStatus::Closed)
                ->count(),
            'awaiting_staff' => Ticket::query()->where('status', TicketStatus::AwaitingStaff)->count(),
        ]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        $this->desk->markReadByStaff($ticket);

        $ticket->load(['customer.user', 'order', 'messages.user']);

        return ApiResponse::ok(['ticket' => $this->presenter->detail($ticket, false)]);
    }

    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:4000'],
            'image' => ['nullable', 'file', 'image', 'max:5120'],
        ], [
            'body.required' => 'متن پاسخ را بنویسید.',
        ]);

        $message = $this->desk->reply(
            $ticket,
            TicketMessage::AUTHOR_STAFF,
            trim($validated['body']),
            $request->user()?->id,
            $request->file('image'),
        );

        return ApiResponse::created(['message' => $this->presenter->message($message->load('user'), false)]);
    }

    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        $this->desk->close($ticket, $request->user()?->id);

        return ApiResponse::ok(['status' => TicketStatus::Closed->value]);
    }

    public function reopen(Request $request, Ticket $ticket): JsonResponse
    {
        $this->desk->reopen($ticket, $request->user()?->id);

        return ApiResponse::ok(['status' => TicketStatus::AwaitingCustomer->value]);
    }

    public function attachment(Request $request, Ticket $ticket, TicketMessage $message): BinaryFileResponse
    {
        abort_unless($message->ticket_id === $ticket->id, 404);

        return $this->attachments->response($message, $request->boolean('thumb'));
    }
}

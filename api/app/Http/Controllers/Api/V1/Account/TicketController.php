<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Support\TicketAttachment;
use App\Domain\Support\TicketDesk;
use App\Domain\Support\TicketPresenter;
use App\Domain\Support\TicketStatus;
use App\Http\Controllers\Api\V1\Account\Concerns\ResolvesCustomerItems;
use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * تیکت‌های پشتیبانی مشتری.
 *
 * هر مسیر فقط تیکت‌های **خود** مشتری را می‌بیند؛ تیکت دیگران ۴۰۴ است،
 * نه ۴۰۳، تا وجودش لو نرود.
 */
class TicketController extends Controller
{
    use ResolvesCustomerItems;

    /** یک عکس، حداکثر ۵ مگابایت — فیش یا عکس کالای خراب. */
    private const IMAGE_RULES = ['nullable', 'file', 'image', 'max:5120'];

    public function __construct(
        private readonly TicketDesk $desk,
        private readonly TicketPresenter $presenter,
        private readonly TicketAttachment $attachments,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $customer = $this->customerOf($request);

        $tickets = Ticket::query()
            ->where('customer_id', $customer->id)
            ->with('order')
            ->orderByDesc('last_message_at')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $tickets->setCollection($tickets->getCollection()->map(
                fn (Ticket $ticket): array => $this->presenter->summary($ticket, true),
            )),
            ['unread_count' => Ticket::query()
                ->where('customer_id', $customer->id)
                ->where('unread_by_customer', true)
                ->count()],
        );
    }

    public function store(Request $request): JsonResponse
    {
        $customer = $this->customerOf($request);

        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:2', 'max:4000'],
            'order_id' => ['nullable', 'integer'],
            'image' => self::IMAGE_RULES,
        ], [
            'subject.required' => 'موضوع را بنویسید.',
            'body.required' => 'متن پیام را بنویسید.',
            'image.image' => 'فقط عکس پذیرفته می‌شود.',
            'image.max' => 'حجم عکس نباید از ۵ مگابایت بیشتر باشد.',
        ]);

        $ticket = $this->desk->open(
            customer: $customer,
            subject: trim($validated['subject']),
            body: trim($validated['body']),
            orderId: isset($validated['order_id']) ? (int) $validated['order_id'] : null,
            image: $request->file('image'),
        );

        return ApiResponse::created(['ticket' => ['id' => $ticket->id]]);
    }

    public function show(Request $request, Ticket $ticket): JsonResponse
    {
        $ticket = $this->own($request, $ticket);

        $this->desk->markReadByCustomer($ticket);

        $ticket->load(['order', 'messages.user']);

        return ApiResponse::ok(['ticket' => $this->presenter->detail($ticket, true)]);
    }

    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        $ticket = $this->own($request, $ticket);

        $validated = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:4000'],
            'image' => self::IMAGE_RULES,
        ], [
            'body.required' => 'متن پیام را بنویسید.',
            'image.image' => 'فقط عکس پذیرفته می‌شود.',
            'image.max' => 'حجم عکس نباید از ۵ مگابایت بیشتر باشد.',
        ]);

        $message = $this->desk->reply(
            $ticket,
            TicketMessage::AUTHOR_CUSTOMER,
            trim($validated['body']),
            image: $request->file('image'),
        );

        return ApiResponse::created(['message' => $this->presenter->message($message, true)]);
    }

    public function close(Request $request, Ticket $ticket): JsonResponse
    {
        $ticket = $this->own($request, $ticket);

        if ($ticket->status !== TicketStatus::Closed) {
            $this->desk->close($ticket);
        }

        return ApiResponse::ok(['status' => TicketStatus::Closed->value]);
    }

    public function attachment(Request $request, Ticket $ticket, TicketMessage $message): BinaryFileResponse
    {
        $ticket = $this->own($request, $ticket);

        abort_unless($message->ticket_id === $ticket->id, 404);

        return $this->attachments->response($message, $request->boolean('thumb'));
    }

    private function own(Request $request, Ticket $ticket): Ticket
    {
        $customer = $this->customerOf($request);

        abort_unless($ticket->customer_id === $customer->id, 404);

        return $ticket;
    }
}

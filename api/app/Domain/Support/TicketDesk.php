<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Media\ImageStore;
use App\Exceptions\ApiException;
use App\Models\Customer;
use App\Models\Media;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * همه کارهای تیکت: باز کردن، پاسخ دادن، بستن و باز کردن دوباره.
 *
 * سایت، پنل ادمین و بات تلگرام هر سه از همین‌جا رد می‌شوند، تا وضعیت
 * تیکت و پرچم‌های «خوانده‌نشده» در هر سه مسیر یکسان عوض شوند.
 *
 * قاعده‌ها:
 *   • پیام مشتری، تیکت را «در انتظار پاسخ پشتیبانی» می‌کند (و اگر بسته
 *     بود، دوباره باز می‌شود).
 *   • پاسخ کارمند، تیکت را «پاسخ داده شد» می‌کند.
 *   • پاسخ به تیکت بسته، فقط از طرف مشتری ممکن است و آن را باز می‌کند؛
 *     کارمند اول باید آن را باز کند.
 *
 * عکس ضمیمه روی دیسک **خصوصی** می‌رود (مثل فیش پرداخت) و هر دو نسخه
 * اصلی و بندانگشتی از دیسک عمومی پاک می‌شود.
 */
final class TicketDesk
{
    public const DISK = 'private';

    public function __construct(private readonly ImageStore $images) {}

    public function open(
        Customer $customer,
        string $subject,
        string $body,
        ?int $orderId = null,
        ?UploadedFile $image = null,
    ): Ticket {
        if ($orderId !== null) {
            // سفارش یک مشتری دیگر نباید به تیکت این مشتری بچسبد.
            $owns = Order::query()->whereKey($orderId)->where('customer_id', $customer->id)->exists();

            if (! $owns) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'این سفارش پیدا نشد.',
                    ['order_id' => ['این سفارش پیدا نشد.']],
                );
            }
        }

        return DB::transaction(function () use ($customer, $subject, $body, $orderId, $image): Ticket {
            $ticket = Ticket::query()->create([
                'customer_id' => $customer->id,
                'order_id' => $orderId,
                'subject' => $subject,
                'status' => TicketStatus::AwaitingStaff,
                'unread_by_staff' => true,
                'unread_by_customer' => false,
                'last_message_at' => now(),
            ]);

            $this->addMessage($ticket, TicketMessage::AUTHOR_CUSTOMER, $body, null, $image, 'site');

            return $ticket;
        });
    }

    /**
     * @param  string  $via  site | telegram
     */
    public function reply(
        Ticket $ticket,
        string $author,
        string $body,
        ?int $userId = null,
        ?UploadedFile $image = null,
        string $via = 'site',
    ): TicketMessage {
        return DB::transaction(function () use ($ticket, $author, $body, $userId, $image, $via): TicketMessage {
            $ticket = Ticket::query()->whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($ticket->status === TicketStatus::Closed && $author === TicketMessage::AUTHOR_STAFF) {
                throw ApiException::conflict('این تیکت بسته است؛ ابتدا آن را دوباره باز کنید.');
            }

            return $this->addMessage($ticket, $author, $body, $userId, $image, $via);
        });
    }

    public function close(Ticket $ticket, ?int $userId = null, string $via = 'site'): Ticket
    {
        $ticket->update([
            'status' => TicketStatus::Closed,
            'closed_at' => now(),
            'unread_by_staff' => false,
        ]);

        // بستن توسط خود مشتری (userId خالی) لاگ نمی‌خواهد؛ فقط کار کارمند.
        if ($userId !== null) {
            $this->log($ticket, $userId, 'closed', ['via' => $via]);
        }

        return $ticket;
    }

    public function reopen(Ticket $ticket, ?int $userId = null, string $via = 'site'): Ticket
    {
        $ticket->update([
            'status' => TicketStatus::AwaitingCustomer,
            'closed_at' => null,
        ]);

        $this->log($ticket, $userId, 'reopened', ['via' => $via]);

        return $ticket;
    }

    public function markReadByStaff(Ticket $ticket): void
    {
        if ($ticket->unread_by_staff) {
            $ticket->update(['unread_by_staff' => false]);
        }
    }

    public function markReadByCustomer(Ticket $ticket): void
    {
        if ($ticket->unread_by_customer) {
            $ticket->update(['unread_by_customer' => false]);
        }
    }

    private function addMessage(
        Ticket $ticket,
        string $author,
        string $body,
        ?int $userId,
        ?UploadedFile $image,
        string $via,
    ): TicketMessage {
        $message = TicketMessage::query()->create([
            'ticket_id' => $ticket->id,
            'author' => $author,
            'user_id' => $userId,
            'body' => $body,
            'via' => $via,
        ]);

        if ($image !== null) {
            $this->attach($message, $image);
        }

        $fromCustomer = $author === TicketMessage::AUTHOR_CUSTOMER;

        $ticket->update([
            'status' => $fromCustomer ? TicketStatus::AwaitingStaff : TicketStatus::AwaitingCustomer,
            'closed_at' => null,
            'last_message_at' => now(),
            'unread_by_staff' => $fromCustomer,
            'unread_by_customer' => ! $fromCustomer,
        ]);

        // پاسخ کارمند در لاگ تغییرات می‌نشیند: چه کسی، از کجا (سایت یا تلگرام)
        // و چه گفت. پیام مشتری لاگ نمی‌خواهد؛ خودش در تیکت هست.
        if (! $fromCustomer) {
            $this->log($ticket, $userId, 'replied', [
                'message_id' => $message->id,
                'via' => $via,
                'excerpt' => mb_substr($body, 0, 200),
            ]);
        }

        TicketMessageAdded::dispatch($message);

        return $message;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function log(Ticket $ticket, ?int $userId, string $event, array $details): void
    {
        activity('ticket')
            ->performedOn($ticket)
            ->causedBy($userId !== null ? User::query()->find($userId) : null)
            ->event($event)
            ->withProperties(['attributes' => $details])
            ->log('ticket.'.$event);
    }

    private function attach(TicketMessage $message, UploadedFile $image): void
    {
        $stored = $this->images->store($image, 'ticket/'.$message->ticket_id);

        $public = Storage::disk('media');
        $private = Storage::disk(self::DISK);

        foreach ([$stored->path, ImageStore::thumbPathFor($stored->path)] as $relative) {
            $private->put($relative, (string) $public->get($relative));
        }

        $this->images->forget($stored->path);

        $media = new Media([
            'path' => $stored->path,
            'width' => $stored->width,
            'height' => $stored->height,
            'size_bytes' => $stored->sizeBytes,
            'is_primary' => true,
        ]);
        $media->mediable()->associate($message);
        $media->save();

        $message->update(['media_id' => $media->id]);
    }
}

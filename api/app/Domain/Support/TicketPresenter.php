<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\Ticket;
use App\Models\TicketMessage;

/**
 * شکل JSON تیکت و پیام، برای پنل مشتری و پنل ادمین.
 *
 * هر دو یک ساختار دارند و فقط آدرس ضمیمه فرق می‌کند (مسیر مشتری یا
 * مسیر ادمین). `unread` از دید بیننده است: مشتری «پاسخ تازه» می‌بیند و
 * ادمین «پیام تازه».
 */
final class TicketPresenter
{
    public function __construct(private readonly TicketAttachment $attachments) {}

    /**
     * @return array<string, mixed>
     */
    public function summary(Ticket $ticket, bool $forAccount): array
    {
        return [
            'id' => $ticket->id,
            'subject' => $ticket->subject,
            'status' => $ticket->status->value,
            'status_label' => $ticket->status->label(),
            'unread' => $forAccount ? $ticket->unread_by_customer : $ticket->unread_by_staff,
            'order_id' => $ticket->order_id,
            'order_number' => $ticket->relationLoaded('order') ? $ticket->order?->number : null,
            'customer_name' => $forAccount ? null : $this->customerName($ticket),
            'last_message_at' => $ticket->last_message_at?->toIso8601String(),
            'created_at' => $ticket->created_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(Ticket $ticket, bool $forAccount): array
    {
        return $this->summary($ticket, $forAccount) + [
            'messages' => $ticket->messages->map(
                fn (TicketMessage $message): array => $this->message($message, $forAccount),
            )->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function message(TicketMessage $message, bool $forAccount): array
    {
        return [
            'id' => $message->id,
            'author' => $message->author,
            // مشتری نام کارمند را نمی‌بیند؛ فقط «پشتیبانی».
            'author_name' => $message->fromCustomer()
                ? null
                : ($forAccount ? 'پشتیبانی' : ($message->user?->displayName() ?? 'پشتیبانی')),
            'body' => $message->body,
            'via' => $forAccount ? 'site' : $message->via,
            'attachment_url' => $this->attachments->url($message, $forAccount),
            'attachment_thumb_url' => $this->attachments->url($message, $forAccount, true),
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }

    public function customerName(Ticket $ticket): string
    {
        $customer = $ticket->customer;

        return $customer->invoice_name ?? $customer->user->displayName();
    }
}

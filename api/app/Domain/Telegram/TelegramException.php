<?php

declare(strict_types=1);

namespace App\Domain\Telegram;

use RuntimeException;

final class TelegramException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $errorCode = 0,
        public readonly int $retryAfter = 0,
    ) {
        parent::__construct($message, $errorCode);
    }

    /** ویرایش بی‌تغییر: خطا نیست، فقط کاری نمانده. */
    public function isNotModified(): bool
    {
        return str_contains($this->getMessage(), 'message is not modified');
    }

    /** پیام دیگر وجود ندارد (دستی پاک شده) یا حذفش ممکن نیست. */
    public function isMessageGone(): bool
    {
        return str_contains($this->getMessage(), 'message to delete not found')
            || str_contains($this->getMessage(), 'message to edit not found')
            || str_contains($this->getMessage(), 'MESSAGE_ID_INVALID');
    }
}

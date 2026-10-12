<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Models\TicketMessage;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * پیامی به تیکت اضافه شد (از مشتری یا کارمند).
 *
 * بات مدیریت به همین گوش می‌دهد تا پیام مشتری را به ادمین خبر بدهد.
 */
final class TicketMessageAdded
{
    use Dispatchable;

    public function __construct(public readonly TicketMessage $message) {}
}

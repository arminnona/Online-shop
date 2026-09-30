<?php

declare(strict_types=1);

namespace App\Domain\Identity\Sms;

use RuntimeException;

/**
 * ارسال پیامک شکست خورد.
 *
 * جدا از ApiException است: این خطای سرویس بیرونی است، نه نقض قاعده
 * تجاری، و لایه بالاتر تصمیم می‌گیرد چه پاسخی به کاربر بدهد.
 */
class SmsDeliveryException extends RuntimeException {}

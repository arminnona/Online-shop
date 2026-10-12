<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        /*
         | مرورگر واقعی هدر Origin می‌فرستد و Sanctum با همان تشخیص می‌دهد
         | درخواست از فرانت خودی است و پشته کوکی، نشست و CSRF را اجرا
         | می‌کند. بدون این هدر، تست‌ها مسیری را می‌آزمودند که کاربر
         | واقعی هیچ‌وقت از آن رد نمی‌شود.
         */
        $this->withHeader('Origin', (string) config('app.url'));

        /*
         | هیچ درخواست بیرونی بدون `Http::fake` اجازه ندارد. اگر روزی چیزی
         | (تلگرام، پیامک، ...) در تستی واقعاً صدا زده شود، تست با خطای روشن
         | می‌شکند، نه اینکه بی‌صدا به یک سرویس واقعی پیام بفرستد.
         */
        Http::preventStrayRequests();
    }
}

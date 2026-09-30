<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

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
    }
}

<?php

declare(strict_types=1);

/**
 * محدودیت نرخ هر مسیر سطل خودش را دارد.
 *
 * `throttle:N,1` بدون نام سطل، شمارندهٔ همهٔ مسیرها را یکی می‌کند؛ پس مرور
 * کاتالوگ سقف ورود (۱۰ در دقیقه) را مصرف می‌کرد و مشتری موقع ورود ۴۲۹
 * می‌گرفت. این تست جلوی برگشت آن را می‌گیرد.
 */
it('does not let catalog browsing use up the login limit', function (): void {
    // بیش از سقف ورود (۱۰) و کمتر از سقف کاتالوگ (۱۲۰)
    for ($i = 0; $i < 15; $i++) {
        $this->getJson('/api/v1/shop/brand')->assertOk();
    }

    $this->postJson('/api/v1/shop/auth/login', ['identifier' => '09120000000', 'password' => 'wrong'])
        ->assertStatus(422);
});

it('still stops repeated failed logins', function (): void {
    // قفل حساب (AuthService) یا سقف IP؛ هرکدام زودتر برسد، پیش از ۱۲ تلاش.
    $stopped = false;

    for ($i = 0; $i < 12 && ! $stopped; $i++) {
        $stopped = $this->postJson('/api/v1/shop/auth/login', ['identifier' => '09120000000', 'password' => 'wrong'])
            ->status() === 429;
    }

    expect($stopped)->toBeTrue();
});

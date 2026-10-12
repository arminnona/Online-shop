<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Support\TicketDesk;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\User;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * لاگ پاسخ‌های پشتیبانی و شمارنده ایکون بالای پنل ادمین.
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(CustomerGroupSeeder::class);

    $this->customer = Customer::factory()->create();
    $this->admin = User::factory()->create();
    $this->admin->assignRole(Roles::SUPER_ADMIN);

    $this->open = fn (?Customer $customer = null): int => app(TicketDesk::class)
        ->open($customer ?? $this->customer, 'پرسش', 'سلام')->id;
});

it('logs who answered, closed and reopened, and from where', function (): void {
    $id = ($this->open)();

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/tickets/{$id}/messages", ['body' => 'بررسی می‌کنیم'])->assertCreated();
    $this->postJson("/api/v1/admin/tickets/{$id}/close")->assertOk();
    $this->postJson("/api/v1/admin/tickets/{$id}/reopen")->assertOk();

    $log = Activity::query()->where('log_name', 'ticket')->orderBy('id')->get();

    expect($log->pluck('event')->all())->toBe(['replied', 'closed', 'reopened'])
        ->and($log->pluck('causer_id')->unique()->all())->toBe([$this->admin->id])
        ->and($log[0]->properties['attributes']['via'])->toBe('site')
        ->and($log[0]->properties['attributes']['excerpt'])->toBe('بررسی می‌کنیم');
});

it('does not log the customers own messages or closing', function (): void {
    $id = ($this->open)();

    Sanctum::actingAs($this->customer->user);
    $this->postJson("/api/v1/account/tickets/{$id}/messages", ['body' => 'یک چیز دیگر'])->assertCreated();
    $this->postJson("/api/v1/account/tickets/{$id}/close")->assertOk();

    expect(Activity::query()->where('log_name', 'ticket')->count())->toBe(0);
});

it('counts unread tickets and drops them once opened', function (): void {
    $first = ($this->open)();
    ($this->open)(Customer::factory()->create());

    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/admin/tickets/summary')
        ->assertOk()
        ->assertJsonPath('data.unread', 2)
        ->assertJsonPath('data.awaiting_staff', 2);

    $this->getJson("/api/v1/admin/tickets/{$first}")->assertOk();

    $this->getJson('/api/v1/admin/tickets/summary')
        ->assertJsonPath('data.unread', 1)
        ->assertJsonPath('data.awaiting_staff', 2);
});

it('needs the tickets permission for the counter', function (): void {
    $nobody = User::factory()->create();
    $nobody->assignRole(Roles::SHIPPING_CLERK);
    Sanctum::actingAs($nobody);

    $this->getJson('/api/v1/admin/tickets/summary')->assertForbidden();
});

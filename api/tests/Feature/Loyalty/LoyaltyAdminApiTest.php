<?php

declare(strict_types=1);

use App\Domain\Identity\Roles;
use App\Domain\Loyalty\PointsType;
use App\Domain\Loyalty\RecordPoints;
use App\Models\Customer;
use App\Models\LoyaltyLevel;
use App\Models\PointsEntry;
use App\Models\User;
use Database\Seeders\LoyaltyLevelSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Laravel\Sanctum\Sanctum;

/**
 * مدیریت سطح و امتیاز از پنل ادمین، همراه بررسی دسترسی‌ها.
 *
 * @see docs/LOYALTY_PLAN.md
 */
beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->seed(LoyaltyLevelSeeder::class);

    $this->base = LoyaltyLevel::base();
    $this->customer = Customer::factory()->create();

    $this->asRole = function (string $role): User {
        $user = User::factory()->staff()->create();
        $user->assignRole($role);

        Sanctum::actingAs($user);

        return $user;
    };
});

// ─── دسترسی ────────────────────────────────────────────────────────

it('lets the sales manager do everything loyalty', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $this->getJson('/api/v1/admin/loyalty/levels')->assertOk();
    $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'نقره', 'min_points' => 100, 'cheque_limit_rial' => 1_000,
    ])->assertCreated();
    $this->postJson("/api/v1/admin/customers/{$this->customer->id}/points", [
        'points' => 5, 'reason' => 'دلیل',
    ])->assertCreated();
    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_locked' => true,
    ])->assertOk();
});

it('lets the accountant read but not change', function (): void {
    ($this->asRole)(Roles::ACCOUNTANT);

    $this->getJson('/api/v1/admin/loyalty/levels')->assertOk();
    $this->getJson("/api/v1/admin/customers/{$this->customer->id}/points")->assertOk();

    $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'x', 'min_points' => 100, 'cheque_limit_rial' => 1,
    ])->assertForbidden();
    $this->postJson("/api/v1/admin/customers/{$this->customer->id}/points", [
        'points' => 5, 'reason' => 'دلیل',
    ])->assertForbidden();
    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_locked' => true,
    ])->assertForbidden();
});

it('keeps a role without loyalty permissions out entirely', function (): void {
    ($this->asRole)(Roles::WAREHOUSE_KEEPER);

    $this->getJson('/api/v1/admin/loyalty/levels')->assertForbidden();
    $this->getJson("/api/v1/admin/customers/{$this->customer->id}/points")->assertForbidden();
});

it('rejects an anonymous caller', function (): void {
    $this->getJson('/api/v1/admin/loyalty/levels')->assertUnauthorized();
});

// ─── سطح‌ها ────────────────────────────────────────────────────────

it('lists levels ordered by points with customer counts', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    LoyaltyLevel::factory()->atPoints(100)->create(['name' => 'نقره']);

    $data = $this->getJson('/api/v1/admin/loyalty/levels')->assertOk()->json('data');

    expect(array_column($data, 'min_points'))->toBe([0, 100])
        ->and($data[0]['is_base'])->toBeTrue()
        ->and($data[0]['customers_count'])->toBe(1);
});

it('creates, updates and deletes a level', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $id = $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'نقره', 'min_points' => 100, 'cheque_limit_rial' => 50_000_000,
    ])->assertCreated()->json('data.id');

    $this->putJson("/api/v1/admin/loyalty/levels/{$id}", [
        'name' => 'نقره‌ای', 'min_points' => 150, 'cheque_limit_rial' => 60_000_000,
    ])->assertOk()->assertJsonPath('data.min_points', 150);

    $this->deleteJson("/api/v1/admin/loyalty/levels/{$id}")->assertNoContent();
    expect(LoyaltyLevel::query()->find($id))->toBeNull();
});

it('validates level fields', function (array $payload): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $this->postJson('/api/v1/admin/loyalty/levels', $payload)->assertUnprocessable();
})->with([
    'negative limit' => [['name' => 'a', 'min_points' => 10, 'cheque_limit_rial' => -1]],
    'negative points' => [['name' => 'a', 'min_points' => -1, 'cheque_limit_rial' => 0]],
    'no name' => [['min_points' => 10, 'cheque_limit_rial' => 0]],
]);

it('refuses two levels at the same points', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    LoyaltyLevel::factory()->atPoints(100)->create();

    $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'تکراری', 'min_points' => 100, 'cheque_limit_rial' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('min_points');
});

it('protects the base level from deletion', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    // مشتری‌ای در آن نباشد تا ثابت شود خودِ پایه بودن مانع است.
    Customer::query()->update(['level_id' => null]);

    $this->deleteJson("/api/v1/admin/loyalty/levels/{$this->base->id}")
        ->assertStatus(409);

    expect(LoyaltyLevel::query()->find($this->base->id))->not->toBeNull();
});

it('keeps the base level at zero points and refuses a second zero level', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $this->putJson("/api/v1/admin/loyalty/levels/{$this->base->id}", [
        'name' => 'پایه', 'min_points' => 10, 'cheque_limit_rial' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('min_points');

    $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'پایه دوم', 'min_points' => 0, 'cheque_limit_rial' => 0,
    ])->assertUnprocessable()->assertJsonValidationErrors('min_points');

    // نام و سقف سطح پایه قابل ویرایش است.
    $this->putJson("/api/v1/admin/loyalty/levels/{$this->base->id}", [
        'name' => 'شروع', 'min_points' => 0, 'cheque_limit_rial' => 0,
    ])->assertOk();
});

it('refuses to delete a level that still has customers', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $level = LoyaltyLevel::factory()->atPoints(100)->create();
    Customer::factory()->create(['level_id' => $level->id]);

    $this->deleteJson("/api/v1/admin/loyalty/levels/{$level->id}")->assertStatus(409);

    expect(LoyaltyLevel::query()->find($level->id))->not->toBeNull();
});

// ─── امتیاز مشتری ──────────────────────────────────────────────────

it('lists points entries with the balance and level', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $record = app(RecordPoints::class);
    $record($this->customer, 30, PointsType::Purchase, 'a');
    $record($this->customer, -10, PointsType::Return, 'b');

    $response = $this->getJson("/api/v1/admin/customers/{$this->customer->id}/points")->assertOk();

    expect($response->json('meta.balance'))->toBe(20)
        ->and($response->json('meta.level.is_base'))->toBeTrue()
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('data.0.points'))->toBe(-10);
});

it('adjusts points manually and audits who and why', function (): void {
    $admin = ($this->asRole)(Roles::SUPER_ADMIN);
    LoyaltyLevel::factory()->atPoints(100)->create(['name' => 'نقره']);

    $response = $this->postJson("/api/v1/admin/customers/{$this->customer->id}/points", [
        'points' => 150, 'reason' => 'هدیه وفاداری',
    ])->assertCreated();

    $entry = PointsEntry::query()->sole();

    expect($entry->type)->toBe(PointsType::Manual)
        ->and($entry->user_id)->toBe($admin->id)
        ->and($entry->reason)->toBe('هدیه وفاداری')
        ->and($response->json('data.balance'))->toBe(150)
        ->and($response->json('data.level.name'))->toBe('نقره');
});

it('rejects a manual adjustment without reason or with zero points', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $url = "/api/v1/admin/customers/{$this->customer->id}/points";

    $this->postJson($url, ['points' => 5])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $this->postJson($url, ['points' => 0, 'reason' => 'x'])->assertUnprocessable();
    $this->postJson($url, ['reason' => 'x'])->assertUnprocessable();

    expect(PointsEntry::query()->count())->toBe(0);
});

// ─── قفل، سطح دستی، override ───────────────────────────────────────

it('sets a manual level, which also locks the customer', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $gold = LoyaltyLevel::factory()->atPoints(500)->withChequeLimit(900)->create();

    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_id' => $gold->id,
    ])->assertOk()->assertJsonPath('data.level_locked', true)
        ->assertJsonPath('data.effective_cheque_limit_rial', 900);

    // امتیاز بعدی سطح دستی را برنمی‌دارد.
    app(RecordPoints::class)($this->customer, 5, PointsType::Purchase, 'a');
    expect($this->customer->fresh()->level_id)->toBe($gold->id);
});

it('recomputes the level when the lock is lifted', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $gold = LoyaltyLevel::factory()->atPoints(500)->create();
    $this->customer->forceFill(['level_id' => $gold->id, 'level_locked' => true])->saveQuietly();

    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_locked' => false,
    ])->assertOk()->assertJsonPath('data.level.is_base', true);

    expect($this->customer->fresh()->level_id)->toBe($this->base->id);
});

it('sets and clears the cheque limit override', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);
    $url = "/api/v1/admin/customers/{$this->customer->id}/loyalty";

    $this->putJson($url, ['cheque_limit_override_rial' => 0])
        ->assertOk()->assertJsonPath('data.effective_cheque_limit_rial', 0);
    expect($this->customer->fresh()->cheque_limit_override_rial)->toBe(0);

    $this->putJson($url, ['cheque_limit_override_rial' => 7_000_000])
        ->assertOk()->assertJsonPath('data.effective_cheque_limit_rial', 7_000_000);

    $this->putJson($url, ['cheque_limit_override_rial' => null])->assertOk();
    expect($this->customer->fresh()->cheque_limit_override_rial)->toBeNull();

    $this->putJson($url, ['cheque_limit_override_rial' => -1])->assertUnprocessable();
});

// ─── تنظیمات ───────────────────────────────────────────────────────

it('exposes and validates the loyalty settings', function (): void {
    ($this->asRole)(Roles::SUPER_ADMIN);

    $settings = $this->getJson('/api/v1/admin/settings')->json('data.settings');
    expect($settings)->toHaveKeys(['loyalty.points_per_million_rial', 'loyalty.penalty_points_per_day']);

    $saved = $this->putJson('/api/v1/admin/settings', [
        'settings' => ['loyalty.points_per_million_rial' => '25'],
    ])->assertOk()->json('data.settings');
    expect($saved['loyalty.points_per_million_rial'])->toBe(25);

    foreach ([-1, 'abc', 1.5, 99_999_999] as $bad) {
        $this->putJson('/api/v1/admin/settings', [
            'settings' => ['loyalty.penalty_points_per_day' => $bad],
        ])->assertUnprocessable();
    }
});

it('unlocks a customer even when the form re-sends the current level', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $silver = LoyaltyLevel::factory()->create(['min_points' => 100]);
    $this->customer->forceFill(['level_id' => $silver->id, 'level_locked' => true])->saveQuietly();

    // همان بدنه‌ای که فرم می‌فرستد: سطح فعلی + قفل برداشته‌شده.
    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_id' => $silver->id,
        'level_locked' => false,
        'cheque_limit_override_rial' => null,
    ])->assertOk()->assertJsonPath('data.level_locked', false);

    expect($this->customer->fresh()->level_locked)->toBeFalse();
});

it('locks the customer when a different level is picked without an explicit lock flag', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $silver = LoyaltyLevel::factory()->create(['min_points' => 100]);

    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_id' => $silver->id,
    ])->assertOk()->assertJsonPath('data.level_locked', true);

    expect($this->customer->fresh()->level_id)->toBe($silver->id);
});

it('keeps an explicitly locked manual level', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $silver = LoyaltyLevel::factory()->create(['min_points' => 100]);

    $this->putJson("/api/v1/admin/customers/{$this->customer->id}/loyalty", [
        'level_id' => $silver->id,
        'level_locked' => true,
    ])->assertOk();

    expect($this->customer->fresh()->level_id)->toBe($silver->id)
        ->and($this->customer->fresh()->level_locked)->toBeTrue();
});

// ─── محاسبه‌ی دوباره بعد از تعریف یا ویرایش سطح ───────────────────────

it('moves customers into a newly defined level that their points already reach', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $rich = Customer::factory()->create();
    $locked = Customer::factory()->create(['level_locked' => true]);
    $poor = Customer::factory()->create();

    $record = app(RecordPoints::class);
    $record($rich, 150, PointsType::Purchase, 'rich');
    $record($locked, 150, PointsType::Purchase, 'locked');
    $record($poor, 20, PointsType::Purchase, 'poor');

    $id = $this->postJson('/api/v1/admin/loyalty/levels', [
        'name' => 'نقره',
        'min_points' => 100,
        'cheque_limit_rial' => 50_000_000,
    ])->assertCreated()->json('data.id');

    expect($rich->fresh()->level_id)->toBe($id)
        ->and($locked->fresh()->level_id)->toBe($this->base->id)
        ->and($poor->fresh()->level_id)->toBe($this->base->id);
});

it('re-places customers when a level threshold is edited', function (): void {
    ($this->asRole)(Roles::SALES_MANAGER);

    $silver = LoyaltyLevel::factory()->create(['name' => 'نقره', 'min_points' => 100]);
    $customer = Customer::factory()->create();
    app(RecordPoints::class)($customer, 150, PointsType::Purchase, 'k');
    expect($customer->fresh()->level_id)->toBe($silver->id);

    $this->putJson("/api/v1/admin/loyalty/levels/{$silver->id}", [
        'name' => 'نقره',
        'min_points' => 300,
        'cheque_limit_rial' => 50_000_000,
    ])->assertOk();

    expect($customer->fresh()->level_id)->toBe($this->base->id);
});

<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\ErrorCode;

it('reports healthy when the database and cache answer', function (): void {
    $response = $this->getJson('/api/v1/health');

    $response->assertOk()
        ->assertJsonPath('data.status', 'ok')
        ->assertJsonMissingPath('data.checks')
        ->assertJsonMissingPath('data.version')
        ->assertJsonMissingPath('data.environment');
});

it('shows dependency details only to signed-in staff', function (): void {
    $this->actingAs(User::factory()->staff()->create(), 'sanctum');

    $this->getJson('/api/v1/health')->assertOk()
        ->assertJsonPath('data.checks.database.ok', true)
        ->assertJsonPath('data.checks.redis.ok', true)
        ->assertJsonStructure([
            'data' => ['status', 'app', 'environment', 'version', 'time', 'checks'],
        ]);
});

it('answers every route group without leaking HTML', function (string $path): void {
    // هر آدرس ناموجود زیر /api باید JSON برگرداند، نه صفحه خطای HTML.
    $response = $this->getJson($path);

    expect($response)->toBeApiError(ErrorCode::NOT_FOUND, 404);
})->with([
    '/api/v1/shop/does-not-exist',
    '/api/v1/admin/does-not-exist',
    '/api/v1/partner/does-not-exist',
]);

it('rejects an unauthenticated request to a protected group', function (): void {
    // مسیر محافظت‌شده باید 401 با کد ثابت بدهد، نه ریدایرکت به صفحه ورود.
    $this->app['router']->middleware(['api', 'auth:sanctum'])
        ->get('/api/v1/account/_probe', fn () => response()->json(['data' => true]));

    $response = $this->getJson('/api/v1/account/_probe');

    expect($response)->toBeApiError(ErrorCode::UNAUTHENTICATED, 401);
});

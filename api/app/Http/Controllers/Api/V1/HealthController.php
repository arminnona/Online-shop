<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\UserType;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * سلامت سرویس. هم برای healthcheck داکر و هم برای دیدن اینکه کدام
 * وابستگی بالا نیامده است.
 */
class HealthController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $checks = [
            'database' => $this->check(static function (): void {
                DB::connection()->getPdo();
                DB::select('select 1');
            }),
            'redis' => $this->check(static function (): void {
                Redis::connection()->command('ping');
            }),
        ];

        $healthy = ! in_array(false, array_column($checks, 'ok'), true);

        // بی‌نام: فقط وضعیت. نسخه، محیط و جزئیات وابستگی‌ها به کار
        // مهاجم می‌آید، پس فقط برای کارمند وارد‌شده است.
        $user = $request->user('sanctum');
        $detailed = $user !== null && $user->type === UserType::Staff;

        $data = ! $detailed ? ['status' => $healthy ? 'ok' : 'degraded'] : [
            'status' => $healthy ? 'ok' : 'degraded',
            'app' => config('app.name'),
            'environment' => config('app.env'),
            'version' => config('app.version'),
            'time' => now()->toIso8601String(),
            'checks' => $checks,
        ];

        if (! $healthy) {
            return ApiResponse::error(
                ErrorCode::SERVICE_UNAVAILABLE,
                'یکی از سرویس‌های وابسته در دسترس نیست.',
                503,
                meta: $data,
            );
        }

        return ApiResponse::ok($data);
    }

    /**
     * @param  callable(): void  $probe
     * @return array{ok: bool, latency_ms: float, error?: string}
     */
    private function check(callable $probe): array
    {
        $startedAt = microtime(true);

        try {
            $probe();

            return [
                'ok' => true,
                'latency_ms' => $this->elapsed($startedAt),
            ];
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'latency_ms' => $this->elapsed($startedAt),
                // جزئیات خطا فقط در حالت اشکال‌زدایی
                'error' => config('app.debug') ? $e->getMessage() : 'unavailable',
            ];
        }
    }

    private function elapsed(float $startedAt): float
    {
        return round((microtime(true) - $startedAt) * 1000, 2);
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;

/**
 * قالب یکسان پاسخ‌های API.
 *
 * موفق: { "data": ..., "meta": {...} }
 * خطا:  { "message": "...", "errors": {...}, "code": "..." }
 *
 * همه مبالغ در پاسخ‌ها ریال و عدد صحیح هستند. تبدیل به تومان و
 * جداکننده هزارگان فقط در فرانت انجام می‌شود.
 *
 * @see docs/ARCHITECTURE.md بخش ۵
 */
final class ApiResponse
{
    /**
     * @param  mixed  $data
     * @param  array<string, mixed>  $meta
     */
    public static function ok($data = null, array $meta = [], int $status = 200): JsonResponse
    {
        $payload = ['data' => $data];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return new JsonResponse($payload, $status);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function created(mixed $data = null, array $meta = []): JsonResponse
    {
        return self::ok($data, $meta, 201);
    }

    public static function noContent(): JsonResponse
    {
        return new JsonResponse(null, 204);
    }

    /**
     * صفحه‌بندی را به data + meta تبدیل می‌کند.
     *
     * @param  LengthAwarePaginator<int, mixed>  $paginator
     * @param  array<string, mixed>  $meta
     */
    public static function paginated(LengthAwarePaginator $paginator, array $meta = []): JsonResponse
    {
        return self::ok($paginator->items(), array_merge([
            'page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
        ], $meta));
    }

    /**
     * @param  array<string, array<int, string>>  $errors
     * @param  array<string, mixed>  $meta
     */
    public static function error(
        string $code,
        string $message,
        int $status = 422,
        array $errors = [],
        array $meta = [],
    ): JsonResponse {
        $payload = ['message' => $message, 'code' => $code];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return new JsonResponse($payload, $status);
    }

    /**
     * سازگاری با JsonResource و ResourceCollection.
     */
    public static function resource(JsonResource|ResourceCollection $resource, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $resource], $status);
    }
}

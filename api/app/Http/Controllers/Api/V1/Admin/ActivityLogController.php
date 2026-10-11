<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * لاگ تغییرات — SPEC بخش ۱۷.
 *
 * برای تغییر قیمت، موجودی، مالکیت، مرحله سفارش، پرداخت، اعتبار، نقش‌ها
 * و تنظیمات، مقدار قبل و بعد، کاربر، زمان و IP ثبت می‌شود — همه با
 * `LogsActivity` روی خود مدل‌ها؛ این کنترلر فقط می‌خواند.
 */
class ActivityLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Activity::query()->with('causer')->latest('id');

        if ($request->filled('log_name')) {
            $query->where('log_name', $request->string('log_name')->toString());
        }

        if ($request->filled('causer_id')) {
            $query->where('causer_id', $request->integer('causer_id'))
                ->where('causer_type', (new User)->getMorphClass());
        }

        if ($request->filled('subject_type')) {
            $query->where('subject_type', $request->string('subject_type')->toString());
        }

        $activities = $query->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $activities->setCollection(
                $activities->getCollection()->map(fn (Activity $activity): array => [
                    'id' => $activity->id,
                    'created_at' => $activity->created_at?->toIso8601String(),
                    'log_name' => $activity->log_name,
                    'description' => $activity->description,
                    'event' => $activity->event,
                    'subject_type' => $this->shortType($activity->subject_type),
                    'subject_id' => $activity->subject_id,
                    'causer_name' => $activity->causer?->displayName(),
                    'request_ip' => $activity->request_ip,
                    'before' => $activity->properties['old'] ?? null,
                    'after' => $activity->properties['attributes'] ?? null,
                ]),
            ),
            ['log_names' => $this->logNames()],
        );
    }

    private function shortType(?string $type): ?string
    {
        if ($type === null) {
            return null;
        }

        $parts = explode('\\', $type);

        return end($parts);
    }

    /** @return list<string> */
    private function logNames(): array
    {
        return Activity::query()
            ->whereNotNull('log_name')
            ->distinct()
            ->orderBy('log_name')
            ->pluck('log_name')
            ->all();
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ledger\OwnerBalance;
use App\Domain\Ledger\RecordSettlement;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Models\Settlement;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * شرکا و تسویه‌ها — SPEC بخش ۱۸.
 *
 * مانده هر شریک ذخیره نمی‌شود، `OwnerBalance` همیشه از روی
 * `order_line_owner_shares` و `settlements` حساب می‌کند.
 */
class SettlementController extends Controller
{
    public function __construct(private readonly RecordSettlement $recordSettlement) {}

    /** فهرست شرکا با مانده طلب هرکدام. */
    public function index(): JsonResponse
    {
        $owners = Owner::query()->orderBy('sort')->orderBy('id')->get();
        $balances = OwnerBalance::all();

        return ApiResponse::ok(
            $owners->map(function (Owner $owner) use ($balances): array {
                $balance = $balances[$owner->id] ?? ['earned_rial' => 0, 'settled_rial' => 0, 'balance_rial' => 0];

                return [
                    'owner_id' => $owner->id,
                    'owner_name' => $owner->name,
                    'type' => $owner->type->value,
                    'is_active' => $owner->is_active,
                    ...$balance,
                ];
            })->all(),
        );
    }

    /** تاریخچه تسویه‌های یک شریک، جدیدترین اول. */
    public function show(Owner $owner): JsonResponse
    {
        $settlements = Settlement::query()
            ->where('owner_id', $owner->id)
            ->orderByDesc('id')
            ->get();

        return ApiResponse::ok([
            'owner' => ['id' => $owner->id, 'name' => $owner->name],
            'balance' => OwnerBalance::of($owner->id),
            'settlements' => $settlements->map(fn (Settlement $settlement): array => [
                'id' => $settlement->id,
                'created_at' => $settlement->created_at->toIso8601String(),
                'amount_rial' => $settlement->amount_rial,
                'method' => $settlement->method,
                'reference' => $settlement->reference,
                'reason' => $settlement->reason,
            ])->all(),
        ]);
    }

    /**
     * ثبت تسویه — مبلغ مثبتِ پرداخت به شریک، تا سقف مانده طلبش.
     *
     * هدر `Idempotency-Key` (یا فیلد `idempotency_key`) اختیاری است: با
     * همان کلید، ثبت دوباره تسویه تازه نمی‌سازد و همان قبلی را (با
     * وضعیت ۲۰۰) برمی‌گرداند.
     */
    public function store(Request $request, Owner $owner): JsonResponse
    {
        $validated = $request->validate([
            'amount_rial' => ['required', 'integer', 'min:1'],
            'method' => ['nullable', 'string', 'max:32'],
            'reference' => ['nullable', 'string', 'max:190'],
            'reason' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'amount_rial.required' => 'مبلغ تسویه را وارد کنید.',
            'amount_rial.min' => 'مبلغ تسویه باید بیشتر از صفر باشد.',
        ]);

        $key = $request->header('Idempotency-Key') ?? ($validated['idempotency_key'] ?? null);

        if (is_string($key) && mb_strlen($key) > 64) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'کلید یکتا حداکثر ۶۴ نویسه است.',
            );
        }

        $settlement = ($this->recordSettlement)(
            owner: $owner,
            amountRial: (int) $validated['amount_rial'],
            method: $validated['method'] ?? null,
            reference: $validated['reference'] ?? null,
            reason: $validated['reason'] ?? null,
            userId: $request->user()?->id,
            idempotencyKey: is_string($key) ? $key : null,
        );

        $payload = [
            'settlement_id' => $settlement->id,
            'balance' => OwnerBalance::of($owner->id),
        ];

        return $settlement->wasRecentlyCreated
            ? ApiResponse::created($payload)
            : ApiResponse::ok($payload);
    }
}

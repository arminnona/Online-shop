<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\GrantManualCredit;
use App\Http\Controllers\Controller;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Support\ApiResponse;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * اعتبار دستی در پنل ادمین.
 *
 * **مشتری با جستجو انتخاب می‌شود، نه از یک فهرست بلند.** پنل مستقل
 * «مشتری‌ها و گروه‌ها» هنوز ساخته نشده؛ این جستجوی کوچک فقط همین یک
 * فرم را سرپا نگه می‌دارد و قرار نیست جایگزین آن پنل شود.
 *
 * هزینه هر اعتبار دستی بین شرکای اصلی فعال تقسیم می‌شود
 * (`GrantManualCredit`)؛ همین‌جا هم برگردانده می‌شود تا ادمین همان لحظه
 * ببیند این تصمیم چقدر و روی کدام شرکا اثر گذاشت.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — docs/SPEC.md بخش ۱۵
 */
class CreditController extends Controller
{
    public function __construct(private readonly GrantManualCredit $grant) {}

    /**
     * جستجوی مشتری برای فرم اعتبار دستی.
     *
     * کمتر از دو حرف جستجو نمی‌شود — همان قاعده انتخاب کالا.
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $term = $request->string('q')->toString();

        if (mb_strlen(trim($term)) < 2) {
            return ApiResponse::ok(['customers' => []]);
        }

        $customers = Customer::query()
            ->with(['user', 'group'])
            ->whereHas('user', fn ($query) => $query
                ->where('name', 'ilike', "%{$term}%")
                ->orWhere('mobile', 'ilike', "%{$term}%"))
            ->limit(10)
            ->get();

        return ApiResponse::ok([
            'customers' => $customers->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->user->name,
                'mobile' => $customer->user->mobile,
                'group_name' => $customer->group->name,
                'available_rial' => (int) $customer->creditEntries()
                    ->where('status', 'available')
                    ->sum('amount_rial'),
            ])->all(),
        ]);
    }

    /** فهرست اعتبارهای دستی ثبت‌شده، تازه‌ترین اول. */
    public function index(Request $request): JsonResponse
    {
        $entries = CreditEntry::query()
            ->with(['customer.user'])
            ->where('source', 'manual')
            ->orderByDesc('id')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $entries->setCollection(
                $entries->getCollection()->map(fn (CreditEntry $entry): array => [
                    'id' => $entry->id,
                    'customer_id' => $entry->customer_id,
                    'customer_name' => $entry->customer->user->name,
                    'amount_rial' => $entry->amount_rial,
                    'reason' => $entry->reason,
                    'expires_at' => $entry->expires_at?->toIso8601String(),
                    'created_at' => $entry->created_at->toIso8601String(),
                ]),
            ),
        );
    }

    public function grant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'amount_rial' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'reason' => ['required', 'string', 'max:500'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ], [
            'customer_id.required' => 'مشتری را انتخاب کنید.',
            'amount_rial.required' => 'مبلغ اعتبار را وارد کنید.',
            'amount_rial.min' => 'مبلغ اعتبار باید بیشتر از صفر باشد.',
            'reason.required' => 'دلیل اعتبار دستی را بنویسید.',
            'expires_at.after' => 'تاریخ انقضا باید در آینده باشد.',
        ]);

        $customer = Customer::query()->findOrFail($data['customer_id']);

        $result = ($this->grant)(
            customer: $customer,
            amountRial: (int) $data['amount_rial'],
            reason: $data['reason'],
            expiresAt: isset($data['expires_at']) ? new DateTimeImmutable($data['expires_at']) : null,
            userId: $request->user()?->id,
        );

        return ApiResponse::created([
            'entry' => [
                'id' => $result['entry']->id,
                'amount_rial' => $result['entry']->amount_rial,
            ],
            // تقسیم هزینه بین شرکا، همان لحظه — تا ادمین اثر تصمیمش را ببیند.
            'charges' => collect($result['charges'])->map(fn ($charge): array => [
                'owner_id' => $charge->owner_id,
                'amount_rial' => $charge->amount_rial,
            ])->all(),
        ]);
    }
}

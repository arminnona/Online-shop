<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Excel\SpreadsheetIO;
use App\Domain\Identity\Mobile;
use App\Domain\Identity\Permissions;
use App\Domain\Identity\SessionRevoker;
use App\Domain\Ordering\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\JalaliDateRange;
use App\Support\Like;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Morilog\Jalali\Jalalian;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مشتری‌ها — SPEC بخش ۲ و ۱۸.
 *
 * هر مشتری دقیقاً یک حساب کاربری (`User`) دارد؛ این کنترلر پروفایل
 * خرید (`Customer`) و نام/موبایل/رمز حسابش را مدیریت می‌کند.
 */
class CustomerController extends Controller
{
    /** ستون‌های مجاز مرتب‌سازی → عبارت SQL. */
    private const SORTS = [
        'name' => 'u.name',
        'total_purchase' => 'total_purchase_rial',
        'orders_count' => 'orders_count',
        'last_order' => 'last_order_at',
        'created_at' => 'customers.created_at',
    ];

    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->with(['user', 'group']);

        $sort = (string) $request->query('sort', 'created_at');
        $dir = strtolower((string) $request->query('dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        if (isset(self::SORTS[$sort])) {
            $query->orderByRaw(self::SORTS[$sort].' '.$dir.' NULLS LAST');
        }

        $customers = $query->orderByDesc('customers.id')->paginate($this->perPage($request, 20, 100));

        return ApiResponse::paginated(
            $customers->setCollection(
                $customers->getCollection()->map(fn (Customer $customer): array => $this->rowPayload($customer)),
            ),
            ['summary' => $this->summary()],
        );
    }

    /** خروجی اکسل همان فهرست فیلترشده (پیمایش تکه‌تکه، نه یک‌جا). */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->with(['user', 'group'])->orderByDesc('customers.id');

        $rows = (function () use ($query): Generator {
            foreach ($query->lazy(500) as $customer) {
                /** @var Customer $customer */
                yield [
                    SpreadsheetIO::safeText((string) $customer->user->name),
                    (string) $customer->user->mobile,
                    $customer->group->name,
                    $customer->credit_rate_bp / 100,
                    (int) ($customer->getAttributes()['orders_count'] ?? 0),
                    (int) ($customer->getAttributes()['total_purchase_rial'] ?? 0),
                    (int) ($customer->getAttributes()['outstanding_rial'] ?? 0),
                    $this->jalali($customer->getAttributes()['last_order_at'] ?? null),
                    $this->jalali($customer->created_at),
                    $customer->user->is_active ? 'فعال' : 'غیرفعال',
                ];
            }
        })();

        return SpreadsheetIO::download('customers.xlsx', [
            'نام', 'موبایل', 'گروه', 'درصد اعتبار', 'تعداد سفارش',
            'مجموع خرید (ریال)', 'بدهی (ریال)', 'آخرین سفارش', 'تاریخ عضویت', 'وضعیت',
        ], $rows);
    }

    private function jalali(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        return Jalalian::fromCarbon(
            Carbon::parse($value)->setTimezone((string) config('shop.timezone')),
        )->format('Y/m/d');
    }

    /** زیرپرس‌وجوی گروه‌بندی‌شده سفارش‌های غیرلغوشده — یک بار برای کل فهرست. */
    private function ordersAggregate(): \Illuminate\Database\Query\Builder
    {
        return DB::table('orders')
            ->where('stage', '!=', 'cancelled')
            ->groupBy('customer_id')
            ->selectRaw('customer_id, COUNT(*) AS orders_count, SUM(total_rial) AS total_purchase_rial,
                MAX(COALESCE(placed_at, created_at)) AS last_order_at,
                SUM(GREATEST(total_rial - paid_rial, 0)) AS outstanding_rial');
    }

    /** @return Builder<Customer> */
    private function filtered(Request $request): Builder
    {
        $query = Customer::query()
            ->join('users AS u', 'u.id', '=', 'customers.user_id')
            ->leftJoinSub($this->ordersAggregate(), 'agg', 'agg.customer_id', '=', 'customers.id')
            ->select('customers.*')
            ->selectRaw('COALESCE(agg.orders_count, 0) AS orders_count')
            ->selectRaw('COALESCE(agg.total_purchase_rial, 0) AS total_purchase_rial')
            ->selectRaw('COALESCE(agg.outstanding_rial, 0) AS outstanding_rial')
            ->selectRaw('agg.last_order_at AS last_order_at');

        if ($request->filled('q')) {
            $term = $request->string('q')->toString();

            $query->where(fn ($inner) => $inner
                ->where('u.name', 'ilike', Like::contains($term))
                ->orWhere('u.mobile', 'ilike', Like::contains(Digits::toLatin($term))));
        }

        if ($request->filled('group_id')) {
            $query->where('customers.group_id', $request->integer('group_id'));
        }

        if ($request->filled('is_active')) {
            $query->where('u.is_active', $request->boolean('is_active'));
        }

        $hasOrders = $request->query('has_orders');

        if ($hasOrders === 'yes' || $hasOrders === '1') {
            $query->whereRaw('COALESCE(agg.orders_count, 0) > 0');
        } elseif ($hasOrders === 'no' || $hasOrders === '0') {
            $query->whereRaw('COALESCE(agg.orders_count, 0) = 0');
        }

        if ($request->filled('min_total')) {
            $query->whereRaw('COALESCE(agg.total_purchase_rial, 0) >= ?', [$this->toRial($request->query('min_total'))]);
        }

        if ($request->filled('max_total')) {
            $query->whereRaw('COALESCE(agg.total_purchase_rial, 0) <= ?', [$this->toRial($request->query('max_total'))]);
        }

        if ($request->filled('registered_from') || $request->filled('registered_to')) {
            $range = JalaliDateRange::fromRequest(
                $request->filled('registered_from') ? $request->string('registered_from')->toString() : null,
                $request->filled('registered_to') ? $request->string('registered_to')->toString() : null,
            );

            if ($range->from !== null) {
                $query->where('customers.created_at', '>=', $range->from);
            }

            if ($range->to !== null) {
                $query->where('customers.created_at', '<', $range->to);
            }
        }

        if ($request->filled('credit_rate_min')) {
            $query->where(
                'customers.credit_rate_bp',
                '>=',
                (int) round(((float) Digits::toLatin((string) $request->query('credit_rate_min'))) * 100),
            );
        }

        if ($request->boolean('has_debt')) {
            $query->whereRaw('COALESCE(agg.outstanding_rial, 0) > 0');
        }

        return $query;
    }

    private function toRial(mixed $toman): int
    {
        return (int) round(((float) Digits::toLatin((string) $toman)) * 10);
    }

    /** @return array<string, int> */
    private function summary(): array
    {
        $row = DB::table('customers AS c')
            ->join('users AS u', 'u.id', '=', 'c.user_id')
            ->leftJoinSub($this->ordersAggregate(), 'agg', 'agg.customer_id', '=', 'c.id')
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('COUNT(*) FILTER (WHERE u.is_active) AS active')
            ->selectRaw('COUNT(*) FILTER (WHERE c.created_at >= ?) AS new_30d', [now()->subDays(30)])
            ->selectRaw('COALESCE(SUM(agg.total_purchase_rial), 0) AS total_purchase_rial')
            ->selectRaw('COUNT(*) FILTER (WHERE COALESCE(agg.outstanding_rial, 0) > 0) AS debtors')
            ->first();

        return [
            'total' => (int) $row->total,
            'active' => (int) $row->active,
            'new_30d' => (int) $row->new_30d,
            'total_purchase_rial' => (int) $row->total_purchase_rial,
            'debtors' => (int) $row->debtors,
        ];
    }

    public function show(Request $request, Customer $customer): JsonResponse
    {
        $customer->load(['user', 'group', 'addresses']);

        $creditBalance = (int) $customer->creditEntries()
            ->whereIn('status', [CreditStatus::Available, CreditStatus::Pending])
            ->sum('amount_rial');

        $orders = $customer->orders()->limit(10)->get();

        $totals = $this->ordersAggregate()->where('customer_id', $customer->id)->first();

        $activity = [];

        if ($request->user()?->can(Permissions::ACTIVITY_LOG_VIEW)) {
            $activity = Activity::query()->with('causer')
                ->where(fn ($q) => $q
                    ->where(fn ($w) => $w->where('subject_type', $customer->getMorphClass())->where('subject_id', $customer->id))
                    ->orWhere(fn ($w) => $w->where('subject_type', $customer->user->getMorphClass())->where('subject_id', $customer->user_id)))
                ->latest('id')->limit(15)->get()
                ->map(fn (Activity $a): array => [
                    'id' => $a->id,
                    'event' => $a->event,
                    'description' => $a->description,
                    'causer_name' => $a->causer?->displayName(),
                    'created_at' => $a->created_at?->toIso8601String(),
                ])->all();
        }

        return ApiResponse::ok([
            'customer' => [
                ...$this->rowPayload($customer),
                'invoice_name' => $customer->invoice_name,
                'national_id' => $customer->national_id,
                'economic_code' => $customer->economic_code,
                'note' => $customer->note,
                'has_password' => $customer->user->canLoginWithPassword(),
                'credit_balance_rial' => $creditBalance,
                'orders_count' => (int) ($totals->orders_count ?? 0),
                'total_purchase_rial' => (int) ($totals->total_purchase_rial ?? 0),
                'outstanding_rial' => (int) ($totals->outstanding_rial ?? 0),
                'last_order_at' => ($totals->last_order_at ?? null) !== null
                    ? CarbonImmutable::parse($totals->last_order_at)->toIso8601String()
                    : null,
                'addresses' => $customer->addresses->map(fn ($address): array => [
                    'id' => $address->id,
                    'province' => $address->province,
                    'city' => $address->city,
                    'address' => $address->address,
                    'is_default' => $address->is_default,
                ])->all(),
            ],
            'recent_orders' => $orders->map(fn ($order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'stage' => $order->stage->value,
                'stage_label' => $order->stage->label(),
                'total_rial' => $order->total_rial,
                'placed_at' => $order->placed_at?->toIso8601String(),
            ])->all(),
            'activity' => $activity,
        ]);
    }

    public function update(Request $request, Customer $customer): JsonResponse
    {
        if ($request->has('mobile') && is_string($request->input('mobile'))) {
            $normalized = Mobile::normalize($request->input('mobile'));

            if ($normalized === null) {
                throw ValidationException::withMessages(['mobile' => ['شماره موبایل درست نیست.']]);
            }

            $request->merge(['mobile' => $normalized]);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'mobile' => ['sometimes', 'string', 'max:20', Rule::unique('users', 'mobile')->ignore($customer->user_id)],
            'group_id' => ['nullable', 'integer', 'exists:customer_groups,id'],
            'credit_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'invoice_name' => ['sometimes', 'nullable', 'string', 'max:190'],
            'national_id' => ['sometimes', 'nullable', 'string', 'max:20'],
            'economic_code' => ['sometimes', 'nullable', 'string', 'max:20'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'mobile.unique' => 'این شماره قبلاً ثبت شده است.',
        ]);

        $blank = function (string $key) use ($validated): ?string {
            $value = trim((string) ($validated[$key] ?? ''));

            return $value === '' ? null : $value;
        };

        $data = array_filter([
            'group_id' => $validated['group_id'] ?? null,
            'credit_rate_bp' => isset($validated['credit_rate_percent'])
                ? (int) round(((float) Digits::toLatin((string) $validated['credit_rate_percent'])) * 100)
                : null,
        ], fn (mixed $value): bool => $value !== null);

        // کلید حاضر با مقدار خالی یعنی «پاک کن».
        foreach (['invoice_name', 'national_id', 'economic_code', 'note'] as $key) {
            if (array_key_exists($key, $validated)) {
                $data[$key] = $blank($key);
            }
        }

        $customer->update($data);

        $userData = [];

        if (array_key_exists('name', $validated)) {
            $userData['name'] = $blank('name');
        }

        if (array_key_exists('mobile', $validated) && $validated['mobile'] !== $customer->user->mobile) {
            $userData['mobile'] = $validated['mobile'];
        }

        if ($userData !== []) {
            $customer->user->update($userData);
        }

        if (array_key_exists('is_active', $validated) && $validated['is_active'] !== null) {
            $wasActive = $customer->user->is_active;
            $customer->user->update(['is_active' => $validated['is_active']]);

            // غیرفعال‌شدن، نشست و توکن‌های باز را هم می‌بندد.
            if ($wasActive && ! $customer->user->is_active) {
                SessionRevoker::revoke($customer->user);

                activity('user')
                    ->causedBy($request->user())
                    ->performedOn($customer->user)
                    ->event('deactivated')
                    ->log('deactivated');
            }
        }

        return ApiResponse::ok(['customer' => $this->rowPayload($customer->fresh(['user', 'group']))]);
    }

    /** تعیین یا تغییر رمز مشتری توسط ادمین؛ نشست‌های قبلی بسته می‌شود. */
    public function setPassword(Request $request, Customer $customer): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'password.required' => 'رمز عبور را وارد کنید.',
            'password.min' => 'رمز عبور باید حداقل ۸ کاراکتر باشد.',
            'password.confirmed' => 'تکرار رمز عبور یکسان نیست.',
        ]);

        $customer->user->update(['password' => $validated['password']]);
        SessionRevoker::revoke($customer->user);

        // خود رمز هرگز لاگ نمی‌شود.
        activity('user')
            ->causedBy($request->user())
            ->performedOn($customer->user)
            ->event('password_changed')
            ->log('password_changed');

        return ApiResponse::ok(['has_password' => true]);
    }

    /** @return array<string, mixed> */
    private function rowPayload(Customer $customer): array
    {
        $lastOrderAt = $customer->getAttributes()['last_order_at'] ?? null;

        return [
            'id' => $customer->id,
            'name' => $customer->user->name,
            'mobile' => $customer->user->mobile,
            'is_active' => $customer->user->is_active,
            'group_id' => $customer->group_id,
            'group_name' => $customer->group->name,
            'credit_rate_bp' => $customer->credit_rate_bp,
            'created_at' => $customer->created_at?->toIso8601String(),
            'orders_count' => (int) ($customer->getAttributes()['orders_count'] ?? 0),
            'total_purchase_rial' => (int) ($customer->getAttributes()['total_purchase_rial'] ?? 0),
            'outstanding_rial' => (int) ($customer->getAttributes()['outstanding_rial'] ?? 0),
            'last_order_at' => $lastOrderAt !== null
                ? CarbonImmutable::parse($lastOrderAt)->toIso8601String()
                : null,
        ];
    }

    /** برای فرم تغییر گروه. */
    public function groupOptions(): JsonResponse
    {
        return ApiResponse::ok(
            CustomerGroup::query()->orderBy('sort')->orderBy('id')->get(['id', 'name'])->all(),
        );
    }
}

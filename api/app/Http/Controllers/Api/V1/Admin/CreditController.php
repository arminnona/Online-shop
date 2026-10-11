<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Ordering\CreditSource;
use App\Domain\Ordering\CreditStatus;
use App\Http\Controllers\Controller;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Support\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * اعتبار مشتری‌ها در پنل ادمین.
 *
 * اعتبار دستی حذف شد — تنها منبع اعتبار خرید است، که از ابتدا به یک
 * ردیف سفارش و یک مالک مشخص وصل است (ACCOUNTING §۶). این کنترلر فقط
 * **نمایش** می‌دهد: مانده و دفتر کامل هر مشتری، و یک اکشن گروهی برای
 * اعمال درصد اعتبار پیش‌فرض گروه روی همه اعضایش.
 *
 * @see docs/ACCOUNTING.md بخش ۶ — docs/SPEC.md بخش ۱۵
 */
class CreditController extends Controller
{
    /**
     * همه مشتری‌هایی که الان مانده قابل‌خرج دارند — تازه‌ترین انقضا اول،
     * تا ادمین یک‌نگاه ببیند چه کسی زودتر اعتبارش را از دست می‌دهد.
     *
     * «نزدیک‌ترین انقضا» از روی ردیف‌های **کسب‌شده و هنوز در دسترس** این
     * مشتری می‌آید، نه دفتر کامل — ردیف‌های بی‌انقضا و مصرف/انقضا در این
     * محاسبه شرکت نمی‌کنند.
     */
    public function index(Request $request): JsonResponse
    {
        $rows = DB::table('credit_entries AS ce')
            ->join('customers AS c', 'c.id', '=', 'ce.customer_id')
            ->join('users AS u', 'u.id', '=', 'c.user_id')
            ->join('customer_groups AS g', 'g.id', '=', 'c.group_id')
            ->where('ce.status', CreditStatus::Available->value)
            ->groupBy('c.id', 'u.name', 'u.mobile', 'g.name')
            ->havingRaw('SUM(ce.amount_rial) > 0')
            ->selectRaw("c.id AS customer_id, COALESCE(NULLIF(u.name, ''), u.mobile) AS name, u.mobile, g.name AS group_name")
            ->selectRaw('SUM(ce.amount_rial) AS available_rial')
            ->selectRaw(
                "MIN(ce.expires_at) FILTER (
                    WHERE ce.expires_at IS NOT NULL AND ce.source = '".CreditSource::Purchase->value."' AND ce.amount_rial > 0
                ) AS nearest_expiry_at",
            )
            // پستگرس اسم مستعار ستون خروجی را داخل یک عبارت ترکیبی در
            // ORDER BY نمی‌پذیرد؛ همان FILTER باید تکرار شود.
            ->orderByRaw(
                "MIN(ce.expires_at) FILTER (
                    WHERE ce.expires_at IS NOT NULL AND ce.source = '".CreditSource::Purchase->value."' AND ce.amount_rial > 0
                ) IS NULL",
            )
            ->orderByRaw(
                "MIN(ce.expires_at) FILTER (
                    WHERE ce.expires_at IS NOT NULL AND ce.source = '".CreditSource::Purchase->value."' AND ce.amount_rial > 0
                ) ASC",
            )
            ->orderByDesc('available_rial')
            ->paginate($this->perPage($request));

        return ApiResponse::paginated(
            $rows->setCollection(
                $rows->getCollection()->map(fn (object $row): array => [
                    'customer_id' => (int) $row->customer_id,
                    'name' => $row->name,
                    'mobile' => $row->mobile,
                    'group_name' => $row->group_name,
                    'available_rial' => (int) $row->available_rial,
                    'nearest_expiry_at' => $row->nearest_expiry_at === null
                        ? null
                        : Carbon::parse($row->nearest_expiry_at)->toIso8601String(),
                ]),
            ),
        );
    }

    /**
     * جستجوی مشتری — همان قاعده انتخاب کالا، کمتر از دو حرف جستجو نمی‌شود.
     *
     * `%` و `_` و `\` عبارت جستجو **حرفی** هستند، نه الگو: کاربری که `%`
     * تایپ می‌کند باید مشتری‌ای با `%` در نامش را بخواهد، نه همه را.
     */
    public function searchCustomers(Request $request): JsonResponse
    {
        $term = $request->string('q')->toString();

        if (mb_strlen(trim($term)) < 2) {
            return ApiResponse::ok(['customers' => []]);
        }

        $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        $customers = Customer::query()
            ->with(['user', 'group'])
            ->whereHas('user', fn ($query) => $query
                ->where('name', 'ilike', $pattern)
                ->orWhere('mobile', 'ilike', $pattern))
            ->limit(10)
            ->get();

        // مانده همه مشتری‌های یافت‌شده با **یک** کوئری گروه‌بندی‌شده،
        // نه یک جمع برای هر مشتری.
        $available = CreditEntry::query()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->where('status', CreditStatus::Available)
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(amount_rial) AS total')
            ->pluck('total', 'customer_id');

        return ApiResponse::ok([
            'customers' => $customers->map(fn (Customer $customer): array => [
                'id' => $customer->id,
                'name' => $customer->user->displayName(),
                'mobile' => $customer->user->mobile,
                'group_name' => $customer->group->name,
                'available_rial' => (int) ($available[$customer->id] ?? 0),
            ])->all(),
        ]);
    }

    /**
     * دفتر کامل اعتبار یک مشتری — از کدام خرید آمد، چقدر خرج/منقضی شد، چقدر مانده.
     *
     * فهرست ردیف‌ها **صفحه‌بندی** است (`page`, `per_page`، پیش‌فرض ۵۰)؛
     * مانده‌ها از جمع کل دفتر می‌آیند، نه از همان صفحه.
     */
    public function ledger(Request $request, Customer $customer): JsonResponse
    {
        $customer->load(['user', 'group']);

        // کوئری خام: `status` در مدل cast دارد و کلید pluck را به enum
        // تبدیل می‌کرد.
        $totals = DB::table('credit_entries')
            ->where('customer_id', $customer->id)
            ->whereIn('status', [CreditStatus::Pending->value, CreditStatus::Available->value])
            ->groupBy('status')
            ->selectRaw('status, SUM(amount_rial) AS total')
            ->pluck('total', 'status');

        $pending = (int) ($totals[CreditStatus::Pending->value] ?? 0);
        $available = (int) ($totals[CreditStatus::Available->value] ?? 0);

        $entries = $customer->creditEntries()
            ->with(['order:id,number'])
            ->paginate($this->perPage($request, 50, 200));

        return ApiResponse::ok([
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->user->displayName(),
                'mobile' => $customer->user->mobile,
                'group_name' => $customer->group->name,
                'credit_rate_bp' => $customer->credit_rate_bp,
            ],
            'balance' => [
                'pending_rial' => $pending,
                'available_rial' => $available,
            ],
            'entries' => $entries->getCollection()->map(fn ($entry): array => [
                'id' => $entry->id,
                'source' => $entry->source->value,
                'source_label' => $entry->source->label(),
                'status' => $entry->status->value,
                'status_label' => $entry->status->label(),
                'amount_rial' => $entry->amount_rial,
                'order_id' => $entry->order_id,
                'order_number' => $entry->order?->number,
                'reason' => $entry->reason,
                'expires_at' => $entry->expires_at?->toIso8601String(),
                'created_at' => $entry->created_at->toIso8601String(),
            ])->all(),
        ], [
            'page' => $entries->currentPage(),
            'per_page' => $entries->perPage(),
            'total' => $entries->total(),
            'last_page' => $entries->lastPage(),
        ]);
    }

    /**
     * درصد اعتبار پیش‌فرض گروه را روی همه اعضای فعلی‌اش می‌نشاند.
     *
     * فقط گذشته را صاف نمی‌کند، آینده را هم تضمین می‌کند: مشتری تازه‌ای
     * که به این گروه اضافه شود خودش `default_credit_rate_bp` را از
     * `CustomerGroupController` به ارث نمی‌برد (چون `credit_rate_bp`
     * ستون مستقل خود مشتری است)، پس این اکشن برای همگام نگه داشتن
     * اعضای فعلی لازم است، نه یک قاعده خودکار دائمی.
     */
    public function applyGroupDefault(CustomerGroup $group): JsonResponse
    {
        $updated = $group->customers()->update(['credit_rate_bp' => $group->default_credit_rate_bp]);

        return ApiResponse::ok(['updated' => $updated]);
    }
}

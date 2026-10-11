<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Account;

use App\Domain\Ordering\OrderStage;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Address;
use App\Models\CreditEntry;
use App\Models\Customer;
use App\Models\Order;
use App\Support\ApiResponse;
use App\Support\Digits;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * پنل مشتری: داشبورد، آدرس‌ها، پروفایل و کیف اعتبار.
 *
 * هیچ مسیری شناسه مشتری نمی‌گیرد. مشتری از نشست درمی‌آید و همه
 * پرسش‌ها با همان فیلتر می‌شوند، پس «سفارش دیگری را ببین» با عوض کردن
 * یک عدد در آدرس ممکن نیست.
 *
 * @see docs/SPEC.md بخش ۱۸
 */
class ProfileController extends Controller
{
    /**
     * داشبورد: چند عدد که مشتری اول از همه می‌خواهد بداند.
     *
     * سه عددش «منتظر پرداخت»، «معوق» و «اعتبار قابل استفاده» است، چون
     * هر سه کاری است که باید انجام شود؛ «تعداد کل سفارش‌ها» کاری
     * نمی‌خواهد و جایش در فهرست سفارش‌هاست.
     */
    public function dashboard(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        $orders = Order::query()->where('customer_id', $customer->id);

        return ApiResponse::ok([
            'summary' => [
                'awaiting_payment' => (clone $orders)
                    ->whereIn('stage', OrderStage::awaitingPaymentValues())
                    ->count(),

                // معوق مشتق است و ستون نیست؛ قاعده‌اش روی مدل سفارش است.
                'overdue' => (clone $orders)->overdue()->count(),

                'in_progress' => (clone $orders)
                    ->whereNotIn('stage', [
                        OrderStage::Closed->value,
                        OrderStage::Cancelled->value,
                    ])
                    ->count(),

                'credit_available_rial' => $this->creditBalance($customer),
                'credit_pending_rial' => $this->creditPending($customer),
            ],
        ]);
    }

    /**
     * کیف اعتبار: مانده و دفتر.
     *
     * مانده **جمع زده می‌شود و ذخیره نمی‌شود** (تصمیم ۴۸): ستون مانده
     * یعنی دو منبع حقیقت که روزی از هم فاصله می‌گیرند.
     *
     * اعتبار «در انتظار» جدا نشان داده می‌شود چون هنوز قابل استفاده
     * نیست — تا سفارش بسته نشود، باز نمی‌شود (ACCOUNTING بخش ۶).
     */
    public function credit(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        $entries = CreditEntry::query()
            ->where('customer_id', $customer->id)
            ->with('order:id,number')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return ApiResponse::ok([
            'available_rial' => $this->creditBalance($customer),
            'pending_rial' => $this->creditPending($customer),
            'rate_bp' => $customer->credit_rate_bp,

            'entries' => $entries->map(fn (CreditEntry $entry): array => [
                'id' => $entry->id,
                'amount_rial' => $entry->amount_rial,
                'status' => $entry->status->value,
                'status_label' => $entry->status->label(),
                'source' => $entry->source->value,
                'reason' => $entry->reason,
                'order_number' => $entry->order?->number,
                'expires_at' => $entry->expires_at?->toIso8601String(),
                'created_at' => $entry->created_at?->toIso8601String(),
            ])->all(),
        ]);
    }

    /* ─── آدرس‌ها ─────────────────────────────────────────────────── */

    public function addresses(Request $request): JsonResponse
    {
        return ApiResponse::ok(['addresses' => $this->addressList($this->customer($request))]);
    }

    public function storeAddress(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $data = $this->validateAddress($request);

        DB::transaction(function () use ($customer, $data): void {
            /*
             | ردیف **همیشه** غیرپیش‌فرض درج می‌شود و بعد ارتقا می‌یابد.
             |
             | ایندکس یکتای جزئی «یک پیش‌فرض برای هر مشتری» را تضمین
             | می‌کند، و درج مستقیم با `is_default = true` پیش از
             | برداشتن قبلی، همان ایندکس را نقض می‌کرد. تست همین را
             | گرفت.
             */
            $wantsDefault = $data['is_default'];
            $data['is_default'] = false;

            /** @var Address $address */
            $address = $customer->addresses()->create($data);

            // اولین آدرس خودش پیش‌فرض می‌شود؛ مشتری لازم نیست برای یک
            // آدرس هم انتخابش کند.
            if ($wantsDefault || $customer->addresses()->count() === 1) {
                $this->makeDefault($address);
            }
        });

        return ApiResponse::created(['addresses' => $this->addressList($customer->fresh())]);
    }

    public function updateAddress(Request $request, Address $address): JsonResponse
    {
        $customer = $this->customer($request);
        $this->assertOwned($address, $customer);

        $data = $this->validateAddress($request);

        DB::transaction(function () use ($address, $data): void {
            // به همان دلیل درج: پرچم پیش‌فرض جدا و پس از برداشتن قبلی
            // نوشته می‌شود.
            $wantsDefault = $data['is_default'];
            unset($data['is_default']);

            $address->update($data);

            if ($wantsDefault) {
                $this->makeDefault($address);
            }
        });

        return ApiResponse::ok(['addresses' => $this->addressList($customer)]);
    }

    /**
     * حذف آدرس.
     *
     * آدرس سفارش‌های گذشته **نسخه ثابت** است و در خود سفارش کپی شده، پس
     * پاک کردن این ردیف تاریخ را عوض نمی‌کند.
     */
    public function destroyAddress(Request $request, Address $address): JsonResponse
    {
        $customer = $this->customer($request);
        $this->assertOwned($address, $customer);

        $wasDefault = $address->is_default;

        $address->delete();

        if ($wasDefault) {
            // مشتری بی‌آدرسِ پیش‌فرض نماند، وگرنه صفحه پرداخت هر بار
            // باید انتخاب بخواهد.
            $next = $customer->addresses()->orderBy('id')->first();

            if ($next !== null) {
                $this->makeDefault($next);
            }
        }

        return ApiResponse::ok(['addresses' => $this->addressList($customer)]);
    }

    /* ─── پروفایل و اطلاعات فاکتور ────────────────────────────────── */

    public function profile(Request $request): JsonResponse
    {
        $customer = $this->customer($request);
        $customer->loadMissing(['user', 'group']);

        return ApiResponse::ok([
            'profile' => [
                'name' => $customer->user->name,
                'mobile' => $customer->user->mobile,
                'group_name' => $customer->group->name,

                // اطلاعات فاکتور: نامی که روی فاکتور رسمی می‌رود.
                'invoice_name' => $customer->invoice_name,
                'national_id' => $customer->national_id,
                'economic_code' => $customer->economic_code,
            ],
        ]);
    }

    /**
     * ویرایش پروفایل.
     *
     * گروه و نرخ اعتبار **اینجا نیستند**: مشتری نمی‌تواند گروه خودش را
     * عوض کند، وگرنه قیمت گروه بالاتر را به خودش می‌داد.
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $customer = $this->customer($request);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'invoice_name' => ['sometimes', 'nullable', 'string', 'max:160'],
            'national_id' => ['sometimes', 'nullable', 'string', 'max:20'],
            'economic_code' => ['sometimes', 'nullable', 'string', 'max:20'],
        ]);

        if (array_key_exists('name', $data)) {
            $customer->user->update(['name' => $data['name']]);
        }

        $customer->update(array_intersect_key($data, array_flip([
            'invoice_name', 'national_id', 'economic_code',
        ])));

        return $this->profile($request);
    }

    /* ─── کمکی ───────────────────────────────────────────────────── */

    /**
     * مانده اعتبار قابل استفاده.
     *
     * فقط ردیف‌های «قابل استفاده» شمرده می‌شوند: «در انتظار» هنوز باز
     * نشده و «برگشتی» و «منقضی» دیگر ارزشی ندارند.
     */
    private function creditBalance(Customer $customer): int
    {
        return (int) $customer->creditEntries()
            ->where('status', 'available')
            ->sum('amount_rial');
    }

    private function creditPending(Customer $customer): int
    {
        return (int) $customer->creditEntries()
            ->where('status', 'pending')
            ->sum('amount_rial');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function addressList(Customer $customer): array
    {
        return $customer->addresses()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get()
            ->map(fn (Address $address): array => [
                'id' => $address->id,
                'province' => $address->province,
                'city' => $address->city,
                'address' => $address->address,
                'postal_code' => $address->postal_code,
                'phone' => $address->phone,
                'is_default' => $address->is_default,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function validateAddress(Request $request): array
    {
        // ارقام فارسی پیش از اعتبارسنجی لاتین می‌شوند تا regex رقم کار کند.
        $request->merge(array_filter([
            'postal_code' => is_string($request->input('postal_code')) ? Digits::toLatin($request->input('postal_code')) : null,
        ], fn ($v) => $v !== null));

        $data = $request->validate([
            'province' => ['required', 'string', 'max:60'],
            'city' => ['required', 'string', 'max:60'],
            'address' => ['required', 'string', 'max:500'],
            'postal_code' => ['nullable', 'string', 'regex:/^\d{1,10}$/'],
            'phone' => ['nullable', 'string', 'max:15'],
            'is_default' => ['nullable', 'boolean'],
        ], [
            'postal_code.regex' => 'کد پستی فقط شامل رقم است و حداکثر ۱۰ رقم.',
        ]);

        if (isset($data['postal_code'])) {
            $data['postal_code'] = Digits::toLatin($data['postal_code']);
        }
        if (isset($data['phone'])) {
            $data['phone'] = Digits::toLatin($data['phone']);
        }

        $data['is_default'] = (bool) ($data['is_default'] ?? false);

        return $data;
    }

    /** یک آدرس پیش‌فرض و نه بیشتر. */
    private function makeDefault(Address $address): void
    {
        Address::query()
            ->where('customer_id', $address->customer_id)
            ->whereNot('id', $address->id)
            ->update(['is_default' => false]);

        $address->update(['is_default' => true]);
    }

    private function assertOwned(Address $address, Customer $customer): void
    {
        if ($address->customer_id !== $customer->id) {
            // «آدرس دیگری» باید «پیدا نشد» باشد و نه «اجازه نداری»:
            // دومی تأیید می‌کند که آن ردیف وجود دارد.
            throw new NotFoundHttpException('این آدرس پیدا نشد.');
        }
    }

    private function customer(Request $request): Customer
    {
        $customer = $request->user()?->customer;

        if ($customer === null) {
            throw ApiException::forbidden(
                'این بخش برای حساب مشتری است.',
                ErrorCode::FORBIDDEN,
            );
        }

        return $customer;
    }
}

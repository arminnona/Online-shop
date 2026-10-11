<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Catalog\PackageShares;
use App\Domain\Inventory\OwnerType;
use App\Domain\Inventory\ReserveStock;
use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Pricing\PaymentType;
use App\Exceptions\ApiException;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderAllocation;
use App\Models\OrderLine;
use App\Models\OrderLineOwnerShare;
use App\Models\OrderLineShare;
use App\Models\OrderStageChange;
use App\Models\Owner;
use App\Models\Package;
use App\Models\Product;
use App\Models\StockLot;
use App\Support\ErrorCode;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * ثبت سفارش — **یک تراکنش، یا همه یا هیچ**.
 *
 * ترتیب کار طبق SPEC بخش ۱۲، و دلیل اینکه هر گام همان‌جاست که هست:
 *
 *   ۱. **قیمت و سقف و موجودی دوباره بررسی می‌شوند.** سبد ممکن است
 *      ساعت‌ها باز مانده باشد. بررسی **داخل** تراکنش است، نه قبلش:
 *      بیرونش، بین بررسی و رزرو یک پنجره می‌ماند که دو خرید همزمان از
 *      آن رد می‌شوند.
 *
 *   ۲. **موجودی رزرو و بین مالک‌ها تخصیص داده می‌شود** با قفل ردیف روی
 *      دسته‌ها (`ReserveStock`). همین قفل است که جلوی فروش دوباره یک
 *      کالا را می‌گیرد.
 *
 *   ۳. **نسخه ثابت ذخیره می‌شود:** قیمت، گروه، آدرس، نرخ مالیات، سهم
 *      اجزا و تخصیص‌ها. تغییر فردای قیمت یا آدرس نباید فاکتور امروز را
 *      عوض کند.
 *
 *   ۴. **حساب شرکا و اعتبار ثبت می‌شود** (`LineAccounting`). در فاز ۱
 *      فقط ثبت، نه مصرف — تصمیم ۶۴.
 *
 * **سفارش چکی** (`PaymentType::Cheque`): کل سبد با قیمت چکی حساب می‌شود و
 * «سهم چکی» از سقف چک مشتری رزرو می‌شود. اهلیت و سقف باقی‌مانده **بعد از
 * قفل ردیف مشتری** سنجیده می‌شود، تا دو سفارش هم‌زمان هر دو از سقف رد نشوند.
 * ترتیب قفل همه‌جا: مشتری، بعد سفارش.
 *
 * رزرو تا **لغو دستی** باقی می‌ماند؛ انقضای خودکار سبد یا سفارش نداریم.
 *
 * @see docs/SPEC.md بخش ۱۲ — docs/ACCOUNTING.md بخش ۳ تا ۶
 */
final class PlaceOrder
{
    public function __construct(
        private readonly CartContents $contents,
        private readonly ReserveStock $reserveStock,
        private readonly PackageShares $shares,
        private readonly LineAccounting $accounting,
        private readonly OrderNumber $numbers,
        private readonly ChequeEligibility $eligibility,
    ) {}

    public function __invoke(
        Cart $cart,
        Customer $customer,
        ?Address $address = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
        PaymentType $paymentMode = PaymentType::Cash,
        ?int $chequePortionRial = null,
    ): Order {
        // تلاش دوباره فقط برای بن‌بست (deadlock) دیتابیس.
        return DB::transaction(function () use ($cart, $customer, $address, $note, $idempotencyKey, $paymentMode, $chequePortionRial): Order {
            /*
             | قفل‌ها به ترتیب ثابت: مشتری، سبد، سپس دسته‌های موجودی.
             |
             | قفل مشتری ثبت‌های هم‌زمان یک مشتری را پشت سر هم می‌چیند، تا
             | دو سفارش هم‌زمان از سقف ماهانه رد نشوند. قفل سبد هم دو
             | درخواست هم‌زمان روی یک سبد را سریالی می‌کند و ردیف‌ها بعد
             | از قفل دوباره خوانده می‌شوند.
             */
            Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();
            $cart = Cart::query()->whereKey($cart->id)->lockForUpdate()->firstOrFail();

            if ($idempotencyKey !== null) {
                $existing = Order::query()
                    ->where('customer_id', $customer->id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing !== null) {
                    return $existing->load(['lines.shares', 'lines.allocations', 'lines.ownerShares']);
                }
            }

            // سبد **داخل** تراکنش دوباره قیمت می‌خورد؛ دلیلش بالا.
            $lines = $this->contents->lines($cart, $customer, $paymentMode);
            $totals = $this->contents->totals($lines);

            $this->assertPlaceable($lines, $totals);

            // سهم چکی و مدت چک؛ برای سفارش نقدی صفر و null. سهم را سیستم
            // حساب می‌کند (`min(مبلغ سفارش، سقف باقی‌مانده)`) مگر مقدار صریح بیاید.
            [$chequeMaxDays, $portion] = $this->assertChequeOrder($customer, $lines, $totals, $paymentMode, $chequePortionRial);

            $this->lockStockLots($lines);

            $order = $this->createOrder(
                $customer, $address, $note, $totals, $idempotencyKey,
                $paymentMode, $portion, $chequeMaxDays,
            );

            // شرکای اصلی فعال، یک بار خوانده می‌شوند: گیرندگان کارمزد
            // همه ردیف‌ها یکی هستند.
            $coreOwners = $this->activeCoreOwners();

            $earnedTotal = 0;

            foreach ($lines as $line) {
                $earnedTotal += $this->placeLine($order, $line, $customer, $coreOwners);
            }

            $order->update(['earned_credit_rial' => $earnedTotal]);

            // سفارش با مبلغ صفر پرداخت‌نشده‌ای ندارد؛ همین حالا کامل پرداخت است.
            if ($order->total_rial <= 0) {
                app(RecognizeOrderEarnings::class)($order);
            }

            OrderStageChange::query()->create([
                'order_id' => $order->id,
                'from_stage' => null,
                'to_stage' => $order->stage,
                'note' => 'ثبت سفارش توسط مشتری',
            ]);

            // سبد خالی می‌شود، نه حذف: مشتری همان سبد را برای خرید بعدی
            // دارد و توکن مهمانش هم معتبر می‌ماند.
            $cart->items()->delete();
            $cart->touchActivity();

            return $order->load(['lines.shares', 'lines.allocations', 'lines.ownerShares']);
        }, 3);
    }

    /**
     * دسته‌های موجودیِ همه محصولات سبد، یک‌جا و به ترتیب شناسه قفل می‌شوند.
     *
     * قفل محصول به محصول (در `ReserveStock`) ترتیبش از ترتیب ردیف‌های سبد
     * می‌آید؛ دو سبد با ترتیب‌های مخالف به بن‌بست می‌خوردند.
     *
     * @param  list<CartLine>  $lines
     */
    private function lockStockLots(array $lines): void
    {
        $productIds = [];

        foreach ($lines as $line) {
            if ($line->item instanceof Package) {
                $line->item->loadMissing('items');

                foreach ($line->item->items as $component) {
                    $productIds[] = $component->product_id;
                }
            } else {
                $productIds[] = $line->item->getKey();
            }
        }

        if ($productIds === []) {
            return;
        }

        StockLot::query()
            ->whereIn('product_id', array_values(array_unique($productIds)))
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');
    }

    /**
     * @param  list<CartLine>  $lines
     * @param  array<string, mixed>  $totals
     */
    private function assertPlaceable(array $lines, array $totals): void
    {
        if ($lines === []) {
            throw ApiException::unprocessable(ErrorCode::CART_EMPTY, 'سبد خرید خالی است.');
        }

        /*
         | اینجا، برخلاف نمایش سبد، مشکل **خطا** است.
         |
         | سبد ردیف ناموجود را نشان می‌دهد تا مشتری بفهمد چه شده؛ ولی
         | ثبت سفارشی که یکی از ردیف‌هایش قابل خرید نیست، سفارشی است که
         | نمی‌توانیم تحویلش بدهیم.
         */
        foreach ($lines as $line) {
            if (! $line->isBuyable()) {
                throw ApiException::unprocessable(
                    ErrorCode::ITEM_NOT_PURCHASABLE,
                    sprintf('«%s»: %s', $line->item->getAttribute('name'), $line->problem),
                    ['cart' => [$line->problem ?? '']],
                );
            }
        }

        if ($totals['below_minimum'] === true) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                sprintf(
                    'حداقل مبلغ سفارش %s ریال است.',
                    number_format((int) $totals['min_total_rial']),
                ),
            );
        }
    }

    /**
     * قاعده‌های سفارش چکی، زیر قفل مشتری.
     *
     *   ۱. سفارش نقدی سهم چکی ندارد.
     *   ۲. هر ردیف باید قیمت چکی داشته باشد (همه یا هیچ؛ بی‌صدا به نقدی
     *      برنمی‌گردیم).
     *   ۳. مشتری مجاز باشد (گروه، چک برگشتی، سقف باقی‌مانده).
     *   ۴. سهم چکی: اگر مقدار نیامده باشد (null) سیستم `min(مبلغ سفارش،
     *      سقف باقی‌مانده)` می‌گذارد؛ اگر صریح آمده باشد باید
     *      ۱ ≤ سهم چکی ≤ min(مبلغ سفارش، سقف باقی‌مانده) باشد.
     *
     * @param  list<CartLine>  $lines
     * @param  array<string, mixed>  $totals
     * @return array{0: int|null, 1: int} کمترین مدت چک ردیف‌ها (روز؛ null برای سفارش نقدی) و سهم چکی نهایی
     */
    private function assertChequeOrder(
        Customer $customer,
        array $lines,
        array $totals,
        PaymentType $mode,
        ?int $portion,
    ): array {
        if ($mode === PaymentType::Cash) {
            if ($portion !== null && $portion !== 0) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'سفارش نقدی سهم چکی ندارد.',
                    ['cheque_portion_rial' => ['برای سفارش نقدی سهم چکی نفرستید.']],
                );
            }

            return [null, 0];
        }

        $missing = array_values(array_map(
            fn (CartLine $line): string => (string) $line->item->getAttribute('name'),
            array_filter($lines, fn (CartLine $line): bool => $line->price->paymentType !== PaymentType::Cheque),
        ));

        if ($missing !== []) {
            throw ApiException::unprocessable(
                ErrorCode::CHEQUE_PRICE_MISSING,
                sprintf('این کالاها قیمت چکی ندارند: %s', implode('، ', $missing)),
                ['cart' => ['برخی کالاها قیمت چکی ندارند.']],
                ['items' => $missing],
            );
        }

        $result = $this->eligibility->for($customer);

        if (! $result->eligible) {
            throw ApiException::unprocessable(
                ErrorCode::CHEQUE_NOT_ALLOWED,
                $result->reason?->label() ?? 'خرید چکی برای شما ممکن نیست.',
                ['payment_mode' => ['خرید چکی برای شما ممکن نیست.']],
                ['reason' => $result->reason?->value, 'available_limit_rial' => $result->availableLimitRial],
            );
        }

        $max = min((int) $totals['total_rial'], $result->availableLimitRial);

        // سهم را سیستم تعیین می‌کند؛ مشتری انتخابی ندارد. اگر کل سفارش در
        // سقف بجا شود، سفارش «فقط‌چکی» است (سهم نقدی صفر).
        $portion ??= $max;

        if ($portion < 1 || $portion > $max) {
            throw ApiException::unprocessable(
                $portion < 1 ? ErrorCode::VALIDATION_FAILED : ErrorCode::CHEQUE_LIMIT_EXCEEDED,
                sprintf('سهم چکی باید بین ۱ و %s ریال باشد.', number_format($max)),
                ['cheque_portion_rial' => ['سهم چکی خارج از بازه مجاز است.']],
                ['max_cheque_portion_rial' => $max, 'available_limit_rial' => $result->availableLimitRial],
            );
        }

        $days = array_map(
            fn (CartLine $line): ?int => $line->price->maxChequeDays,
            $lines,
        );
        $days = array_filter($days, fn (?int $d): bool => $d !== null);

        // مدت چک ردیف خالی (ادمین نگذاشته) یعنی سقف مطلق ۳۶۵ روز.
        return [min(365, $days === [] ? 365 : min($days)), $portion];
    }

    /**
     * @param  array<string, mixed>  $totals
     */
    private function createOrder(
        Customer $customer,
        ?Address $address,
        ?string $note,
        array $totals,
        ?string $idempotencyKey = null,
        PaymentType $paymentMode = PaymentType::Cash,
        int $chequePortionRial = 0,
        ?int $chequeMaxDays = null,
    ): Order {
        $customer->loadMissing(['group', 'user']);
        $group = $customer->group;

        // تلفن و نام گیرنده: اول آدرس، بعد پروفایل. `?->` روی آدرس خالی
        // جدا نوشته می‌شود چون `??` خودش دسترسی به null را می‌پوشاند و
        // خواندن کد را گول‌زننده می‌کرد.
        $phone = $address === null ? null : $address->phone;

        $placedAt = now();

        /*
         | مبلغ قابل پرداخت صفر باشد (فاز ۲: پرداخت کامل با اعتبار)،
         | سفارش منتظر پرداخت نیست. در فاز ۱ همیشه مبلغی هست، ولی قاعده
         | را همین‌جا درست می‌گذاریم تا بعداً جای دیگری فراموش نشود.
         */
        $total = (int) $totals['total_rial'];

        return Order::query()->create([
            'number' => $this->numbers->next(),
            'customer_id' => $customer->id,
            'group_id' => $customer->group_id,
            'stage' => $total > 0 ? OrderStage::AwaitingPayment : OrderStage::Placed,
            'payment_mode' => $paymentMode,
            'cheque_portion_rial' => $chequePortionRial,
            'cheque_max_days' => $chequeMaxDays,

            'address_id' => $address?->id,
            'ship_to_name' => $customer->invoice_name ?? $customer->user->displayName(),
            'ship_to_province' => $address?->province,
            'ship_to_city' => $address?->city,
            'ship_to_address' => $address?->address,
            'ship_to_postal_code' => $address?->postal_code,
            'ship_to_phone' => $phone ?? $customer->user->mobile,

            'items_gross_rial' => (int) $totals['items_gross_rial'],
            'items_net_rial' => (int) $totals['items_net_rial'],
            'vat_rial' => (int) $totals['vat_rial'],
            'shipping_rial' => (int) $totals['shipping_rial'],
            'credit_used_rial' => 0,
            'total_rial' => $total,
            'vat_rate_bp' => (int) $totals['vat_rate_bp'],

            'placed_at' => $placedAt,
            // مهلت پرداخت از گروه مشتری می‌آید (SPEC بخش ۲).
            'payment_due_at' => $placedAt->copy()->addHours($group->payment_deadline_hours),

            'customer_note' => $note,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    /**
     * یک ردیف سبد را به ردیف سفارش، سهم اجزا، رزرو و حساب تبدیل می‌کند.
     *
     * @param  list<Owner>  $coreOwners
     * @return int اعتباری که این ردیف ساخت
     */
    private function placeLine(Order $order, CartLine $line, Customer $customer, array $coreOwners): int
    {
        $item = $line->item;

        $orderLine = OrderLine::query()->create([
            'order_id' => $order->id,
            'item_type' => $line->itemType,
            'item_id' => $item->getKey(),
            // نام و کد کالا نسخه ثابت‌اند: نام می‌تواند عوض شود.
            'item_name' => (string) $item->getAttribute('name'),
            'item_sku' => $item->getAttribute('sku'),
            'qty' => $line->qty,
            'base_qty' => $line->baseQty,
            'factor' => $line->factor,
            'unit_id' => $line->unitId,
            'unit_name' => $line->unitName,
            'unit_price_rial' => $line->price->unitPriceRial,
            'compare_at_rial' => $line->price->compareAtRial(),
            'price_source' => $line->price->source,
            // سفارش چکی: همه ردیف‌ها `cheque`؛ نقدی: همه `cash`.
            'price_type' => $line->price->paymentType,
            'gross_rial' => $line->grossRial,
            'net_rial' => $line->netRial,
            'vat_rial' => $line->vatRial,
            'credit_cap_per_unit_rial' => $item->getAttribute('credit_cap_per_unit_rial'),
            // درصد اعتبار مشتری همین لحظه: محاسبه مجدد ردیف (مرجوعی،
            // جابجایی) باید با همین درصد انجام شود، نه درصد امروز.
            'credit_rate_bp' => $customer->credit_rate_bp,
        ]);

        $shares = $this->shareRows($line, $order->vat_rate_bp);

        $shareModels = [];
        $perUnitNet = [];
        $allocations = [];
        $ownersById = [];

        foreach ($shares as $index => $share) {
            /*
             | مبلغ net هر واحد، با بزرگ‌ترین باقیمانده.
             |
             | تخصیص به مالک‌ها روی همین فهرست برش می‌خورد تا جمع سهم‌ها
             | **دقیقاً** برابر net جزء بماند. ضرب در «میانگین هر واحد»
             | یک ریال گم می‌کرد.
             */
            $units = Money::split($share['net_rial'], array_fill(0, $share['qty'], 1));
            $perUnitNet[$index] = $units;

            $shareModels[$index] = OrderLineShare::query()->create([
                'order_line_id' => $orderLine->id,
                'product_id' => $share['product_id'],
                'product_name' => $share['product_name'],
                'qty' => $share['qty'],
                'gross_rial' => $share['gross_rial'],
                'net_rial' => $share['net_rial'],
                'vat_rial' => $share['vat_rial'],
                'is_tax_exempt' => $share['is_tax_exempt'],
                'per_unit_net' => $units,
            ]);

            // رزرو با قفل ردیف روی دسته‌های همین محصول.
            $reserved = ($this->reserveStock)(
                product: $share['product'],
                qty: $share['qty'],
                source: $order,
                userId: null,
                forPackage: $line->item instanceof Package,
            );

            foreach ($reserved as $row) {
                $allocations[] = [
                    'share_index' => $index,
                    'owner_id' => $row->ownerId,
                    'stock_lot_id' => $row->stockLotId,
                    'qty' => $row->qty,
                    'unit_cost_rial' => $row->unitCostRial,
                ];
            }
        }

        foreach ($allocations as $allocation) {
            $ownersById[$allocation['owner_id']] ??= Owner::query()->findOrFail($allocation['owner_id']);
        }

        foreach ($coreOwners as $owner) {
            $ownersById[$owner->id] ??= $owner;
        }

        $result = $this->accounting->compute(
            allocations: $allocations,
            perUnitNet: $perUnitNet,
            owners: $ownersById,
            coreOwners: $coreOwners,
            creditRateBp: $orderLine->credit_rate_bp,
            creditCapPerUnitRial: $orderLine->credit_cap_per_unit_rial,
            // سقف اعتبار «هر واحد» است، پس در تعداد واحد پایه ضرب می‌شود.
            cappedQty: $line->baseQty,
        );

        foreach ($result->allocations as $row) {
            OrderAllocation::query()->create([
                'order_line_id' => $orderLine->id,
                'order_line_share_id' => $shareModels[$row['share_index']]->id,
                'stock_lot_id' => $row['stock_lot_id'],
                'owner_id' => $row['owner_id'],
                'qty' => $row['qty'],
                'owner_type' => $row['owner_type'],
                'commission_rate_bp' => $row['commission_rate_bp'],
                'unit_cost_rial' => $row['unit_cost_rial'],
                'net_share_rial' => $row['net_share_rial'],
                'cost_rial' => $row['cost_rial'],
                'profit_rial' => $row['profit_rial'],
                'commission_rial' => $row['commission_rial'],
                'owner_profit_rial' => $row['owner_profit_rial'],
            ]);
        }

        foreach ($result->ownerShares as $row) {
            OrderLineOwnerShare::query()->create([
                'order_line_id' => $orderLine->id,
                ...$row,
            ]);
        }

        $orderLine->update(['earned_credit_rial' => $result->earnedCreditRial]);

        // ردیف اعتبار اینجا ساخته نمی‌شود: با پرداخت کامل سفارش
        // (`RecognizeOrderEarnings`). عدد کسب‌شده روی ردیف می‌ماند.

        return $result->earnedCreditRial;
    }

    /**
     * سهم اجزا — ACCOUNTING §۳.
     *
     * محصول تکی هم **یک** سهم می‌گیرد، نه صفر: بدون آن، هر محاسبه بعدی
     * دو مسیر جدا برای محصول و پکیج لازم داشت، و دو مسیر یعنی دو جا
     * برای اشتباه.
     *
     * @return list<array{product: Product, product_id: int, product_name: string, qty: int, gross_rial: int, net_rial: int, vat_rial: int, is_tax_exempt: bool}>
     */
    private function shareRows(CartLine $line, int $vatRateBp): array
    {
        $item = $line->item;

        if ($item instanceof Package) {
            $rows = [];

            foreach ($this->shares->split($item, $line->grossRial, $line->qty, $vatRateBp) as $share) {
                $product = Product::query()->findOrFail($share['product_id']);

                $rows[] = [
                    'product' => $product,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'qty' => $share['qty'],
                    'gross_rial' => $share['gross_rial'],
                    'net_rial' => $share['net_rial'],
                    'vat_rial' => $share['vat_rial'],
                    'is_tax_exempt' => $share['is_tax_exempt'],
                ];
            }

            return $rows;
        }

        /** @var Product $item */
        return [[
            'product' => $item,
            'product_id' => $item->id,
            'product_name' => $item->name,
            'qty' => $line->baseQty,
            'gross_rial' => $line->grossRial,
            'net_rial' => $line->netRial,
            'vat_rial' => $line->vatRial,
            'is_tax_exempt' => $item->is_tax_exempt,
        ]];
    }

    /**
     * شرکای اصلی فعال — گیرندگان کارمزد.
     *
     * ترتیب ثابت (`sort` و `id`) لازم است: تقسیم با بزرگ‌ترین باقیمانده
     * به ترتیب وزن‌ها حساس است و دو اجرای یکسان باید یک نتیجه بدهند.
     *
     * @return list<Owner>
     */
    private function activeCoreOwners(): array
    {
        return Owner::query()
            ->where('type', OwnerType::Core)
            ->where('is_active', true)
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->all();
    }
}

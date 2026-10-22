<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Catalog\PackageCapacity;
use App\Domain\Catalog\PackageShares;
use App\Domain\Catalog\ProductStatus;
use App\Domain\Inventory\FreeStock;
use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Pricing\CheckPurchaseLimits;
use App\Domain\Pricing\PaymentType;
use App\Domain\Pricing\ResolvePrice;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\Package;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Model;

/**
 * سبد، قیمت‌گذاری‌شده و سنجیده.
 *
 * هر بار از صفر حساب می‌شود: قیمت گروه، پله تعداد، جشنواره، موجودی و
 * سقف خرید همه می‌توانند بین افزودن به سبد و پرداخت عوض شوند. سبدی که
 * عدد کهنه نشان بدهد، مشتری را سر صفحه پرداخت غافلگیر می‌کند.
 *
 * مشکل هر ردیف **جلوی نمایش سبد را نمی‌گیرد**: ردیف ناموجود با پیام
 * خودش نشان داده می‌شود تا مشتری بفهمد چه شده و تصمیم بگیرد. فقط ثبت
 * سفارش است که مشکل را خطا حساب می‌کند.
 *
 * @see docs/SPEC.md بخش ۱۲
 */
final class CartContents
{
    public function __construct(
        private readonly ResolvePrice $resolvePrice,
        private readonly CheckPurchaseLimits $limits,
        private readonly PackageShares $shares,
        private readonly PackageCapacity $capacity,
        private readonly FreeStock $freeStock,
        private readonly Settings $settings,
        private readonly ChequeEligibility $eligibility,
    ) {}

    /**
     * @param  PaymentType  $mode  `Cheque` یعنی کل سبد با قیمت چکی حساب شود؛ ردیفی که قیمت چکی
     *                             ندارد با قیمت نقدی می‌ماند (`price->paymentType` نقدی) و ثبت سفارش رد می‌شود.
     * @param  int|null  $termDays  تاریخ تسویه سبد (رأس)؛ null یعنی سقف سبد. هر ردیف به نسبت
     *                              تاریخ تسویه به سقف، از سقف خودش کم می‌کند (`ChequeTerms`).
     * @param  float  $coverage  سهمی از سود چک که گرفته می‌شود (`ChequeTerms::coverage`)
     * @param  float|null  $percentOverride  درصد افزودهٔ ثابتِ چک برای همهٔ ردیف‌ها (ثبت سفارش برای مشتری)؛
     *                                       با آن، تاریخ تسویه روی قیمت اثری ندارد
     * @return list<CartLine>
     */
    public function lines(
        Cart $cart,
        ?Customer $customer,
        PaymentType $mode = PaymentType::Cash,
        ?int $termDays = null,
        float $coverage = 1.0,
        ?float $percentOverride = null,
    ): array {
        if ($mode === PaymentType::Cheque && $percentOverride !== null) {
            return $this->priced($cart, $customer, $mode, null, $coverage, $percentOverride);
        }

        if ($mode === PaymentType::Cheque) {
            // دور اول در سقف هر کالا، فقط برای سقف سبد؛ دور دوم با روز هر ردیف.
            $atCaps = $this->priced($cart, $customer, $mode, null, 1.0);
            $ceiling = ChequeTerms::ceiling($atCaps);
            $day = $termDays === null ? $ceiling : max(0, min($ceiling, $termDays));

            if ($day === $ceiling && $coverage >= 1.0) {
                return $atCaps;
            }

            return $this->priced($cart, $customer, $mode, ['day' => $day, 'ceiling' => $ceiling], $coverage);
        }

        return $this->priced($cart, $customer, $mode, null, 1.0);
    }

    /**
     * ردیف‌ها، هر کدام با حالتی که مشتری **برای همان ردیف** انتخاب کرده.
     *
     * ردیف نقدی با قیمت نقد، ردیف چکی با قیمت چکیِ مدت خودش. ردیف چکی
     * وقتی نقدی حساب می‌شود (بی‌صدا نه، با `chequeNotice`) که کالا دیگر طرح
     * چک ندارد یا مشتری حالا نمی‌تواند چکی بخرد (گروه، چک برگشتی، سقف پر؛
     * مهمان اگر قیمت چکی برایش پنهان است). انتخاب در سبد می‌ماند، پس اگر
     * مانع برطرف شود ردیف دوباره چکی می‌شود.
     *
     * @param  float  $coverage  سهمی از سود چک که گرفته می‌شود؛ فقط روی ردیف‌های چکی
     * @return list<CartLine>
     */
    public function chosenLines(Cart $cart, ?Customer $customer, float $coverage = 1.0): array
    {
        $this->loadCart($cart);

        $groupId = $customer?->group_id;
        $vatRateBp = $this->settings->int('tax.vat_rate_bp');
        $blocked = $this->chequeBlock($customer);
        // قیمت چکیِ ردیف نقدی (برای «چکی کن») با همان قاعدهٔ نمایش سبد؛ سقف پر آن را پنهان نمی‌کند.
        $showCheque = $customer === null
            ? $blocked === null
            : $this->eligibility->canSeeChequePrices($customer);

        $lines = [];
        $totals = $this->quantityTotals($cart);

        foreach ($cart->items as $row) {
            $item = $row->item;

            if (! $item instanceof Model) {
                continue;
            }

            $days = null;
            $notice = null;

            if ($row->payment_type === 'cheque') {
                $plan = $this->resolvePrice->chequePlan($item);

                if ($plan === null) {
                    $notice = 'این کالا دیگر خرید چکی ندارد و نقدی حساب شد.';
                } elseif ($blocked !== null) {
                    $notice = $blocked;
                } else {
                    // طرح ممکن است بعد از افزودن کوتاه‌تر شده باشد: روی سقف و گام امروزش.
                    $days = CartItemRules::snapDays($plan, (int) ($row->cheque_days ?? $plan->maxDays()));
                }
            }

            $lines[] = $this->line(
                $row, $item, $groupId, $customer, $vatRateBp, $totals,
                showCheque: $showCheque,
                mode: $days === null ? PaymentType::Cash : PaymentType::Cheque,
                coverage: $coverage,
                fixedDays: $days,
                choice: $row->payment_type,
                notice: $notice,
            );
        }

        return $lines;
    }

    /**
     * چرا این بیننده الان نمی‌تواند چکی بخرد، یا null.
     *
     * مهمان هنوز معلوم نیست: اگر قیمت چکی برایش نمایش داده می‌شود، ردیف
     * چکی‌اش چکی می‌ماند و ورود و ثبت سفارش دوباره می‌سنجد.
     */
    private function chequeBlock(?Customer $customer): ?string
    {
        if ($customer === null) {
            return $this->eligibility->canViewChequePrices(null)
                ? null
                : 'برای خرید چکی وارد حساب شوید؛ فعلاً نقدی حساب شد.';
        }

        $result = $this->eligibility->for($customer);

        if ($result->eligible) {
            return null;
        }

        return rtrim($result->reason?->label() ?? 'خرید اعتباری برای شما فعال نیست.', '.').'؛ این کالا نقدی حساب شد.';
    }

    private function loadCart(Cart $cart): void
    {
        $cart->loadMissing(['items.item', 'items.unit']);

        /*
         | رابطه‌های **داخل** کالای چندریختی هم باید یکجا بار شوند.
         |
         | `items.item` خودِ محصول یا پکیج را می‌آورد ولی نه واحد محصول و
         | نه اجزای پکیج را. بدون این، هر ردیف سبد یک پرسش اضافه می‌زد —
         | و در تست‌ها که بارگذاری تنبل ممنوع است، استثنا می‌داد.
         */
        $cart->items->loadMorph('item', [
            Product::class => ['unit'],
            Package::class => ['items.product'],
        ]);
    }

    /**
     * @param  array{day: int, ceiling: int}|null  $term
     * @return list<CartLine>
     */
    private function priced(Cart $cart, ?Customer $customer, PaymentType $mode, ?array $term, float $coverage, ?float $percentOverride = null): array
    {
        $this->loadCart($cart);

        $groupId = $customer?->group_id;
        $vatRateBp = $this->settings->int('tax.vat_rate_bp');

        // قیمت چکی فقط برای مشتریِ گروه مجاز و بدون چک برگشتیِ تسویه‌نشده.
        $showCheque = $this->eligibility->canSeeChequePrices($customer);

        $lines = [];
        $totals = $this->quantityTotals($cart);

        foreach ($cart->items as $row) {
            $item = $row->item;

            // کالای حذف‌شده نباید کل سبد را بخواباند؛ ردیفش رد می‌شود.
            if (! $item instanceof Model) {
                continue;
            }

            $lines[] = $this->line($row, $item, $groupId, $customer, $vatRateBp, $totals, $showCheque, $mode, $term, $coverage, $percentOverride);
        }

        return $lines;
    }

    /**
     * جمع تعداد (واحد پایه) هر کالا در **همه ردیف‌های** سبد.
     *
     * یک کالا می‌تواند با چند واحد فروش در چند ردیف باشد؛ سقف‌های
     * «حداکثر در سفارش/ماه» باید روی جمع سنجیده شوند، نه هر ردیف جدا.
     * اگر تنظیم `limits.count_package_components` روشن باشد، اجزای
     * پکیج‌ها هم به جمع محصول خودشان اضافه می‌شوند.
     *
     * `physical` جدا از تنظیم بالاست: جمع **واقعیِ** هر محصول که از انبار
     * برداشته می‌شود (تکی + اجزای همهٔ پکیج‌ها)، برای سنجش موجودی مشترک.
     *
     * @return array{direct: array<string, int>, products: array<int, int>, physical: array<int, int>, free: array<int, int>}
     */
    private function quantityTotals(Cart $cart): array
    {
        $direct = [];
        $products = [];
        $physical = [];
        $countComponents = $this->limits->countsPackageComponents();

        foreach ($cart->items as $row) {
            $item = $row->item;

            if (! $item instanceof Model) {
                continue;
            }

            $baseQty = $row->qty * $this->factor($item, $row->unit_id);
            $key = $item->getMorphClass().':'.$item->getKey();
            $direct[$key] = ($direct[$key] ?? 0) + $baseQty;

            if ($item instanceof Product) {
                $products[$item->id] = ($products[$item->id] ?? 0) + $baseQty;
                $physical[$item->id] = ($physical[$item->id] ?? 0) + $baseQty;
            } elseif ($item instanceof Package) {
                foreach ($item->items as $component) {
                    $physical[$component->product_id] = ($physical[$component->product_id] ?? 0)
                        + $baseQty * $component->qty;

                    if ($countComponents) {
                        $products[$component->product_id] = ($products[$component->product_id] ?? 0)
                            + $baseQty * $component->qty;
                    }
                }
            }
        }

        // موجودی آزاد کل (با سهم کنارگذاشتهٔ پکیج)، یک پرسش برای همه.
        $free = $this->freeStock->forPackages(array_keys($physical));

        return ['direct' => $direct, 'products' => $products, 'physical' => $physical, 'free' => $free];
    }

    /**
     * جمع‌های سبد.
     *
     * فقط ردیف‌های **قابل خرید** جمع می‌شوند: نمایش جمعی که شامل کالای
     * ناموجود باشد، مبلغی را وعده می‌دهد که در پرداخت عوض می‌شود.
     *
     * @param  list<CartLine>  $lines
     * @return array{
     *     items_gross_rial: int,
     *     items_net_rial: int,
     *     vat_rial: int,
     *     shipping_rial: int,
     *     total_rial: int,
     *     vat_rate_bp: int,
     *     base_unit_count: int,
     *     has_problem: bool,
     *     below_minimum: bool,
     *     min_total_rial: int
     * }
     */
    public function totals(array $lines): array
    {
        $buyable = array_filter($lines, fn (CartLine $line): bool => $line->isBuyable());

        $gross = array_sum(array_map(fn (CartLine $l): int => $l->grossRial, $buyable));
        $net = array_sum(array_map(fn (CartLine $l): int => $l->netRial, $buyable));
        $vat = array_sum(array_map(fn (CartLine $l): int => $l->vatRial, $buyable));

        // ارسال مبلغ ثابت است و روی سبد خالی صفر: هزینه ارسال سبد خالی
        // عددی است که مشتری هیچ‌وقت نمی‌پردازد.
        $shipping = $buyable === [] ? 0 : $this->settings->int('shipping.flat_rial');

        $minimum = $this->settings->int('orders.min_total_rial');

        return [
            'items_gross_rial' => $gross,
            'items_net_rial' => $net,
            'vat_rial' => $vat,
            'shipping_rial' => $shipping,
            'total_rial' => $gross + $shipping,
            'vat_rate_bp' => $this->settings->int('tax.vat_rate_bp'),
            'base_unit_count' => array_sum(array_map(fn (CartLine $l): int => $l->baseQty, $buyable)),
            'has_problem' => count($buyable) !== count($lines),
            'below_minimum' => $buyable !== [] && $minimum > 0 && $gross < $minimum,
            'min_total_rial' => $minimum,
        ];
    }

    /**
     * @param  array<string, mixed>  $totals
     * @param  array{day: int, ceiling: int}|null  $term
     */
    private function line(
        CartItem $row,
        Model $item,
        ?int $groupId,
        ?Customer $customer,
        int $vatRateBp,
        array $totals,
        bool $showCheque = false,
        PaymentType $mode = PaymentType::Cash,
        ?array $term = null,
        float $coverage = 1.0,
        ?float $percentOverride = null,
        ?int $fixedDays = null,
        ?string $choice = null,
        ?string $notice = null,
    ): CartLine {
        $factor = $this->factor($item, $row->unit_id);
        $baseQty = $row->qty * $factor;

        $chequeDays = null;

        if ($term !== null) {
            $plan = $this->resolvePrice->chequePlan($item);
            $chequeDays = $plan === null ? null : ChequeTerms::lineDays($plan->maxDays(), $term['day'], $term['ceiling']);
        } elseif ($fixedDays !== null) {
            $chequeDays = $fixedDays;
        }

        $price = ($mode === PaymentType::Cheque
            ? $this->resolvePrice->for($item, $groupId, $baseQty, PaymentType::Cheque, $chequeDays, $coverage, $percentOverride)
            : null)
            ?? $this->resolvePrice->for($item, $groupId, $baseQty);
        $gross = $price->unitPriceRial * $baseQty;

        $vat = $this->vat($item, $gross, $row->qty, $vatRateBp);
        $available = $this->available($item);

        return new CartLine(
            cartItemId: $row->id,
            item: $item,
            itemType: $item->getMorphClass(),
            qty: $row->qty,
            baseQty: $baseQty,
            factor: $factor,
            unitId: $row->unit_id,
            unitName: $this->unitName($row, $item),
            price: $price,
            grossRial: $gross,
            netRial: $vat['net'],
            vatRial: $vat['vat'],
            available: $available,
            problem: $this->problem($item, $baseQty, $available, $groupId, $customer, $totals),
            chequePrice: match (true) {
                $mode === PaymentType::Cheque => $price->paymentType === PaymentType::Cheque ? $price : null,
                $showCheque => $this->resolvePrice->for($item, $groupId, $baseQty, PaymentType::Cheque),
                default => null,
            },
            choice: $choice,
            chequeNotice: $notice,
        );
    }

    /**
     * نام واحدی که تعداد به آن شمرده می‌شود.
     *
     * واحد ردیف، و اگر ردیف واحدی نداشت واحد پایه خود محصول: مشتری
     * باید بداند «۳» یعنی ۳ چه چیزی. پکیج واحد ندارد و خودش یک بسته
     * است.
     *
     * کلید خارجی `unit_id` با حذف واحد null می‌شود، پس پر بودنش یعنی
     * ردیف واحد قطعاً هست.
     */
    private function unitName(CartItem $row, Model $item): ?string
    {
        if ($row->unit_id !== null) {
            return $row->unit->name;
        }

        if ($item instanceof Product && $item->unit_id !== null) {
            return $item->unit->name;
        }

        return null;
    }

    /**
     * ضریب تبدیل واحد انتخابی به واحد پایه.
     *
     * واحد خالی یا واحد پایه خود محصول ضریب ۱ دارد. واحدی که برای این
     * محصول تعریف نشده هم ۱ می‌گیرد، نه خطا: ردیف قدیمی سبد پس از حذف
     * یک واحد فروش نباید سبد را بخواباند.
     */
    private function factor(Model $item, ?int $unitId): int
    {
        if ($unitId === null || ! $item instanceof Product || $unitId === $item->unit_id) {
            return 1;
        }

        $factor = ProductUnit::query()
            ->where('product_id', $item->id)
            ->where('unit_id', $unitId)
            ->value('factor');

        return $factor === null ? 1 : (int) $factor;
    }

    /**
     * net و vat یک ردیف.
     *
     * پکیج یک عدد معافیت ندارد: هر جزء جداگانه معاف یا مشمول است، پس
     * مالیاتش از جمع اجزا درمی‌آید (ACCOUNTING §۳ و §۴).
     *
     * @return array{net: int, vat: int}
     */
    private function vat(Model $item, int $gross, int $qty, int $vatRateBp): array
    {
        if ($item instanceof Package) {
            $net = 0;
            $vat = 0;

            foreach ($this->shares->split($item, $gross, $qty, $vatRateBp) as $share) {
                $net += $share['net_rial'];
                $vat += $share['vat_rial'];
            }

            return ['net' => $net, 'vat' => $vat];
        }

        return Money::splitVat(
            $gross,
            $vatRateBp,
            $item instanceof Product && $item->is_tax_exempt,
        );
    }

    /** موجودی قابل خرید: برای محصول موجودی آزاد، برای پکیج ظرفیت. */
    private function available(Model $item): ?int
    {
        if ($item instanceof Package) {
            return $this->capacity->for($item);
        }

        if ($item instanceof Product) {
            return $this->freeStock->forSingleSale([$item->id])[$item->id] ?? 0;
        }

        return null;
    }

    /**
     * دلیل اینکه این ردیف قابل خرید نیست، یا null.
     *
     * ترتیب مهم است: اول «اصلاً برای فروش نیست»، بعد موجودی، بعد سقف.
     * گفتن «سقف ماهانه‌ات پر است» درباره کالایی که بایگانی شده، جواب
     * سؤال اشتباهی است.
     */
    /**
     * کمبودی که فقط با **جمع** ردیف‌ها دیده می‌شود.
     *
     * هر ردیف جدا موجودی را می‌سنجد؛ ولی وقتی یک محصول هم تکی در سبد است و
     * هم جزء پکیج (یا جزء دو پکیج)، هر کدام جدا «موجود» است و جمعشان نه.
     * بدون این، سبد «موجود» می‌گفت و فقط رزرو موقع ثبت سفارش با «این کالا
     * موجود نیست» رد می‌کرد.
     *
     * @param  array{physical: array<int, int>, free: array<int, int>}  $totals
     */
    private function sharedShortage(Model $item, int $baseQty, array $totals): ?string
    {
        $parts = $item instanceof Package
            ? $item->items->map(fn ($component): array => [$component->product_id, $component->product->name, $baseQty * $component->qty])->all()
            : ($item instanceof Product ? [[$item->id, $item->name, $baseQty]] : []);

        foreach ($parts as [$productId, $name, $ownNeed]) {
            $need = $totals['physical'][$productId] ?? $ownNeed;
            $free = $totals['free'][$productId] ?? 0;

            // کمبودی که خود همین ردیف به‌تنهایی دارد، پیام بالایی را گرفته است.
            if ($need > $free && $need > $ownNeed) {
                return sprintf(
                    'موجودی «%s» برای کل سبد کافی نیست: با تکی و پکیج‌های سبد %s عدد لازم است ولی %s عدد موجود است.',
                    $name,
                    $need,
                    $free,
                );
            }
        }

        return null;
    }

    private function problem(
        Model $item,
        int $baseQty,
        ?int $available,
        ?int $groupId,
        ?Customer $customer,
        array $totals,
    ): ?string {
        if ($item instanceof Product && $item->status !== ProductStatus::Active) {
            return 'این کالا دیگر برای فروش نیست.';
        }

        if ($item instanceof Package && $item->status !== ProductStatus::Active) {
            return 'این پکیج دیگر برای فروش نیست.';
        }

        if ($available !== null && $available < $baseQty) {
            return $available > 0
                ? sprintf('فقط %s عدد موجود است.', $available)
                : 'این کالا موجود نیست.';
        }

        $shared = $this->sharedShortage($item, $baseQty, $totals);

        if ($shared !== null) {
            return $shared;
        }

        try {
            $key = $item->getMorphClass().':'.$item->getKey();

            if ($item instanceof Product) {
                // جمع همه ردیف‌های همین محصول (و اجزای پکیج، اگر تنظیم روشن است).
                $total = $totals['products'][$item->id] ?? $baseQty;
            } else {
                $total = $totals['direct'][$key] ?? $baseQty;
            }

            $this->limits->check($item, max($total, $baseQty), $groupId, $customer?->id);

            if ($item instanceof Package && $this->limits->countsPackageComponents()) {
                foreach ($item->items as $component) {
                    $this->limits->check(
                        $component->product,
                        $totals['products'][$component->product_id] ?? ($baseQty * $component->qty),
                        $groupId,
                        $customer?->id,
                    );
                }
            }
        } catch (ApiException $exception) {
            return $exception->getMessage();
        }

        return null;
    }
}

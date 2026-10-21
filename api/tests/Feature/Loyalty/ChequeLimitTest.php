<?php

declare(strict_types=1);

use App\Domain\Catalog\ProductStatus;
use App\Domain\Loyalty\ChequeBlockReason;
use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Loyalty\ChequeExposure;
use App\Domain\Ordering\AdvanceStage;
use App\Domain\Ordering\OrderStage;
use App\Domain\Ordering\PlaceOrder;
use App\Domain\Payments\ChequeStatus;
use App\Domain\Payments\PaymentMethod;
use App\Domain\Payments\RecordPayment;
use App\Domain\Payments\ReviewPayment;
use App\Domain\Payments\UpdateChequeStatus;
use App\Domain\Pricing\PaymentType;
use App\Exceptions\ApiException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Customer;
use App\Models\CustomerGroup;
use App\Models\LoyaltyLevel;
use App\Models\Order;
use App\Models\Owner;
use App\Models\Product;
use App\Models\StockLot;
use App\Models\Unit;
use App\Support\ErrorCode;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Database\Seeders\WarehouseSeeder;
use Illuminate\Support\Facades\DB;

/**
 * سقف چک و رزرو آن موقع ثبت سفارش (پلن وفاداری، فاز ۳).
 *
 * قفل واقعی هم‌زمانی را در یک پردازش نمی‌شود آزمود؛ اینجا دو چیز
 * سنجیده می‌شود: (۱) پرسش قفل ردیف مشتری **پیش از** ساختن سفارش اجرا
 * می‌شود، و (۲) سفارش دوم رزرو سفارش اول را می‌بیند.
 *
 * @see docs/LOYALTY_PLAN.md فاز ۳
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);
    $this->seed(WarehouseSeeder::class);

    $this->group = CustomerGroup::factory()->allowingCheque()->create();
    $this->level = LoyaltyLevel::factory()->atPoints(10)->withChequeLimit(10_000_000)->create();

    $this->customer = Customer::factory()->inGroup($this->group)->create([
        'level_id' => $this->level->id,
        'level_locked' => true,
    ]);

    $owner = Owner::factory()->core(100)->create();

    $this->makeProduct = function (?int $chequePrice = 1_200_000, ?int $days = 60, int $cash = 1_000_000) use ($owner): Product {
        $product = Product::factory()->create([
            'unit_id' => Unit::query()->value('id'),
            'status' => ProductStatus::Active,
            'base_price_rial' => $cash,
            'base_cheque_price_rial' => $chequePrice,
            'base_cheque_max_days' => $chequePrice === null ? null : $days,
        ]);

        StockLot::factory()->of($product)->ownedBy($owner)->holding(500)->create(['unit_cost_rial' => 500_000]);

        return $product;
    };

    $this->product = ($this->makeProduct)();

    /** سبد تازه با این کالاها (qty هر کدام ۲ مگر مشخص شود). */
    $this->fillCart = function (?array $items = null): Cart {
        $items ??= [[$this->product, 2]];

        $cart = Cart::query()->firstOrCreate(
            ['customer_id' => $this->customer->id],
            ['last_activity_at' => now()],
        );
        $cart->items()->delete();

        foreach ($items as [$product, $qty]) {
            CartItem::query()->create([
                'cart_id' => $cart->id,
                'item_type' => 'product',
                'item_id' => $product->id,
                'qty' => $qty,
            ]);
        }

        return $cart;
    };

    $this->place = fn (PaymentType $mode, int $portion = 0, ?string $key = null, ?array $items = null): Order => app(PlaceOrder::class)(
        cart: ($this->fillCart)($items),
        customer: $this->customer->fresh(),
        idempotencyKey: $key,
        paymentMode: $mode,
        chequePortionRial: $portion,
    );

    $this->placeCheque = fn (int $portion, ?string $key = null, ?array $items = null): Order => ($this->place)(PaymentType::Cheque, $portion, $key, $items);

    $this->eligibility = fn () => app(ChequeEligibility::class)->for($this->customer->fresh());
    $this->exposure = fn () => app(ChequeExposure::class)->forCustomer($this->customer);

    $this->chequeSeq = 0;
    $this->payCheque = function (Order $order, int $amount, int $dueInDays = 30, bool $approve = true) {
        $payment = app(RecordPayment::class)($order->fresh(), PaymentMethod::Cheque, [
            'amount_rial' => $amount,
            'cheque_number' => (string) (++$this->chequeSeq),
            'cheque_due_date' => now()->addDays($dueInDays)->toDateString(),
        ]);

        if ($approve) {
            app(ReviewPayment::class)->approve($payment);
        }

        return $payment->fresh();
    };

    $this->bounce = function ($payment): void {
        app(UpdateChequeStatus::class)($payment->fresh(), ChequeStatus::Deposited);
        app(UpdateChequeStatus::class)($payment->fresh(), ChequeStatus::Bounced);
    };

    $this->receipt = function (Order $order, int $amount) {
        $payment = app(RecordPayment::class)($order->fresh(), PaymentMethod::Receipt, ['amount_rial' => $amount]);
        app(ReviewPayment::class)->approve($payment);

        return $payment;
    };
});

describe('eligibility', function (): void {
    it('is eligible with an allowing group, no bounce and a positive limit', function (): void {
        $result = ($this->eligibility)();

        expect($result->eligible)->toBeTrue()
            ->and($result->reason)->toBeNull()
            ->and($result->availableLimitRial)->toBe(10_000_000);
    });

    it('blocks a group that does not allow cheques', function (): void {
        $this->group->update(['allow_cheque' => false]);

        expect(($this->eligibility)()->reason)->toBe(ChequeBlockReason::GroupNotAllowed)
            ->and(($this->eligibility)()->eligible)->toBeFalse();
    });

    it('blocks a customer with an unsettled bounced cheque, even with room left', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        ($this->bounce)(($this->payCheque)($order, 1_000_000));

        $result = ($this->eligibility)();

        expect($result->reason)->toBe(ChequeBlockReason::BouncedUnsettled)
            ->and($result->availableLimitRial)->toBeGreaterThan(0);
    });

    it('stops blocking once the bounced order is settled or cancelled', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        ($this->bounce)(($this->payCheque)($order, 1_000_000));

        ($this->receipt)($order, $order->fresh()->outstandingRial());

        expect(($this->eligibility)()->reason)->toBeNull();

        $other = ($this->placeCheque)(500_000);
        ($this->bounce)(($this->payCheque)($other, 500_000));
        expect(($this->eligibility)()->reason)->toBe(ChequeBlockReason::BouncedUnsettled);

        app(AdvanceStage::class)($other->fresh(), OrderStage::Cancelled, note: 'آزمون');
        expect(($this->eligibility)()->reason)->toBeNull();
    });

    it('reports no_limit for a zero level limit', function (): void {
        $this->level->update(['cheque_limit_rial' => 0]);

        expect(($this->eligibility)()->reason)->toBe(ChequeBlockReason::NoLimit);
    });

    it('lets an override limit beat the level limit, in both directions', function (): void {
        $this->customer->update(['cheque_limit_override_rial' => 2_000_000]);
        expect(($this->eligibility)()->availableLimitRial)->toBe(2_000_000);

        $this->level->update(['cheque_limit_rial' => 0]);
        expect(($this->eligibility)()->eligible)->toBeTrue();

        $this->level->update(['cheque_limit_rial' => 50_000_000]);
        $this->customer->update(['cheque_limit_override_rial' => 0]);
        expect(($this->eligibility)()->reason)->toBe(ChequeBlockReason::NoLimit);
    });
});

describe('placing a cheque order', function (): void {
    it('prices every line at the cheque price and snapshots mode, portion and term', function (): void {
        $order = ($this->placeCheque)(2_400_000);

        expect($order->payment_mode)->toBe(PaymentType::Cheque)
            ->and($order->cheque_portion_rial)->toBe(2_400_000)
            ->and($order->cheque_max_days)->toBe(60)
            ->and($order->cheque_term_days)->toBe(60)
            ->and($order->total_rial)->toBe(2_400_000 + $order->shipping_rial)
            ->and($order->lines->every(fn ($l) => $l->price_type === PaymentType::Cheque))->toBeTrue()
            ->and($order->lines->first()->unit_price_rial)->toBe(1_200_000)
            ->and($order->lines->first()->cheque_days)->toBe(60)
            ->and($order->lines->first()->cheque_percent)->toBe(20.0);
    });

    it('charges cheque interest only on the part the cheque portion covers', function (): void {
        // ۲٫۴ میلیون چکی (۲ میلیون نقد + ۴۰۰ هزار سود)، سهم چک ۱ میلیون
        $order = ($this->placeCheque)(1_000_000);

        expect($order->cheque_portion_rial)->toBe(1_000_000)
            ->and($order->total_rial)->toBeLessThan(2_400_000 + $order->shipping_rial)
            ->and($order->total_rial)->toBeGreaterThan(2_000_000 + $order->shipping_rial)
            ->and($order->lines->first()->cheque_percent)->toBeLessThan(20.0);
    });

    it('takes the longest cap for one cheque and the amount-weighted cap as the term', function (): void {
        $short = ($this->makeProduct)(1_500_000, 30);

        // هر دو ۱ میلیون نقد: رأس (۶۰ + ۳۰) ÷ ۲ = ۴۵ روز
        $order = ($this->placeCheque)(2_700_000, items: [[$this->product, 1], [$short, 1]]);

        expect($order->cheque_max_days)->toBe(60)
            ->and($order->cheque_term_days)->toBe(45)
            ->and($order->items_gross_rial)->toBe(2_700_000);
    });

    it('refuses the whole order when a line has no cheque price, and lists it', function (): void {
        $plain = ($this->makeProduct)(null);

        try {
            ($this->placeCheque)(1_000_000, items: [[$this->product, 1], [$plain, 1]]);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::CHEQUE_PRICE_MISSING)
                ->and($e->meta['items'])->toBe([$plain->name]);
        }

        expect(Order::query()->count())->toBe(0);
    });

    it('rejects a portion above the order total, below one, or above the available limit', function (): void {
        $total = 2_400_000;

        foreach ([$total + 1, 0] as $bad) {
            expect(fn () => ($this->placeCheque)($bad))->toThrow(ApiException::class);
        }

        $this->level->update(['cheque_limit_rial' => 1_000_000]);

        try {
            ($this->placeCheque)(1_000_001);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::CHEQUE_LIMIT_EXCEEDED)
                ->and($e->meta['max_cheque_portion_rial'])->toBe(1_000_000);
        }

        expect(Order::query()->count())->toBe(0);
    });

    it('refuses an ineligible customer with the machine-readable reason', function (): void {
        $this->group->update(['allow_cheque' => false]);

        try {
            ($this->placeCheque)(1_000_000);
            $this->fail('should be refused');
        } catch (ApiException $e) {
            expect($e->errorCode)->toBe(ErrorCode::CHEQUE_NOT_ALLOWED)
                ->and($e->meta['reason'])->toBe('group_not_allowed');
        }
    });

    it('keeps a cash order exactly as before', function (): void {
        $order = ($this->place)(PaymentType::Cash);

        expect($order->payment_mode)->toBe(PaymentType::Cash)
            ->and($order->cheque_portion_rial)->toBe(0)
            ->and($order->cheque_max_days)->toBeNull()
            ->and($order->total_rial)->toBe(2_000_000 + $order->shipping_rial)
            ->and($order->lines->first()->price_type)->toBe(PaymentType::Cash)
            ->and($order->lines->first()->unit_price_rial)->toBe(1_000_000)
            ->and(($this->exposure)())->toBe(0);

        expect(fn () => ($this->place)(PaymentType::Cash, 100))->toThrow(ApiException::class);
    });
});

describe('reservation', function (): void {
    it('exhausts the limit across sequential orders', function (): void {
        $this->level->update(['cheque_limit_rial' => 2_000_000]);

        ($this->placeCheque)(1_500_000);

        expect(($this->exposure)())->toBe(1_500_000)
            ->and(($this->eligibility)()->availableLimitRial)->toBe(500_000);

        expect(fn () => ($this->placeCheque)(600_000))->toThrow(ApiException::class);

        ($this->placeCheque)(500_000);

        expect(($this->eligibility)()->reason)->toBe(ChequeBlockReason::NoLimit)
            ->and(Order::query()->count())->toBe(2);
    });

    it('takes the customer row lock before it creates the order', function (): void {
        DB::enableQueryLog();

        ($this->placeCheque)(1_000_000);

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower((string) $q));
        DB::disableQueryLog();

        $lock = $queries->search(fn ($q) => str_contains($q, 'from "customers"') && str_contains($q, 'for update'));
        $insert = $queries->search(fn ($q) => str_starts_with($q, 'insert into "orders"'));

        expect($lock)->not->toBeFalse()
            ->and($insert)->not->toBeFalse()
            ->and($lock)->toBeLessThan($insert);
    });

    it('does not reserve twice when the same idempotency key is replayed', function (): void {
        $this->level->update(['cheque_limit_rial' => 2_000_000]);

        $first = ($this->placeCheque)(1_500_000, 'key-1');
        $again = ($this->placeCheque)(1_500_000, 'key-1');

        expect($again->id)->toBe($first->id)
            ->and(Order::query()->count())->toBe(1)
            ->and(($this->exposure)())->toBe(1_500_000);
    });
});

describe('automatic cheque portion', function (): void {
    beforeEach(function (): void {
        $this->placeAuto = fn (?string $key = null, ?array $items = null, ?int $portion = null): Order => app(PlaceOrder::class)(
            cart: ($this->fillCart)($items),
            customer: $this->customer->fresh(),
            idempotencyKey: $key,
            paymentMode: PaymentType::Cheque,
            chequePortionRial: $portion,
        );
    });

    it('makes the order cheque-only when the whole total fits the limit', function (): void {
        $order = ($this->placeAuto)();

        expect($order->total_rial)->toBe(2_400_000)
            ->and($order->cheque_portion_rial)->toBe(2_400_000)
            ->and($order->cashPortionRial())->toBe(0)
            ->and($order->isChequeOnly())->toBeTrue();
    });

    it('takes the available limit as the cheque portion and leaves the rest as cash', function (): void {
        // ۱۰ عدد × ۱٫۲ میلیون = ۱۲ میلیون، سقف ۱۰ میلیون. سود فقط روی
        // ۱۰ از ۱۲ است: نقد ۱۰ میلیون + ۲ میلیون × ۱۰/۱۲ ≈ ۱۱٫۶۷ میلیون.
        $order = ($this->placeAuto)(items: [[$this->product, 10]]);

        expect($order->total_rial)->toBe(11_666_670)
            ->and($order->cheque_portion_rial)->toBe(10_000_000)
            ->and($order->cashPortionRial())->toBe(1_666_670)
            ->and($order->isChequeOnly())->toBeFalse();
    });

    it('uses what is left of the limit, not the full limit', function (): void {
        ($this->placeCheque)(7_000_000, items: [[$this->product, 10]]);

        $order = ($this->placeAuto)(items: [[$this->product, 5]]);

        // ۶ میلیون چکی با سقف ۳ میلیون: نیمی از سود (۵ + ۰٫۵ = ۵٫۵ میلیون)
        expect($order->cheque_portion_rial)->toBe(3_000_000)
            ->and($order->cashPortionRial())->toBe(2_500_000);
    });

    it('still rejects an explicit portion out of range', function (): void {
        expect(fn () => ($this->placeAuto)(portion: 2_400_001))->toThrow(ApiException::class)
            ->and(fn () => ($this->placeAuto)(portion: 0))->toThrow(ApiException::class);
    });

    it('returns the same order when an auto-portion request is replayed', function (): void {
        $first = ($this->placeAuto)('auto-1');
        $again = ($this->placeAuto)('auto-1');

        expect($again->id)->toBe($first->id)
            ->and(Order::query()->count())->toBe(1)
            ->and(($this->exposure)())->toBe(2_400_000);
    });
});

describe('exposure lifecycle', function (): void {
    it('is released when the order is cancelled', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        expect(($this->exposure)())->toBe(1_000_000);

        app(AdvanceStage::class)($order, OrderStage::Cancelled, note: 'آزمون');

        expect(($this->exposure)())->toBe(0);
    });

    it('is released when the cheque clears', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        $cheque = ($this->payCheque)($order, 1_000_000);

        // چک در انتظار/تأییدشده و پاس‌نشده هنوز رزرو است.
        expect(($this->exposure)())->toBe(1_000_000);

        app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Deposited);
        expect(($this->exposure)())->toBe(1_000_000);

        app(UpdateChequeStatus::class)($cheque->fresh(), ChequeStatus::Cleared);
        expect(($this->exposure)())->toBe(0);
    });

    it('keeps the amount reserved when the cheque bounces', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        ($this->bounce)(($this->payCheque)($order, 1_000_000));

        expect(($this->exposure)())->toBe(1_000_000);
    });

    it('releases a bounced amount once the order is settled with cash', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        ($this->bounce)(($this->payCheque)($order, 1_000_000));

        ($this->receipt)($order, $order->fresh()->outstandingRial());

        expect(($this->exposure)())->toBe(0);
    });

    it('does not let cash eat the cheque portion, so the reservation stays', function (): void {
        $order = ($this->placeCheque)(1_000_000);

        expect(fn () => ($this->receipt)($order, $order->total_rial))->toThrow(ApiException::class);

        ($this->receipt)($order, $order->cashPortionRial());

        expect(($this->exposure)())->toBe(1_000_000);
    });

    it('still counts a delivered order whose cheque has not cleared', function (): void {
        $order = ($this->placeCheque)(1_000_000);
        ($this->payCheque)($order, 1_000_000);
        ($this->receipt)($order, $order->fresh()->outstandingRial());

        Order::query()->whereKey($order->id)->update(['stage' => OrderStage::Delivered]);

        expect(($this->exposure)())->toBe(1_000_000);
    });

    it('counts the unwritten portion only up to the remaining debt', function (): void {
        $order = ($this->placeCheque)(1_000_000);

        // سهم نقدی پرداخت شد؛ سهم چکی هنوز ۱ میلیون است و برابر بدهی.
        ($this->receipt)($order, $order->cashPortionRial());
        expect(app(ChequeExposure::class)->forOrder($order->fresh()))->toBe(
            min(1_000_000, $order->fresh()->outstandingRial()),
        );
    });
});

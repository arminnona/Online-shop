<?php

declare(strict_types=1);

use App\Domain\Pricing\CheckPurchaseLimits;
use App\Domain\Pricing\MonthlyPurchaseTally;
use App\Exceptions\ApiException;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Support\ErrorCode;
use App\Support\JalaliMonth;
use App\Support\Settings;
use Database\Seeders\CustomerGroupSeeder;
use Database\Seeders\UnitSeeder;
use Illuminate\Database\Eloquent\Model;

/**
 * سقف خرید: حداقل، مضرب، سقف هر سفارش و سقف ماهانه شمسی.
 *
 * @see docs/SPEC.md بخش ۸
 */
beforeEach(function (): void {
    $this->seed(CustomerGroupSeeder::class);
    $this->seed(UnitSeeder::class);

    $this->group = CustomerGroup::default();
    $this->product = Product::factory()->create();
});

/**
 * سابقه خرید ساختگی.
 *
 * بخش سفارش هنوز ساخته نشده، پس پیاده‌سازی واقعی `MonthlyPurchaseTally`
 * وجود ندارد. قاعده سقف با همین جایگزین کامل تست می‌شود و وقتی سفارش
 * آمد، فقط اتصال عوض می‌شود.
 */
function tallyOf(int $quantity): MonthlyPurchaseTally
{
    return new class($quantity) implements MonthlyPurchaseTally
    {
        public function __construct(private int $quantity) {}

        public function quantityFor(Model $item, int $customerId, JalaliMonth $month): int
        {
            return $this->quantity;
        }
    };
}

function checkerWithHistory(int $alreadyBought = 0): CheckPurchaseLimits
{
    return new CheckPurchaseLimits(tallyOf($alreadyBought), app(Settings::class));
}

/** @param array<string, int|null> $values */
function limitOf(Product $product, CustomerGroup $group, array $values): void
{
    $product->purchaseLimits()->create([...$values, 'group_id' => $group->id]);
}

it('allows anything when there is no limit row', function (): void {
    checkerWithHistory()->check($this->product, 9_999, $this->group->id);
})->throwsNoExceptions();

it('treats a row with every column empty as no limit', function (): void {
    limitOf($this->product, $this->group, [
        'min_qty' => null,
        'max_per_order' => null,
        'max_per_month' => null,
        'step' => null,
    ]);

    checkerWithHistory()->check($this->product, 9_999, $this->group->id);
})->throwsNoExceptions();

it('rejects a quantity under the minimum and names the minimum', function (): void {
    limitOf($this->product, $this->group, ['min_qty' => 5]);

    expect(fn () => checkerWithHistory()->check($this->product, 4, $this->group->id))
        ->toThrow(function (ApiException $e): void {
            expect($e->errorCode)->toBe(ErrorCode::LIMIT_MIN_QTY);
            expect($e->getMessage())->toContain('5');
        });
});

it('accepts exactly the minimum', function (): void {
    limitOf($this->product, $this->group, ['min_qty' => 5]);

    checkerWithHistory()->check($this->product, 5, $this->group->id);
})->throwsNoExceptions();

it('rejects a quantity that is not a multiple of the step and suggests both neighbours', function (): void {
    limitOf($this->product, $this->group, ['step' => 12]);

    expect(fn () => checkerWithHistory()->check($this->product, 20, $this->group->id))
        ->toThrow(function (ApiException $e): void {
            expect($e->errorCode)->toBe(ErrorCode::LIMIT_STEP_MISMATCH);
            // «۱۲ یا ۲۴»: فقط گفتن «مضرب ۱۲» کمکی به کسی که ۲۰ زده نمی‌کند.
            expect($e->getMessage())->toContain('12 یا 24');
        });
});

/**
 * زیر اولین مضرب، پیشنهاد **یک** عدد است نه دو.
 *
 * پیشنهاد «۰ یا ۱۰» به مشتری می‌گفت می‌تواند صفر عدد بخرد.
 */
it('suggests only the upper multiple below the first step', function (): void {
    limitOf($this->product, $this->group, ['step' => 10]);

    expect(fn () => checkerWithHistory()->check($this->product, 3, $this->group->id))
        ->toThrow(function (ApiException $e): void {
            expect($e->getMessage())->toContain('10');
            expect($e->getMessage())->not->toContain('0 یا');
        });
});

it('rejects more than the per order maximum', function (): void {
    limitOf($this->product, $this->group, ['max_per_order' => 40]);

    expect(fn () => checkerWithHistory()->check($this->product, 41, $this->group->id))
        ->toThrow(fn (ApiException $e) => expect($e->errorCode)->toBe(ErrorCode::LIMIT_PER_ORDER_EXCEEDED));

    checkerWithHistory()->check($this->product, 40, $this->group->id);
});

it('counts what the customer already bought this jalali month', function (): void {
    limitOf($this->product, $this->group, ['max_per_month' => 100]);

    // ۷۰ خریده؛ ۳۰ مانده.
    $checker = checkerWithHistory(alreadyBought: 70);

    $checker->check($this->product, 30, $this->group->id, customerId: 1);

    expect(fn () => $checker->check($this->product, 31, $this->group->id, customerId: 1))
        ->toThrow(function (ApiException $e): void {
            expect($e->errorCode)->toBe(ErrorCode::LIMIT_MONTHLY_EXCEEDED);
            // پیام عدد باقیمانده و نام ماه شمسی را می‌گوید.
            expect($e->getMessage())->toContain('30');
            expect($e->getMessage())->toContain(JalaliMonth::containing()->label());
        });
});

it('says the monthly quota is used up rather than offering zero more', function (): void {
    limitOf($this->product, $this->group, ['max_per_month' => 10]);

    expect(fn () => checkerWithHistory(alreadyBought: 10)->check($this->product, 1, $this->group->id, customerId: 1))
        ->toThrow(fn (ApiException $e) => expect($e->getMessage())->toContain('تمام شده'));
});

/**
 * مهمان سابقه ماهانه ندارد ولی سقف ماهانه‌اش بی‌نهایت نیست.
 */
it('applies the monthly cap to a guest as a full fresh quota', function (): void {
    limitOf($this->product, $this->group, ['max_per_month' => 10]);

    $checker = checkerWithHistory(alreadyBought: 999);

    $checker->check($this->product, 10, $this->group->id, customerId: null);

    expect(fn () => $checker->check($this->product, 11, $this->group->id, customerId: null))
        ->toThrow(ApiException::class);
});

it('reports the remaining allowance as the tightest of the caps', function (): void {
    limitOf($this->product, $this->group, ['max_per_order' => 40, 'max_per_month' => 100]);

    $checker = checkerWithHistory(alreadyBought: 70);

    // سقف سفارش ۴۰ است ولی فقط ۳۰ از سهمیه ماه مانده → ۳۰.
    expect($checker->remainingFor($this->product, $this->group->id, 1))->toBe(30);

    // بی‌سابقه: تنگ‌ترین سقف، سقف سفارش است.
    expect(checkerWithHistory()->remainingFor($this->product, $this->group->id, 1))->toBe(40);
});

it('reports no remaining limit when only a minimum or step is set', function (): void {
    limitOf($this->product, $this->group, ['min_qty' => 5, 'step' => 5]);

    // حداقل و مضرب، سقف نیستند: عدد باقیمانده ندارند.
    expect(checkerWithHistory()->remainingFor($this->product, $this->group->id))->toBeNull();
});

it('uses the limit row of the customer group, not another group', function (): void {
    $other = CustomerGroup::factory()->create();

    limitOf($this->product, $other, ['max_per_order' => 2]);

    // گروه خودش ردیفی ندارد → بدون محدودیت.
    checkerWithHistory()->check($this->product, 500, $this->group->id);

    expect(fn () => checkerWithHistory()->check($this->product, 3, $other->id))
        ->toThrow(ApiException::class);
});

it('keeps package components out of product limits by default', function (): void {
    expect(checkerWithHistory()->countsPackageComponents())->toBeFalse();

    app(Settings::class)->set('limits.count_package_components', true);

    expect(checkerWithHistory()->countsPackageComponents())->toBeTrue();
});

<?php

declare(strict_types=1);

use App\Domain\Inventory\OwnerType;
use App\Domain\Ordering\LineAccounting;
use App\Models\Owner;
use App\Support\Money;

/*
|--------------------------------------------------------------------------
| سود، کارمزد و اعتبار یک ردیف سفارش
|--------------------------------------------------------------------------
| بدون دیتابیس: `LineAccounting` چیزی نمی‌خواند و نمی‌نویسد. مالک‌ها با
| `new Owner` ساخته می‌شوند و ذخیره نمی‌شوند.
|
| ستون اصلی این فایل، **مثال کامل ACCOUNTING §۵ و §۶** است؛ عددها از
| همان سند آمده‌اند و اگر یکی عوض شود، یعنی یا سند یا کد عوض شده.
|
| @see docs/ACCOUNTING.md بخش ۵ و ۶
*/

/** مالکِ ساخته‌نشده، فقط برای حساب. */
function owner(int $id, OwnerType $type, int $commissionBp = 0, int $coreShareBp = 0): Owner
{
    $owner = new Owner([
        'name' => "مالک {$id}",
        'type' => $type,
        'commission_rate_bp' => $commissionBp,
        'core_share_bp' => $coreShareBp,
    ]);

    $owner->id = $id;

    return $owner;
}

/*
|--------------------------------------------------------------------------
| مثال کامل سند
|--------------------------------------------------------------------------
| پکیج «۵ نوار + ۱ دستگاه» به قیمت جشنواره ۱۰,۸۰۰,۰۰۰ ریال.
|   • سهم نوارها ۴,۵۰۰,۰۰۰ (هر واحد ۹۰۰,۰۰۰) — معاف از مالیات
|   • سهم دستگاه ۶,۳۰۰,۰۰۰ → net = ۵,۷۲۷,۲۷۰ با ۱۰٪ مالیات
|   • ۳ نوار مال سارا (اصلی ۶۰٪، خرید ۶۰۰,۰۰۰)
|   • ۲ نوار مال رضا (عادی ۲۰٪، خرید ۶۰۰,۰۰۰)
|   • دستگاه مال علی (اصلی ۴۰٪، خرید ۴,۵۰۰,۰۰۰)
|
| مبالغ سند به تومان است و اینجا ریال.
|
| **توجه:** عددهای این تست با «تومانِ سند × ۱۰» مو‌به‌مو یکی نیستند و
| نباید باشند: گرد کردن مالیات در سامانه سرِ **ریال** انجام می‌شود، نه
| سرِ تومان. سهم دستگاه در سند ۵۷۲,۷۲۷ تومان است و در ریال ۵,۷۲۷,۲۷۳ —
| سه ریال بیشتر از ۵,۷۲۷,۲۷۰. همین سه ریال در سود و هزینه اعتبار هم
| دیده می‌شود. کنترل جمع سند با هر دو برقرار است و جداگانه تست شده.
*/
function sheetExample(): array
{
    $sara = owner(1, OwnerType::Core, coreShareBp: 6000);
    $reza = owner(2, OwnerType::Regular, commissionBp: 2000);
    $ali = owner(3, OwnerType::Core, coreShareBp: 4000);

    return [
        'owners' => [1 => $sara, 2 => $reza, 3 => $ali],
        'core' => [$sara, $ali],

        // جزء ۰: پنج نوار، معاف → net هر واحد = gross هر واحد
        // جزء ۱: یک دستگاه، مشمول → net = round(6,300,000 × 100/110)
        'perUnitNet' => [
            0 => array_fill(0, 5, 900_000),
            1 => [Money::splitVat(6_300_000, 1000)['net']],
        ],

        'allocations' => [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 11, 'qty' => 3, 'unit_cost_rial' => 600_000],
            ['share_index' => 0, 'owner_id' => 2, 'stock_lot_id' => 12, 'qty' => 2, 'unit_cost_rial' => 600_000],
            ['share_index' => 1, 'owner_id' => 3, 'stock_lot_id' => 13, 'qty' => 1, 'unit_cost_rial' => 4_500_000],
        ],
    ];
}

it('matches the worked example in the accounting document', function (): void {
    $sheet = sheetExample();

    $result = (new LineAccounting)->compute(
        allocations: $sheet['allocations'],
        perUnitNet: $sheet['perUnitNet'],
        owners: $sheet['owners'],
        coreOwners: $sheet['core'],
        // درصد اعتبار مشتری ۵٪ و سقف اعتبار پکیج ۳۰,۰۰۰ تومان
        creditRateBp: 500,
        creditCapPerUnitRial: 300_000,
        cappedQty: 1,
    );

    $byOwner = collect($result->ownerShares)->keyBy('owner_id');

    // ─── سود هر مالک، پیش از اعتبار ─────────────────────────────────
    expect($byOwner[1]['profit_rial'])->toBe(900_000)      // سارا
        ->and($byOwner[3]['profit_rial'])->toBe(1_227_273) // علی
        ->and($byOwner[2]['profit_rial'])->toBe(600_000);  // رضا

    // ─── کارمزد: رضا ۲۰٪ از سودش می‌دهد ────────────────────────────
    expect($byOwner[2]['commission_paid_rial'])->toBe(120_000);

    // و بین شرکای اصلی به درصد سهم تقسیم می‌شود: ۶۰٪ و ۴۰٪
    expect($byOwner[1]['commission_share_rial'])->toBe(72_000)
        ->and($byOwner[3]['commission_share_rial'])->toBe(48_000);

    // ─── استخر اعتبار ──────────────────────────────────────────────
    expect($byOwner[1]['pool_share_rial'])->toBe(972_000)
        ->and($byOwner[3]['pool_share_rial'])->toBe(1_275_273)
        ->and($result->corePoolRial)->toBe(2_247_273);

    // ─── اعتبار: سقف کالا برنده است، نه درصد مشتری ─────────────────
    // ۵٪ از net ردیف می‌شد ۵۱۱,۳۶۳ ولی سقف ۳۰۰,۰۰۰ است.
    expect($result->lineNetRial)->toBe(10_227_273)
        ->and($result->earnedCreditRial)->toBe(300_000);

    // ─── هزینه اعتبار، به نسبت سهم از استخر ────────────────────────
    expect($byOwner[1]['credit_cost_rial'])->toBe(129_757)
        ->and($byOwner[3]['credit_cost_rial'])->toBe(170_243)
        // شریک عادی هیچ‌وقت هزینه اعتبار نمی‌دهد
        ->and($byOwner[2]['credit_cost_rial'])->toBe(0);

    // ─── سود نهایی ─────────────────────────────────────────────────
    expect($byOwner[1]['final_profit_rial'])->toBe(842_243)
        ->and($byOwner[3]['final_profit_rial'])->toBe(1_105_030)
        ->and($byOwner[2]['final_profit_rial'])->toBe(480_000);
});

it('keeps the control sum of the worked example', function (): void {
    // کنترل جمع سند: سهم‌ها + مالیات = مبلغ ردیف
    $sheet = sheetExample();

    $deviceVat = Money::splitVat(6_300_000, 1000)['vat'];

    $result = (new LineAccounting)->compute(
        $sheet['allocations'], $sheet['perUnitNet'], $sheet['owners'],
        $sheet['core'], 500, 300_000, 1,
    );

    expect($result->lineNetRial + $deviceVat)->toBe(10_800_000);
});

it('gives the whole credit cost back to the partners it came from', function (): void {
    // جمع هزینه اعتبار باید **دقیقاً** برابر اعتبار کسب‌شده باشد؛ یک
    // ریال اختلاف یعنی جایی پول ساخته یا گم شده است.
    $sheet = sheetExample();

    $result = (new LineAccounting)->compute(
        $sheet['allocations'], $sheet['perUnitNet'], $sheet['owners'],
        $sheet['core'], 500, 300_000, 1,
    );

    $charged = array_sum(array_column($result->ownerShares, 'credit_cost_rial'));

    expect($charged)->toBe($result->earnedCreditRial);
});

/*
|--------------------------------------------------------------------------
| قاعده‌های تکی
|--------------------------------------------------------------------------
*/

it('charges no commission on a loss', function (): void {
    // فروش زیر قیمت خرید: زیان کامل به حساب خود مالک، بی کارمزد.
    $reza = owner(1, OwnerType::Regular, commissionBp: 2000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 900_000],
        ],
        perUnitNet: [[500_000]],
        owners: [1 => $reza],
        coreOwners: [],
        creditRateBp: 500,
        creditCapPerUnitRial: 100_000,
        cappedQty: 1,
    );

    expect($result->allocations[0]['profit_rial'])->toBe(-400_000)
        ->and($result->allocations[0]['commission_rial'])->toBe(0)
        ->and($result->ownerShares[0]['final_profit_rial'])->toBe(-400_000);
});

it('gives no credit when the item has no cap', function (): void {
    // سقف خالی یعنی صفر، نه بی‌نهایت: اعتبار دادن تصمیم آگاهانه است.
    $core = owner(1, OwnerType::Core, coreShareBp: 10_000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 100_000],
        ],
        perUnitNet: [[1_000_000]],
        owners: [1 => $core],
        coreOwners: [$core],
        creditRateBp: 500,
        creditCapPerUnitRial: null,
        cappedQty: 1,
    );

    expect($result->earnedCreditRial)->toBe(0)
        ->and($result->ownerShares[0]['credit_cost_rial'])->toBe(0);
});

it('never lets the credit exceed the core partners profit', function (): void {
    /*
     | قاعده «بدون ضرر»: درصد مشتری و سقف کالا هر دو بزرگ‌اند، ولی سود
     | شرکای اصلی کم است. اعتبار روی همان سود بریده می‌شود.
     */
    $core = owner(1, OwnerType::Core, coreShareBp: 10_000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 980_000],
        ],
        perUnitNet: [[1_000_000]],
        owners: [1 => $core],
        coreOwners: [$core],
        creditRateBp: 5000,
        creditCapPerUnitRial: 10_000_000,
        cappedQty: 1,
    );

    // سود ۲۰,۰۰۰ است، پس اعتبار هم همان و نه بیشتر.
    expect($result->corePoolRial)->toBe(20_000)
        ->and($result->earnedCreditRial)->toBe(20_000)
        // و سود نهایی صفر می‌شود، نه منفی.
        ->and($result->ownerShares[0]['final_profit_rial'])->toBe(0);
});

it('pays a core partner a commission share even with no stock in the line', function (): void {
    /*
     | کارمزد درآمد کسب‌وکار است، نه درآمد کالا. شریک اصلی‌ای که در این
     | ردیف هیچ واحدی نداشت هم سهمش را می‌گیرد — با تعداد صفر.
     */
    $regular = owner(1, OwnerType::Regular, commissionBp: 2000);
    $absentCore = owner(2, OwnerType::Core, coreShareBp: 10_000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 500_000],
        ],
        perUnitNet: [[1_000_000]],
        owners: [1 => $regular, 2 => $absentCore],
        coreOwners: [$absentCore],
        creditRateBp: 0,
        creditCapPerUnitRial: null,
        cappedQty: 1,
    );

    $core = collect($result->ownerShares)->firstWhere('owner_id', 2);

    expect($core['qty'])->toBe(0)
        ->and($core['commission_share_rial'])->toBe(100_000)
        ->and($core['final_profit_rial'])->toBe(100_000);
});

it('keeps the commission with the shop when there is no core partner', function (): void {
    // جایگزینش — دادنش به شرکای عادی — یعنی کسی که کارمزد داده همان را
    // پس بگیرد.
    $regular = owner(1, OwnerType::Regular, commissionBp: 2000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 500_000],
        ],
        perUnitNet: [[1_000_000]],
        owners: [1 => $regular],
        coreOwners: [],
        creditRateBp: 0,
        creditCapPerUnitRial: null,
        cappedQty: 1,
    );

    expect($result->ownerShares)->toHaveCount(1)
        ->and($result->ownerShares[0]['commission_paid_rial'])->toBe(100_000)
        ->and($result->ownerShares[0]['commission_share_rial'])->toBe(0)
        ->and($result->corePoolRial)->toBe(0);
});

it('slices the per-unit net list instead of multiplying an average', function (): void {
    /*
     | ۱۰۰۰ ریال بین ۳ واحد: ۳۳۴ و ۳۳۳ و ۳۳۳. دو مالک که ۱ و ۲ واحد
     | می‌گیرند باید ۳۳۴ و ۶۶۶ بگیرند و جمعشان دقیقاً ۱۰۰۰ شود. ضرب در
     | میانگین، یک ریال گم می‌کرد.
     */
    $a = owner(1, OwnerType::Core, coreShareBp: 5000);
    $b = owner(2, OwnerType::Core, coreShareBp: 5000);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 0],
            ['share_index' => 0, 'owner_id' => 2, 'stock_lot_id' => 2, 'qty' => 2, 'unit_cost_rial' => 0],
        ],
        perUnitNet: [Money::split(1000, [1, 1, 1])],
        owners: [1 => $a, 2 => $b],
        coreOwners: [$a, $b],
        creditRateBp: 0,
        creditCapPerUnitRial: null,
        cappedQty: 3,
    );

    expect($result->allocations[0]['net_share_rial'])->toBe(334)
        ->and($result->allocations[1]['net_share_rial'])->toBe(666)
        ->and($result->lineNetRial)->toBe(1000);
});

it('splits the commission equally when no core share is configured yet', function (): void {
    // پیکربندی نیمه‌کاره نباید ریالی را گم کند.
    $regular = owner(1, OwnerType::Regular, commissionBp: 1000);
    $a = owner(2, OwnerType::Core);
    $b = owner(3, OwnerType::Core);

    $result = (new LineAccounting)->compute(
        allocations: [
            ['share_index' => 0, 'owner_id' => 1, 'stock_lot_id' => 1, 'qty' => 1, 'unit_cost_rial' => 0],
        ],
        perUnitNet: [[1000]],
        owners: [1 => $regular, 2 => $a, 3 => $b],
        coreOwners: [$a, $b],
        creditRateBp: 0,
        creditCapPerUnitRial: null,
        cappedQty: 1,
    );

    $shares = collect($result->ownerShares)->keyBy('owner_id');

    expect($shares[1]['commission_paid_rial'])->toBe(100)
        ->and($shares[2]['commission_share_rial'] + $shares[3]['commission_share_rial'])->toBe(100);
});

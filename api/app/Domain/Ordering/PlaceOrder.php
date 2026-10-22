<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Catalog\PackageShares;
use App\Domain\Inventory\OwnerType;
use App\Domain\Inventory\ReserveStock;
use App\Domain\Loyalty\ChequeBlockReason;
use App\Domain\Loyalty\ChequeEligibility;
use App\Domain\Payments\PaymentDocument;
use App\Domain\Payments\SubmitCheques;
use App\Domain\Pricing\ChequePlan;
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
use App\Models\User;
use App\Support\ErrorCode;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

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
 * **سفارش چکی** (`PaymentType::Cheque`): کل سبد با قیمت چکیِ «تاریخ تسویه»
 * حساب می‌شود (رأس — `ChequeTerms`) و «سهم چکی» از سقف چک مشتری رزرو
 * می‌شود. اهلیت و سقف باقی‌مانده **بعد از قفل ردیف مشتری** سنجیده می‌شود،
 * تا دو سفارش هم‌زمان هر دو از سقف رد نشوند. ترتیب قفل همه‌جا: مشتری، بعد
 * سفارش. چک‌هایی که مشتری در صفحهٔ پرداخت داده، در همین تراکنش ساخته
 * می‌شوند (`SubmitCheques`).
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
        private readonly ChequeQuote $quote,
        private readonly SubmitCheques $submitCheques,
    ) {}

    /**
     * @param  int|null  $chequeTermDays  تاریخ تسویه (رأس) سفارش چکی؛ null یعنی سقف سبد
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques  چک‌های صفحهٔ پرداخت؛ خالی یعنی مشتری بعداً از حسابش چک می‌دهد
     * @param  OrderOverride|null  $by  کارمندی که به‌جای مشتری ثبت می‌کند (و شاید اجازهٔ عبور از حد استاندارد چک دارد)
     * @param  bool  $asChosen  هر ردیف با حالتی که مشتری در سبد برایش انتخاب کرده (فروشگاه)؛ نوع پرداخت، سهم و
     *                          رأس را سیستم از ردیف‌ها درمی‌آورد و `$paymentMode`، `$chequePortionRial` و
     *                          `$chequeTermDays` نادیده گرفته می‌شوند
     */
    public function __invoke(
        Cart $cart,
        Customer $customer,
        ?Address $address = null,
        ?string $note = null,
        ?string $idempotencyKey = null,
        PaymentType $paymentMode = PaymentType::Cash,
        ?int $chequePortionRial = null,
        ?int $chequeTermDays = null,
        array $cheques = [],
        ?OrderOverride $by = null,
        bool $asChosen = false,
    ): Order {
        // فایل‌های عکس چک؛ اگر تراکنش برگردد پاک می‌شوند.
        $written = [];

        try {
            return $this->place($cart, $customer, $address, $note, $idempotencyKey, $paymentMode, $chequePortionRial, $chequeTermDays, $cheques, $written, $by, $asChosen);
        } catch (Throwable $exception) {
            Storage::disk(PaymentDocument::DISK)->delete($written);

            throw $exception;
        }
    }

    /**
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @param  list<string>  $written
     */
    private function place(
        Cart $cart,
        Customer $customer,
        ?Address $address,
        ?string $note,
        ?string $idempotencyKey,
        PaymentType $paymentMode,
        ?int $chequePortionRial,
        ?int $chequeTermDays,
        array $cheques,
        array &$written,
        ?OrderOverride $by,
        bool $asChosen = false,
    ): Order {
        // تلاش دوباره فقط برای بن‌بست (deadlock) دیتابیس.
        return DB::transaction(function () use ($cart, $customer, $address, $note, $idempotencyKey, $paymentMode, $chequePortionRial, $chequeTermDays, $cheques, &$written, $by, $asChosen): Order {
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
            $lines = $asChosen
                ? $this->contents->chosenLines($cart, $customer)
                : $this->contents->lines($cart, $customer, $paymentMode, $chequeTermDays);
            $totals = $this->contents->totals($lines);

            $this->assertPlaceable($lines, $totals);

            // سهم چکی، تاریخ تسویه و دورترین چک؛ برای سفارش نقدی صفر و null. سهم را
            // سیستم حساب می‌کند (`min(مبلغ سفارش، سقف باقی‌مانده)`) مگر مقدار صریح
            // بیاید. اگر سقف کل سفارش را نپوشاند، ردیف‌ها با سود کمتر دوباره حساب می‌شوند.
            $terms = $asChosen
                ? $this->chosenTerms($cart, $customer, $lines, $totals)
                : $this->assertChequeOrder($cart, $customer, $lines, $totals, $paymentMode, $chequePortionRial, $chequeTermDays, $by);
            $paymentMode = $terms['mode'] ?? $paymentMode;
            $lines = $terms['lines'];
            $totals = $terms['totals'];
            $portion = $terms['portion'];

            if ($cheques !== []) {
                if ($paymentMode !== PaymentType::Cheque) {
                    throw ApiException::unprocessable(
                        ErrorCode::VALIDATION_FAILED,
                        'سفارش نقدی چک نمی‌گیرد.',
                        ['cheques' => ['برای سفارش نقدی چک نفرستید.']],
                    );
                }

                $terms['notes'] = [...$terms['notes'], ...$this->submitCheques->validate(
                    $cheques, $portion, (int) $terms['term_days'], (int) $terms['standard_single_max_days'],
                    null, $by?->exceed === true,
                )];
            }

            $notes = array_values(array_unique($terms['notes']));

            if ($notes !== [] && $by?->confirmed !== true) {
                throw $this->unconfirmed($notes);
            }

            $this->lockStockLots($lines);

            $order = $this->createOrder(
                $customer, $address, $note, $totals, $idempotencyKey,
                $paymentMode, $portion, $terms['single_max_days'], $terms['term_days'],
                $by, $notes,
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
                'note' => $by === null ? 'ثبت سفارش توسط مشتری' : 'ثبت سفارش توسط کارمند به‌جای مشتری',
                'user_id' => $by?->userId,
            ]);

            if ($cheques !== []) {
                $this->submitCheques->create($order, $cheques, $by === null ? $customer->user_id : $by->userId, $written);

                // چک‌ها در صف بررسی‌اند؛ سفارش هم.
                if ($order->stage->canMoveTo(OrderStage::PaymentReview)) {
                    $from = $order->stage;
                    $order->update(['stage' => OrderStage::PaymentReview]);

                    OrderStageChange::query()->create([
                        'order_id' => $order->id,
                        'from_stage' => $from,
                        'to_stage' => OrderStage::PaymentReview,
                        'note' => 'ثبت چک‌ها در صفحهٔ پرداخت',
                    ]);
                }
            }

            // سبد خالی می‌شود، نه حذف: مشتری همان سبد را برای خرید بعدی
            // دارد و توکن مهمانش هم معتبر می‌ماند.
            $cart->items()->delete();
            $cart->touchActivity();

            if ($by !== null) {
                activity('order')
                    ->performedOn($order)
                    ->causedBy(User::query()->find($by->userId))
                    ->event('placed_for_customer')
                    ->withProperties(['beyond_standard' => $notes !== [], 'notes' => $notes])
                    ->log('placed_for_customer');
            }

            return $order->load(['lines.shares', 'lines.allocations', 'lines.ownerShares']);
        }, 3);
    }

    /**
     * @param  list<string>  $notes
     */
    private function unconfirmed(array $notes): ApiException
    {
        return ApiException::unprocessable(
            ErrorCode::BEYOND_STANDARD_UNCONFIRMED,
            'این سفارش از حد استاندارد چک گذشته و تأیید نشده است: '.implode(' ', $notes),
            ['confirm' => ['عبور از حد استاندارد باید تأیید شود.']],
            ['notes' => $notes],
        );
    }

    /**
     * پیش‌نمایش ثبت سفارش برای مشتری: همان قاعده‌ها، بدون هیچ نوشتن.
     *
     * قفل نمی‌گیرد و خطای قاعده را پرتاب می‌کند؛ کنترلر آن را به‌شکل پیام برمی‌گرداند.
     *
     * @param  list<array{amount_rial: int, due_date: string, sayad_id: string, bank: string, number?: string|null, image?: UploadedFile|null}>  $cheques
     * @return array{lines: list<CartLine>, totals: array<string, mixed>, portion: int, term_days: int|null, single_max_days: int|null, standard_single_max_days: int|null, notes: list<string>, markup_percent: float|null}
     */
    public function preview(
        Cart $cart,
        Customer $customer,
        PaymentType $paymentMode,
        ?int $chequePortionRial,
        ?int $chequeTermDays,
        array $cheques,
        ?OrderOverride $by,
    ): array {
        $lines = $this->contents->lines($cart, $customer, $paymentMode, $chequeTermDays);
        $totals = $this->contents->totals($lines);

        $terms = $this->assertChequeOrder($cart, $customer, $lines, $totals, $paymentMode, $chequePortionRial, $chequeTermDays, $by);

        if ($cheques !== [] && $paymentMode === PaymentType::Cheque) {
            $terms['notes'] = [...$terms['notes'], ...$this->submitCheques->validate(
                $cheques, $terms['portion'], (int) $terms['term_days'], (int) $terms['standard_single_max_days'],
                null, $by?->exceed === true,
            )];
        }

        $terms['notes'] = array_values(array_unique($terms['notes']));

        return $terms;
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
     * سفارشِ سبدی که هر ردیفش نقدی یا چکیِ خودش است، زیر قفل مشتری.
     *
     * چیزی از مشتری نمی‌پرسد: ردیف‌های چکی (که `chosenLines` فقط برای مشتریِ
     * مجاز چکی نگه می‌دارد) سهم چکی را می‌سازند، بالای سقف اعتبار به یک نسبت
     * از همه نقد می‌شود (`ChequeQuote::settle`) و رأس از روز ردیف‌ها می‌آید.
     * بی ردیف چکی، سفارش نقدی است.
     *
     * @param  list<CartLine>  $lines
     * @param  array<string, mixed>  $totals
     * @return array{mode: PaymentType, lines: list<CartLine>, totals: array<string, mixed>, portion: int, term_days: int|null, single_max_days: int|null, standard_single_max_days: int|null, notes: list<string>, markup_percent: float|null}
     */
    private function chosenTerms(Cart $cart, Customer $customer, array $lines, array $totals): array
    {
        $settled = $this->quote->settle($cart, $customer, $lines, $totals);

        if (! $settled['has_cheque'] || $settled['portion'] < 1) {
            return ['mode' => PaymentType::Cash, 'lines' => $lines, 'totals' => $totals, 'portion' => 0, 'term_days' => null, 'single_max_days' => null, 'standard_single_max_days' => null, 'notes' => [], 'markup_percent' => null];
        }

        return [
            'mode' => PaymentType::Cheque,
            'lines' => $settled['lines'],
            'totals' => $settled['totals'],
            'portion' => $settled['portion'],
            'term_days' => $settled['term_days'],
            'single_max_days' => $settled['single_max_days'],
            'standard_single_max_days' => $settled['single_max_days'],
            'notes' => [],
            'markup_percent' => ChequeTerms::weightedPercent($settled['lines']),
        ];
    }

    /**
     * قاعده‌های سفارش چکی، زیر قفل مشتری.
     *
     *   ۱. سفارش نقدی سهم چکی ندارد.
     *   ۲. هر ردیف باید طرح چک داشته باشد (همه یا هیچ؛ بی‌صدا به نقدی
     *      برنمی‌گردیم).
     *   ۳. مشتری مجاز باشد (گروه، چک برگشتی، سقف باقی‌مانده).
     *   ۴. تاریخ تسویه از سقف سبد بیشتر نشود.
     *   ۵. سهم چکی: اگر مقدار نیامده باشد (null) سیستم `min(مبلغ سفارش،
     *      سقف باقی‌مانده)` می‌گذارد؛ اگر صریح آمده باشد باید
     *      ۱ ≤ سهم چکی ≤ min(مبلغ سفارش، سقف باقی‌مانده) باشد.
     *   ۶. اگر سهم چکی کل سفارش را نپوشاند، سود چک فقط روی بخش چکی گرفته
     *      می‌شود و ردیف‌ها با همان سهم دوباره قیمت می‌خورند.
     *
     * @param  list<CartLine>  $lines
     * @param  array<string, mixed>  $totals
     * @return array{lines: list<CartLine>, totals: array<string, mixed>, portion: int, term_days: int|null, single_max_days: int|null, standard_single_max_days: int|null, notes: list<string>, markup_percent: float|null}
     */
    private function assertChequeOrder(
        Cart $cart,
        Customer $customer,
        array $lines,
        array $totals,
        PaymentType $mode,
        ?int $portion,
        ?int $termDays,
        ?OrderOverride $by = null,
    ): array {
        $exceed = $by?->exceed === true;
        $notes = [];

        if ($mode === PaymentType::Cash) {
            if ($portion !== null && $portion !== 0) {
                throw ApiException::unprocessable(
                    ErrorCode::VALIDATION_FAILED,
                    'سفارش نقدی سهم چکی ندارد.',
                    ['cheque_portion_rial' => ['برای سفارش نقدی سهم چکی نفرستید.']],
                );
            }

            return ['lines' => $lines, 'totals' => $totals, 'portion' => 0, 'term_days' => null, 'single_max_days' => null, 'standard_single_max_days' => null, 'notes' => [], 'markup_percent' => null];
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

        // «اعتبار چکی تمام‌شده» با اجازهٔ عبور مانع نیست؛ گروه و چک برگشتی چرا.
        $overLimit = $exceed && $result->reason === ChequeBlockReason::NoLimit;

        if (! $result->eligible && ! $overLimit) {
            throw ApiException::unprocessable(
                ErrorCode::CHEQUE_NOT_ALLOWED,
                $result->reason?->label() ?? 'خرید اعتباری برای شما ممکن نیست.',
                ['payment_mode' => ['خرید اعتباری برای شما ممکن نیست.']],
                ['reason' => $result->reason?->value, 'available_limit_rial' => $result->availableLimitRial],
            );
        }

        // سقف سبد از قیمت‌های «در سقف هر کالا» می‌آید، نه از ردیف‌های تاریخ تسویه.
        $atCeiling = $termDays === null
            ? $lines
            : $this->contents->lines($cart, $customer, PaymentType::Cheque);
        $ceiling = ChequeTerms::ceiling($atCeiling);

        if ($termDays !== null && ($termDays < 0 || ($termDays > $ceiling && ! $exceed) || $termDays > ChequePlan::MAX_DAYS)) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                sprintf('مدت چک این سبد حداکثر %d روز است.', $ceiling),
                ['cheque_term_days' => ['مدت چک بیشتر از سقف سبد است.']],
                ['ceiling_days' => $ceiling],
            );
        }

        // مدت روی گام سبد (بزرگ‌ترین گام کالاها) یا خود سقف.
        $step = ChequeTerms::step($lines);

        if ($termDays !== null && ! $exceed && ! ChequePlan::allowsDay($termDays, $step, $ceiling)) {
            throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                sprintf('مدت چک این سبد باید مضربی از %d روز (یا خود سقف %d روز) باشد.', $step, $ceiling),
                ['cheque_term_days' => ['مدت چک روی گام سبد نیست.']],
                ['step' => $step, 'ceiling_days' => $ceiling],
            );
        }

        $day = $termDays ?? $ceiling;
        $singleMax = $this->quote->singleMaxDays($lines, $ceiling);

        /*
         | نرخ افزودهٔ دستی یا پیشنهادی. مدت بیشتر از سقف، طرح کالا را رد می‌کند و
         | قیمتی ندارد؛ پس نرخ پیشنهادی (به نسبت مدت به سقف) یا نرخ کارمند
         | روی همهٔ ردیف‌ها می‌نشیند.
         */
        $markup = $exceed ? $by->markupPercent : null;

        if ($markup === null && $day > $ceiling) {
            $markup = ChequeTerms::suggestedMarkup($atCeiling, $day);
        }

        if ($day > $ceiling) {
            $notes[] = sprintf('مدت چک %d روز است و %d روز از سقف استاندارد این سبد (%d روز) بیشتر است.', $day, $day - $ceiling, $ceiling);
        }

        if ($exceed && $by->markupPercent !== null) {
            $notes[] = sprintf('نرخ افزودهٔ چک را دستی روی %s٪ گذاشته‌اید.', rtrim(rtrim(number_format($by->markupPercent, 2, '.', ''), '0'), '.'));
        }

        if ($markup !== null) {
            $lines = $this->contents->lines($cart, $customer, PaymentType::Cheque, null, 1.0, $markup);
            $totals = $this->contents->totals($lines);
        }

        // درصد افزودهٔ سبد (پیش از سهم پوشش)؛ پنل کارمند همین را قابل‌ویرایش نشان می‌دهد.
        $markupShown = $markup ?? ChequeTerms::weightedPercent($lines);

        // مبلغ کامل در این روز؛ سهم هدف = سهم صریح یا سقف باقی‌مانده. با اجازهٔ عبور،
        // سهم صریح از سقف هم می‌گذرد.
        $full = (int) $totals['total_rial'];
        $available = $result->availableLimitRial;

        // «کل سفارش چکی»: مبلغ بعد از نرخ و مدتِ همین لحظه، نه عددی که پیش‌تر دیده شده.
        if ($exceed && $by->allCheque) {
            $portion = $full;
        }
        $target = min($portion ?? $available, $exceed ? $full : $available);
        $coverage = ChequeTerms::coverage($target, $full);

        if ($coverage < 1.0) {
            $lines = $this->contents->lines($cart, $customer, PaymentType::Cheque, $markup === null ? $day : null, $coverage, $markup);
            $totals = $this->contents->totals($lines);
        }

        $max = min((int) $totals['total_rial'], $exceed ? PHP_INT_MAX : $available);

        // سهم را سیستم تعیین می‌کند؛ مشتری انتخابی ندارد. اگر کل سفارش در
        // سقف بجا شود، سفارش «فقط‌چکی» است (سهم نقدی صفر).
        // پیشنهاد همیشه سقف اعتبار باقی‌مانده است، حتی برای ادمینِ دارای اجازهٔ عبور؛
        // فقط وقتی اعتبار صفر است، ادمین با عبور کل سفارش را چکی می‌کند.
        $portion ??= min((int) $totals['total_rial'], $available) ?: ($exceed ? (int) $totals['total_rial'] : 0);

        if ($portion < 1 || $portion > $max) {
            throw ApiException::unprocessable(
                $portion < 1 ? ErrorCode::VALIDATION_FAILED : ErrorCode::CHEQUE_LIMIT_EXCEEDED,
                sprintf('سهم چکی باید بین ۱ و %s ریال باشد.', number_format($max)),
                ['cheque_portion_rial' => ['سهم چکی خارج از بازه مجاز است.']],
                ['max_cheque_portion_rial' => $max, 'available_limit_rial' => $result->availableLimitRial],
            );
        }

        if ($portion > $available) {
            $notes[] = sprintf(
                'شما %s تومان بالاتر از اعتبار چکیِ این مشتری چک می‌دهید (اعتبار باقی‌مانده: %s تومان).',
                number_format(intdiv($portion - $available, 10)),
                number_format(intdiv($available, 10)),
            );
        }

        return [
            'lines' => $lines,
            'totals' => $totals,
            'portion' => $portion,
            'term_days' => $day,
            // دورترین چکِ ذخیره‌شده روی سفارش؛ با عبور از مدت، تا همان مدت بالا می‌رود
            'single_max_days' => $exceed ? min(ChequePlan::MAX_DAYS, max($singleMax, $day)) : $singleMax,
            'standard_single_max_days' => $singleMax,
            'notes' => $notes,
            'markup_percent' => $markupShown,
        ];
    }

    /**
     * @param  array<string, mixed>  $totals
     * @param  list<string>  $notes  هشدارهای عبور از حد استاندارد، نسخهٔ ثابت لحظهٔ ثبت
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
        ?int $chequeTermDays = null,
        ?OrderOverride $by = null,
        array $notes = [],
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
            'placed_by_user_id' => $by?->userId,
            'beyond_standard' => $notes !== [],
            'beyond_notes' => $notes === [] ? null : $notes,
            'group_id' => $customer->group_id,
            'stage' => $total > 0 ? OrderStage::AwaitingPayment : OrderStage::Placed,
            'payment_mode' => $paymentMode,
            'cheque_portion_rial' => $chequePortionRial,
            'cheque_max_days' => $chequeMaxDays,
            'cheque_term_days' => $chequeTermDays,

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
            // روز و درصد چکِ همین ردیف، تا تغییر بعدی طرح فاکتور را عوض نکند.
            'cheque_days' => $line->price->chequeDays,
            'cheque_percent' => $line->price->chequePercent === null ? null : round($line->price->chequePercent, 4),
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

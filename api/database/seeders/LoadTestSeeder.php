<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Catalog\ProductStatus;
use App\Domain\Catalog\ReviewStatus;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Owner;
use App\Models\Package;
use App\Models\PackageItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\StockLot;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * داده حجیم برای تست بار. **هرگز روی سرور واقعی اجرا نشود.**
 *
 * ```
 * php artisan db:seed --class=DatabaseSeeder
 * php artisan db:seed --class=DemoCategorySeeder
 * LT_PRODUCTS=3000 LT_PACKAGES=200 LT_CUSTOMERS=1500 php artisan db:seed --class=LoadTestSeeder
 * ```
 *
 * همه چیز با پیشوند «LT» ساخته می‌شود تا قابل تشخیص باشد.
 */
class LoadTestSeeder extends Seeder
{
    private const NAMES = [
        'ویلچر', 'واکر', 'عصا', 'تخت', 'تشک', 'فشارسنج', 'گوشی پزشکی', 'ترمومتر', 'پالس اکسیمتر',
        'ماسک', 'دستکش', 'گاز استریل', 'بانداژ', 'سرنگ', 'سِرُم ست', 'اکسیژن ساز', 'کپسول اکسیژن',
        'نبولایزر', 'زانوبند', 'کمربند طبی', 'مچ بند', 'ساق بند', 'قندسنج', 'نوار تست', 'چسب زخم',
    ];

    private const BRANDS = ['آریا', 'پارس', 'سینا', 'نوین', 'البرز', 'مهر', 'رازی', 'طب‌گستر', 'ایران‌مد', 'فارمد'];

    public function run(): void
    {
        $products = (int) (getenv('LT_PRODUCTS') ?: 3000);
        $packages = (int) (getenv('LT_PACKAGES') ?: 200);
        $customers = (int) (getenv('LT_CUSTOMERS') ?: 1500);
        $reviews = (int) (getenv('LT_REVIEWS') ?: 6000);

        $categoryIds = Category::query()->pluck('id')->all();
        if ($categoryIds === []) {
            $this->command?->error('اول DemoCategorySeeder را اجرا کنید.');

            return;
        }

        $owner = Owner::query()->first() ?? Owner::query()->create(['name' => 'شریک اصلی LT', 'type' => 'core', 'commission_rate_bp' => 0, 'core_share_bp' => 10000, 'is_active' => true]);
        $unitId = DB::table('units')->where('name', 'عدد')->value('id');
        $warehouseId = DB::table('warehouses')->where('is_default', true)->value('id');

        // ─── محصولات ───────────────────────────────────────────────
        $productIds = [];
        for ($i = 1; $i <= $products; $i++) {
            $name = self::NAMES[array_rand(self::NAMES)].' '.self::BRANDS[array_rand(self::BRANDS)].' مدل LT'.$i;
            $roll = random_int(1, 100);
            $status = match (true) {
                $roll <= 90 => ProductStatus::Active,
                $roll <= 95 => ProductStatus::Draft,
                default => ProductStatus::Archived,
            };
            $price = random_int(50, 9000) * 10_000;

            $product = Product::query()->create([
                'sku' => 'LT-'.$i,
                'name' => $name,
                'category_id' => $categoryIds[array_rand($categoryIds)],
                'unit_id' => $unitId,
                'status' => $status,
                'is_tax_exempt' => random_int(0, 4) === 0,
                'base_price_rial' => $price,
                'attributes' => [],
            ]);

            // ۱۰٪ فعال‌ها ناموجودند تا مسیر «ناموجود» هم تحت بار باشد.
            $qty = $status === ProductStatus::Active && random_int(1, 10) === 1 ? 0 : random_int(5, 500);
            StockLot::query()->create([
                'product_id' => $product->id,
                'owner_id' => $owner->id,
                'warehouse_id' => $warehouseId,
                'unit_cost_rial' => (int) ($price * 0.8),
                'qty_on_hand' => $qty,
                'qty_reserved' => 0,
            ]);

            if ($status === ProductStatus::Active) {
                $productIds[] = $product->id;
            }
        }
        $this->command?->info("محصول: {$products}");

        // ─── پکیج‌ها ───────────────────────────────────────────────
        for ($i = 1; $i <= $packages; $i++) {
            $package = Package::query()->create([
                'name' => 'پکیج LT'.$i.' '.self::BRANDS[array_rand(self::BRANDS)],
                'status' => ProductStatus::Active,
                'base_price_rial' => random_int(200, 20000) * 10_000,
                'share_mode' => 'auto',
            ]);
            $parts = (array) array_rand(array_flip($productIds), random_int(2, 5));
            foreach ($parts as $sort => $productId) {
                PackageItem::query()->create([
                    'package_id' => $package->id,
                    'product_id' => $productId,
                    'qty' => random_int(1, 4),
                    'sort' => $sort,
                ]);
            }
        }
        $this->command?->info("پکیج: {$packages}");

        // ─── مشتری‌ها ──────────────────────────────────────────────
        $hash = Hash::make('password');
        $groupId = DB::table('customer_groups')->where('is_default', true)->value('id');
        $customerIds = [];
        for ($i = 1; $i <= $customers; $i++) {
            $user = User::query()->create([
                'name' => 'مشتری تست '.$i,
                'mobile' => sprintf('0935%07d', $i),
                'password' => $hash,
                'type' => 'customer',
                'is_active' => true,
            ]);
            $customerIds[] = Customer::query()->create([
                'user_id' => $user->id,
                'group_id' => $groupId,
                'credit_rate_bp' => 0,
            ])->id;
        }
        $this->command?->info("مشتری: {$customers}");

        // ─── نظرها ─────────────────────────────────────────────────
        $made = 0;
        $seen = [];
        while ($made < $reviews && $customerIds !== [] && $productIds !== []) {
            $c = $customerIds[array_rand($customerIds)];
            $p = $productIds[array_rand($productIds)];
            if (isset($seen["$c-$p"])) {
                continue;
            }
            $seen["$c-$p"] = true;
            Review::query()->create([
                'reviewable_type' => 'product',
                'reviewable_id' => $p,
                'customer_id' => $c,
                'rating' => random_int(1, 5),
                'body' => 'نظر تست بار شماره '.$made,
                'status' => ReviewStatus::Approved,
            ]);
            $made++;
        }
        $this->command?->info("نظر: {$made}");
    }
}

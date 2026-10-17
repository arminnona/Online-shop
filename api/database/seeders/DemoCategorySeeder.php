<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Media\ImageStore;
use App\Models\Category;
use App\Models\Media;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * درخت دستهٔ نمونه، با تصویر.
 *
 * **داده آزمایشی است و در `DatabaseSeeder` نیست**؛ دستی اجرا می‌شود:
 *
 * ```
 * php artisan db:seed --class=DemoCategorySeeder
 * ```
 *
 * برای این است که ریل دسته‌ها در صفحه اصلی و منوی بازشوی هدر با داده
 * واقعی دیده و تنظیم شوند. تصویرها تصویرسازی تخت‌اند — با همان رنگ‌های
 * بنر بالای صفحه — و قرار است بعداً با عکس واقعی کالا عوض شوند.
 *
 * **بارها قابل اجراست.** دسته با `slug` پیدا می‌شود و اگر از قبل باشد
 * نامش دست نمی‌خورد: ادمینی که اسم را عوض کرده، با اجرای دوبارهٔ seeder
 * آن را پس نمی‌گیرد. تصویر هم فقط به دستهٔ بدون‌تصویر داده می‌شود، وگرنه
 * هر اجرا یک فایل تکراری روی دیسک جا می‌گذاشت.
 *
 * برای عوض کردن تصویرهای قبلی (مثلاً وقتی طرحشان عوض شده) متغیر محیطی
 * `DEMO_ART=replace` را کنارش بگذارید:
 *
 * ```
 * DEMO_ART=replace php artisan db:seed --class=DemoCategorySeeder
 * ```
 *
 * @see docs/SPEC.md بخش ۳
 */
class DemoCategorySeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * درخت دسته‌ها: ریشه‌ها و زیرمجموعهٔ هرکدام.
     *
     * `navar-masrafi` از قبل در دیتابیس بود و اینجا فقط تصویر و
     * زیرمجموعه می‌گیرد — نامش دست نمی‌خورد.
     *
     * @var list<array{name: string, slug: string, art?: string, children: list<array{name: string, slug: string, art?: string}>}>
     */
    private const TREE = [
        [
            'name' => 'ویلچر و واکر',
            'slug' => 'wheelchair-walker',
            'art' => 'wheelchair',
            'children' => [
                ['name' => 'ویلچر دستی', 'slug' => 'wheelchair-manual'],
                ['name' => 'ویلچر برقی', 'slug' => 'wheelchair-electric'],
                ['name' => 'واکر و رولاتور', 'slug' => 'walker-rollator'],
                ['name' => 'عصا و زیربغلی', 'slug' => 'canes-crutches'],
            ],
        ],
        [
            'name' => 'باند و پانسمان',
            'slug' => 'dressing-consumables',
            'art' => 'bandage',
            'children' => [
                ['name' => 'باند کشی', 'slug' => 'elastic-bandage'],
                ['name' => 'گاز استریل', 'slug' => 'sterile-gauze'],
                ['name' => 'چسب زخم', 'slug' => 'wound-plaster'],
                ['name' => 'پانسمان پیشرفته', 'slug' => 'advanced-dressing'],
            ],
        ],
        [
            'name' => 'فشارسنج و تب‌سنج',
            'slug' => 'monitoring-devices',
            'art' => 'gauge',
            'children' => [
                ['name' => 'فشارسنج بازویی', 'slug' => 'bp-arm'],
                ['name' => 'فشارسنج مچی', 'slug' => 'bp-wrist'],
                ['name' => 'تب‌سنج دیجیتال', 'slug' => 'thermometer-digital'],
                ['name' => 'پالس اکسی‌متر', 'slug' => 'pulse-oximeter'],
            ],
        ],
        [
            'name' => 'تخت و مبلمان بیمار',
            'slug' => 'patient-beds',
            'art' => 'bed',
            'children' => [
                ['name' => 'تخت بیمار برقی', 'slug' => 'bed-electric'],
                ['name' => 'تخت بیمار مکانیکی', 'slug' => 'bed-manual'],
                ['name' => 'تشک مواج', 'slug' => 'air-mattress'],
                ['name' => 'میز و پاراوان', 'slug' => 'bedside-furniture'],
            ],
        ],
        [
            'name' => 'اکسیژن و تنفسی',
            'slug' => 'oxygen-respiratory',
            'art' => 'oxygen',
            'children' => [
                ['name' => 'کپسول اکسیژن', 'slug' => 'oxygen-cylinder'],
                ['name' => 'اکسیژن‌ساز', 'slug' => 'oxygen-concentrator'],
                ['name' => 'نبولایزر و بخور', 'slug' => 'nebulizer'],
                ['name' => 'ماسک و کانولا', 'slug' => 'oxygen-mask'],
            ],
        ],
        [
            'name' => 'ارتوپدی و کمک حرکتی',
            'slug' => 'orthopedics',
            'art' => 'crutch',
            'children' => [
                ['name' => 'زانوبند و مچ‌بند', 'slug' => 'knee-wrist-brace'],
                ['name' => 'کمربند طبی', 'slug' => 'back-support'],
                ['name' => 'آتل و اسپلینت', 'slug' => 'splint'],
                ['name' => 'کفی و قوزک‌بند', 'slug' => 'insole-ankle'],
            ],
        ],
        [
            'name' => 'ماسک و دستکش',
            'slug' => 'masks-gloves',
            'art' => 'mask',
            'children' => [
                ['name' => 'ماسک سه‌لایه', 'slug' => 'mask-surgical'],
                ['name' => 'ماسک N95', 'slug' => 'mask-n95'],
                ['name' => 'دستکش لاتکس', 'slug' => 'gloves-latex'],
                ['name' => 'دستکش نیتریل', 'slug' => 'gloves-nitrile'],
            ],
        ],
        [
            'name' => 'تشخیصی و معاینه',
            'slug' => 'diagnostics',
            'art' => 'stethoscope',
            'children' => [
                ['name' => 'گوشی پزشکی', 'slug' => 'stethoscope'],
                ['name' => 'اتوسکوپ و افتالموسکوپ', 'slug' => 'otoscope'],
                ['name' => 'چکش رفلکس', 'slug' => 'reflex-hammer'],
                ['name' => 'ترازوی پزشکی', 'slug' => 'medical-scale'],
            ],
        ],
        [
            'name' => 'نوار و مصرفی',
            'slug' => 'navar-masrafi',
            'art' => 'supplies',
            'children' => [
                ['name' => 'نوار قند خون', 'slug' => 'navar', 'art' => 'glucose'],
                ['name' => 'سرنگ و سرسوزن', 'slug' => 'syringe-needle'],
                ['name' => 'ست سرم', 'slug' => 'iv-set'],
                ['name' => 'سوند و کاتتر', 'slug' => 'catheter'],
            ],
        ],
    ];

    public function run(): void
    {
        $replace = $this->shouldReplaceArt();
        $roots = 0;
        $children = 0;

        foreach (self::TREE as $index => $branch) {
            $root = $this->upsert($branch, null, $index * 10, $replace);
            $roots++;

            foreach ($branch['children'] as $position => $child) {
                $this->upsert($child, $root->id, $position * 10, $replace);
                $children++;
            }
        }

        $this->command?->info("{$roots} دستهٔ اصلی و {$children} زیردسته آماده شد.");
    }

    /**
     * ساختن یا پیدا کردن یک دسته، و رساندن تصویرش.
     *
     * @param  array{name: string, slug: string, art?: string}  $data
     */
    private function upsert(array $data, ?int $parentId, int $sort, bool $replace): Category
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => $data['slug']],
            [
                'name' => $data['name'],
                'parent_id' => $parentId,
                'sort' => $sort,
                'is_active' => true,
            ],
        );

        $art = $data['art'] ?? null;

        if ($art === null) {
            return $category;
        }

        $has = $category->media()->exists();

        if ($has && ! $replace) {
            return $category;
        }

        if ($has) {
            // حذف مدل، فایل روی دیسک را هم با خودش می‌برد (رویداد
            // `deleted` در مدل Media)، پس نسخهٔ قبلی بی‌صاحب نمی‌ماند.
            $category->media()->get()->each->delete();
        }

        $this->attachArt($category, $art, $data['name']);

        return $category;
    }

    /**
     * کپی دو فایل (اصلی و بندانگشتی) روی دیسک `media` و ساخت ردیف آن.
     *
     * فایل‌ها از پیش در دو اندازه ساخته شده‌اند، پس `ImageStore` — که
     * کارش کوچک کردن فایل آپلودی است — اینجا لازم نیست؛ فقط قرارداد نام
     * بندانگشتی از همان‌جا گرفته می‌شود تا اگر روزی عوض شد، اینجا هم
     * خودبه‌خود عوض شود.
     */
    private function attachArt(Category $category, string $art, string $alt): void
    {
        $source = __DIR__.'/demo/categories/'.$art.'.png';
        $sourceThumb = __DIR__.'/demo/categories/'.$art.'-thumb.png';

        if (! is_file($source) || ! is_file($sourceThumb)) {
            $this->command?->warn("تصویر «{$art}» پیدا نشد؛ دسته بدون تصویر ماند.");

            return;
        }

        $disk = Storage::disk('media');
        $folder = 'category/'.$category->id;
        $path = $folder.'/'.Str::lower(Str::ulid()->toString()).'.png';

        $disk->makeDirectory($folder);
        $disk->put($path, (string) file_get_contents($source));
        $disk->put(ImageStore::thumbPathFor($path), (string) file_get_contents($sourceThumb));

        $size = @getimagesize($source);
        $bytes = filesize($source);

        $category->media()->save(new Media([
            'path' => $path,
            'alt' => $alt,
            'width' => $size === false ? null : $size[0],
            'height' => $size === false ? null : $size[1],
            'size_bytes' => $bytes === false ? null : $bytes,
            'is_primary' => true,
            'sort' => 0,
        ]));
    }

    /**
     * آیا تصویرِ دسته‌هایی که از قبل تصویر دارند هم باید عوض شود؟
     *
     * `getenv` و نه `env`: دومی وقتی config کش شده باشد null می‌دهد، و
     * این پرچم همیشه کنار خود دستور تایپ می‌شود نه در `.env`.
     */
    private function shouldReplaceArt(): bool
    {
        $flag = Str::lower((string) getenv('DEMO_ART'));

        return in_array($flag, ['replace', '1', 'true'], true);
    }
}

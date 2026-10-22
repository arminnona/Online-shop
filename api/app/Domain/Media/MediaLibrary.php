<?php

declare(strict_types=1);

namespace App\Domain\Media;

use App\Exceptions\ApiException;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Media;
use App\Models\Package;
use App\Models\Product;
use App\Support\ErrorCode;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * تصویرهای یک کالا: افزودن، حذف، تعیین تصویر اصلی و ترتیب.
 *
 * قاعده‌ها اینجا جمع شده‌اند و نه در کنترلر، چون «تصویر اصلی» سه جا
 * عوض می‌شود — هنگام آپلود اولین تصویر، هنگام انتخاب دستی، و هنگام حذف
 * تصویر اصلی — و هر سه باید یک معنا بدهند.
 *
 * **هر کالا همیشه یک تصویر اصلی دارد، اگر هیچ تصویری داشته باشد.** حالت
 * «چند تصویر دارد ولی هیچ‌کدام اصلی نیست» اجازه ندارد وجود داشته باشد:
 * کارت محصول در فروشگاه باید بدون شرط و بدون حدس بداند کدام را نشان
 * بدهد. ایندکس یکتای جزئی روی جدول هم عکسش را تضمین می‌کند — بیش از یک
 * اصلی ممکن نیست.
 *
 * @see docs/SPEC.md بخش ۴
 *
 * @phpstan-type MediaOwner = Product|Package|Category|Brand
 */
final class MediaLibrary
{
    /** بیشترین تعداد تصویر هر کالا. */
    public const MAX_PER_ITEM = 10;

    public function __construct(private readonly ImageStore $images) {}

    /**
     * افزودن یک تصویر به کالا.
     *
     * فایل **بیرون** تراکنش نوشته می‌شود و ردیف داخلش: کوچک کردن تصویر
     * کار سنگینی است و نگه داشتن تراکنش در طول آن، قفل را بی‌دلیل باز
     * می‌گذارد.
     *
     * @param  MediaOwner  $item
     */
    public function add(Product|Package|Category|Brand $item, UploadedFile $file, ?string $alt = null): Media
    {
        $stored = $this->images->store($file, $this->folderFor($item));

        try {
            return DB::transaction(function () use ($item, $stored, $alt): Media {
                // قفل ردیف مالک: دو آپلود هم‌زمان پشت هم می‌ایستند، پس سقف
                // ۱۰ تصویر و «تنها یک تصویر اصلی» دیگر مسابقه نمی‌شود.
                $item->newQuery()->whereKey($item->getKey())->lockForUpdate()->first();

                if ($item->media()->count() >= self::MAX_PER_ITEM) {
                    throw ApiException::unprocessable(
                        ErrorCode::UPLOAD_INVALID,
                        sprintf('این کالا به سقف %d تصویر رسیده است.', self::MAX_PER_ITEM),
                    );
                }

                /** @var Media $media */
                $media = $item->media()->create([
                    'path' => $stored->path,
                    'alt' => $alt,
                    'width' => $stored->width,
                    'height' => $stored->height,
                    'size_bytes' => $stored->sizeBytes,
                    // اولین تصویر کالا خودش اصلی می‌شود؛ ادمین لازم نیست
                    // برای یک تصویر، آن را هم انتخاب کند.
                    'is_primary' => ! $this->hasPrimary($item),
                    'sort' => $this->nextSort($item),
                ]);

                return $media;
            });
        } catch (Throwable $e) {
            // ردیف ساخته نشد؛ فایل بی‌صاحب روی دیسک نماند.
            $this->images->forget($stored->path);

            throw $e;
        }
    }

    /** انتخاب تصویر اصلی. */
    public function makePrimary(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            // ایندکس یکتا فقط یک ردیف `is_primary` اجازه می‌دهد، پس
            // اول قبلی برداشته می‌شود و بعد تازه گذاشته می‌شود.
            Media::query()
                ->where('mediable_type', $media->mediable_type)
                ->where('mediable_id', $media->mediable_id)
                ->where('is_primary', true)
                ->whereNot('id', $media->id)
                ->update(['is_primary' => false]);

            $media->update(['is_primary' => true]);
        });
    }

    /**
     * حذف یک تصویر.
     *
     * اگر اصلی بود، تصویر بعدی جایش را می‌گیرد تا کالا بی‌تصویر اصلی
     * نماند.
     */
    public function remove(Media $media): void
    {
        DB::transaction(function () use ($media): void {
            $wasPrimary = $media->is_primary;
            $type = $media->mediable_type;
            $id = $media->mediable_id;

            $media->delete();

            if (! $wasPrimary) {
                return;
            }

            $next = Media::query()
                ->where('mediable_type', $type)
                ->where('mediable_id', $id)
                ->orderBy('sort')
                ->orderBy('id')
                ->first();

            $next?->update(['is_primary' => true]);
        });
    }

    /**
     * ترتیب تازه. شناسه‌هایی که به این کالا تعلق ندارند نادیده گرفته
     * می‌شوند، و تصویری که در فهرست نیامده ترتیبش را از دست نمی‌دهد.
     *
     * @param  MediaOwner  $item
     * @param  list<int>  $orderedIds
     */
    public function reorder(Product|Package|Category|Brand $item, array $orderedIds): void
    {
        // شناسه‌ها از فرم‌دیتا ممکن است رشته بیایند؛ مقایسه سخت‌گیرانه
        // `in_array` رشته و عدد را برابر نمی‌گرفت و ترتیب بی‌صدا اعمال نمی‌شد.
        $owned = array_map('intval', $item->media()->pluck('id')->all());
        $orderedIds = array_map('intval', $orderedIds);

        DB::transaction(function () use ($item, $orderedIds, $owned): void {
            $sort = 0;

            foreach ($orderedIds as $id) {
                if (! in_array($id, $owned, true)) {
                    continue;
                }

                $item->media()->whereKey($id)->update(['sort' => $sort++]);
            }
        });
    }

    /** چند تصویر دیگر می‌شود اضافه کرد. */
    public function remainingSlots(Product|Package|Category|Brand $item): int
    {
        return max(0, self::MAX_PER_ITEM - $item->media()->count());
    }

    /**
     * پوشه هر کالا جدا است تا پاک کردن کالا، پاک کردن یک پوشه باشد و
     * نام مستعار چندریختی (`product`) به‌جای نام کلاس در مسیر بنشیند.
     */
    private function folderFor(Product|Package|Category|Brand $item): string
    {
        return $item->getMorphClass().'/'.$item->getKey();
    }

    private function hasPrimary(Product|Package|Category|Brand $item): bool
    {
        return $item->media()->where('is_primary', true)->exists();
    }

    private function nextSort(Product|Package|Category|Brand $item): int
    {
        return (int) $item->media()->max('sort') + 1;
    }
}

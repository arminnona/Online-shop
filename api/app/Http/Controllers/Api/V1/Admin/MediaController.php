<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Media\MediaLibrary;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\MediaResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Media;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * آپلود و مدیریت تصویر محصول، پکیج و دسته.
 *
 * **یک کنترلر برای سه نوع کالا.** نوع در مسیر می‌آید و با همان نام
 * مستعار چندریختی که در `AppServiceProvider` ثبت شده (`product`،
 * `package`، `category`) به مدل تبدیل می‌شود. سه کنترلر یکسان یعنی هر
 * اصلاح باید سه جا انجام شود.
 *
 * **آپلود چندتایی در یک درخواست.** ادمینی که ده تصویر از یک دستگاه
 * دارد، ده بار دکمه نمی‌زند. هر فایل جدا اعتبارسنجی و ذخیره می‌شود و
 * پاسخ، فهرست کامل و تازه تصویرها را برمی‌گرداند — همان قراردادی که
 * سبد خرید دارد، تا فرانت حالت را بازسازی نکند.
 *
 * @see docs/SPEC.md بخش ۴ — docs/ARCHITECTURE.md بخش ۷
 */
class MediaController extends Controller
{
    /** حداکثر حجم هر فایل، به کیلوبایت (ARCHITECTURE بخش ۷). */
    private const MAX_KILOBYTES = 5 * 1024;

    public function __construct(private readonly MediaLibrary $library) {}

    public function index(string $type, int $id): JsonResponse
    {
        $item = $this->resolve($type, $id);

        return $this->listing($item);
    }

    public function store(Request $request, string $type, int $id): JsonResponse
    {
        $item = $this->resolve($type, $id);

        $data = $request->validate([
            'images' => ['required', 'array', 'min:1'],
            // `image` قالب را از محتوای فایل می‌خواند، نه از پسوند.
            'images.*' => ['file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KILOBYTES],
            'alt' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var list<UploadedFile> $files */
        $files = $data['images'];

        $free = $this->library->remainingSlots($item);

        if (count($files) > $free) {
            throw ApiException::unprocessable(
                ErrorCode::UPLOAD_INVALID,
                $free === 0
                    ? sprintf('این کالا به سقف %d تصویر رسیده است.', MediaLibrary::MAX_PER_ITEM)
                    : sprintf('فقط %d تصویر دیگر می‌شود اضافه کرد.', $free),
            );
        }

        $alt = $data['alt'] ?? null;

        foreach ($files as $file) {
            $this->library->add($item, $file, $alt);
        }

        return $this->listing($item, created: true);
    }

    /**
     * متن جانشین و «تصویر اصلی».
     *
     * هر دو در یک درخواست عوض می‌شوند چون در پنل هم یک پنجره‌اند.
     */
    public function update(Request $request, Media $media): JsonResponse
    {
        $data = $request->validate([
            'alt' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        if (array_key_exists('alt', $data)) {
            $media->update(['alt' => $data['alt']]);
        }

        // فقط «شدن» معنا دارد. برداشتن تصویر اصلی یعنی کالا هیچ تصویر
        // اصلی نداشته باشد، و آن حالت اجازه ندارد وجود داشته باشد.
        if (($data['is_primary'] ?? false) === true) {
            $this->library->makePrimary($media);
        }

        return $this->listing($this->ownerOf($media));
    }

    public function destroy(Media $media): JsonResponse
    {
        $item = $this->ownerOf($media);

        $this->library->remove($media);

        return $this->listing($item);
    }

    public function reorder(Request $request, string $type, int $id): JsonResponse
    {
        $item = $this->resolve($type, $id);

        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer'],
        ]);

        /** @var list<int> $ids */
        $ids = $data['ids'];

        $this->library->reorder($item, $ids);

        return $this->listing($item);
    }

    /**
     * نوع در مسیر → مدل.
     *
     * فهرست بسته است و از `Relation::morphMap` خوانده نمی‌شود: آن نقشه
     * رسید انبار را هم دارد و رسید تصویر نمی‌گیرد.
     */
    private function resolve(string $type, int $id): Product|Package|Category|Brand
    {
        $model = match ($type) {
            'product' => Product::class,
            'package' => Package::class,
            'category' => Category::class,
            'brand' => Brand::class,
            default => throw ApiException::unprocessable(
                ErrorCode::VALIDATION_FAILED,
                'نوع کالا برای تصویر درست نیست.',
            ),
        };

        return $model::query()->findOrFail($id);
    }

    private function ownerOf(Media $media): Product|Package|Category|Brand
    {
        return $this->resolve($media->mediable_type, $media->mediable_id);
    }

    /**
     * پاسخ یکسان همه عمل‌ها: فهرست کامل و تازه تصویرهای کالا.
     *
     * فرانت حالت را از صفر می‌گیرد و لازم نیست حدس بزند حذف یا تغییر
     * تصویر اصلی، بقیه ردیف‌ها را چطور عوض کرده است.
     */
    private function listing(Product|Package|Category|Brand $item, bool $created = false): JsonResponse
    {
        $payload = [
            'media' => MediaResource::collection($item->media()->get())->resolve(),
        ];

        return $created ? ApiResponse::created($payload) : ApiResponse::ok($payload);
    }
}

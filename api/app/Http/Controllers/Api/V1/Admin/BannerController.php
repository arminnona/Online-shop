<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Media\ImageStore;
use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Category;
use App\Models\Package;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * بنرهای صفحهٔ اصلی: چند اسلاید، هر کدام با تصویر دسکتاپ، تصویر
 * اختیاری گوشی و یک لینک.
 *
 * تصویرها با همان `ImageStore` محصول ذخیره می‌شوند (بررسی قالب از روی
 * محتوا، حذف EXIF)، فقط با سقف ضلع بزرگ‌تر: بنرِ تمام‌عرض روی
 * نمایشگر پهن با ۱۶۰۰ پیکسل تار می‌شد.
 */
class BannerController extends Controller
{
    /** بزرگ‌ترین ضلع تصویر دسکتاپ و گوشی. */
    private const DESKTOP_MAX_SIDE = 2400;

    private const MOBILE_MAX_SIDE = 1400;

    /** حجم هر فایل، کیلوبایت. */
    private const MAX_KB = 6144;

    /**
     * لینک: مسیر داخلی که با «/» شروع شود، یا نشانی کامل http(s).
     *
     * `javascript:` و مسیرهای نسبیِ بی‌اسلش رد می‌شوند؛ این لینک روی
     * صفحهٔ اصلی و جلوی همهٔ مشتری‌ها می‌نشیند.
     */
    private const LINK_RULE = 'regex:/^(\/(?!\/)\S*|https?:\/\/\S+)$/u';

    public function __construct(private readonly ImageStore $images) {}

    public function index(): JsonResponse
    {
        return ApiResponse::ok([
            'banners' => Banner::query()->ordered()->get()
                ->map(fn (Banner $banner): array => $banner->toAdmin())
                ->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'desktop' => ['required', 'file', 'max:'.self::MAX_KB],
            'mobile' => ['nullable', 'file', 'max:'.self::MAX_KB],
            'title' => ['nullable', 'string', 'max:120'],
            'link' => ['nullable', 'string', 'max:500', self::LINK_RULE],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        /** @var UploadedFile $desktopFile */
        $desktopFile = $request->file('desktop');
        $desktop = $this->images->store($desktopFile, 'banner', self::DESKTOP_MAX_SIDE);

        $attributes = [
            'title' => $data['title'] ?? null,
            'link' => $data['link'] ?? null,
            'desktop_path' => $desktop->path,
            'desktop_width' => $desktop->width,
            'desktop_height' => $desktop->height,
            'is_active' => $request->boolean('is_active', true),
            'sort' => (int) Banner::query()->max('sort') + 1,
        ];

        $mobileFile = $request->file('mobile');

        if ($mobileFile instanceof UploadedFile) {
            $mobile = $this->images->store($mobileFile, 'banner', self::MOBILE_MAX_SIDE);
            $attributes += [
                'mobile_path' => $mobile->path,
                'mobile_width' => $mobile->width,
                'mobile_height' => $mobile->height,
            ];
        }

        $banner = Banner::query()->create($attributes);

        return ApiResponse::created(['banner' => $banner->toAdmin()]);
    }

    /**
     * ویرایش. با `POST` و نه `PUT`: فرم چندبخشی (فایل) در PHP فقط با
     * POST خوانده می‌شود.
     *
     * فایلی که فرستاده نشود، همان قبلی می‌ماند؛ `remove_mobile` تصویر
     * گوشی را برمی‌دارد تا بنر روی گوشی هم تصویر دسکتاپ را نشان دهد.
     */
    public function update(Request $request, Banner $banner): JsonResponse
    {
        $data = $request->validate([
            'desktop' => ['nullable', 'file', 'max:'.self::MAX_KB],
            'mobile' => ['nullable', 'file', 'max:'.self::MAX_KB],
            'remove_mobile' => ['sometimes', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'link' => ['nullable', 'string', 'max:500', self::LINK_RULE],
            'is_active' => ['sometimes', 'boolean'],
        ], $this->messages());

        $stale = [];

        if (array_key_exists('title', $data) || $request->has('title')) {
            $banner->title = $data['title'] ?? null;
        }

        if (array_key_exists('link', $data) || $request->has('link')) {
            $banner->link = $data['link'] ?? null;
        }

        if ($request->has('is_active')) {
            $banner->is_active = $request->boolean('is_active');
        }

        $desktopFile = $request->file('desktop');

        if ($desktopFile instanceof UploadedFile) {
            $desktop = $this->images->store($desktopFile, 'banner', self::DESKTOP_MAX_SIDE);
            $stale[] = $banner->desktop_path;
            $banner->desktop_path = $desktop->path;
            $banner->desktop_width = $desktop->width;
            $banner->desktop_height = $desktop->height;
        }

        $mobileFile = $request->file('mobile');

        if ($mobileFile instanceof UploadedFile) {
            $mobile = $this->images->store($mobileFile, 'banner', self::MOBILE_MAX_SIDE);

            if ($banner->mobile_path !== null) {
                $stale[] = $banner->mobile_path;
            }

            $banner->mobile_path = $mobile->path;
            $banner->mobile_width = $mobile->width;
            $banner->mobile_height = $mobile->height;
        } elseif ($request->boolean('remove_mobile') && $banner->mobile_path !== null) {
            $stale[] = $banner->mobile_path;
            $banner->mobile_path = null;
            $banner->mobile_width = null;
            $banner->mobile_height = null;
        }

        $banner->save();

        // فایل‌های قدیمی بعد از ذخیرهٔ ردیف پاک می‌شوند: اگر ذخیره شکست
        // بخورد، بنر نباید به فایلی اشاره کند که دیگر نیست.
        foreach ($stale as $path) {
            $this->images->forget($path);
        }

        return ApiResponse::ok(['banner' => $banner->toAdmin()]);
    }

    public function destroy(Banner $banner): JsonResponse
    {
        $paths = array_filter([$banner->desktop_path, $banner->mobile_path]);

        $banner->delete();

        foreach ($paths as $path) {
            $this->images->forget($path);
        }

        return ApiResponse::noContent();
    }

    /** ترتیب تازه: فهرست کامل شناسه‌ها به همان ترتیبی که باید نمایش داده شوند. */
    public function reorder(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array'],
            'ids.*' => ['integer', 'distinct', 'exists:banners,id'],
        ]);

        DB::transaction(function () use ($data): void {
            foreach (array_values($data['ids']) as $index => $id) {
                Banner::query()->whereKey($id)->update(['sort' => $index + 1]);
            }
        });

        return $this->index();
    }

    /**
     * پیشنهاد لینک: صفحه‌های ثابت فروشگاه، دسته‌ها، و کالا و پکیجی که نامش
     * با عبارت جستجو جور است.
     *
     * فقط چیزهایی پیشنهاد می‌شوند که در فروشگاه دیده می‌شوند؛ لینک دادن
     * به کالای پیش‌نویس یعنی بنری که به ۴۰۴ می‌رود.
     */
    public function linkOptions(Request $request): JsonResponse
    {
        $term = mb_substr(trim($request->string('q')->toString()), 0, 80);

        $pages = collect([
            ['label' => 'صفحهٔ اصلی', 'href' => '/'],
            ['label' => 'همه دسته‌ها', 'href' => '/categories'],
            ['label' => 'خرید اعتباری', 'href' => '/cheque'],
            ['label' => 'شرایط خرید اعتباری', 'href' => '/cheque/terms'],
            ['label' => 'سبد خرید', 'href' => '/cart'],
            ['label' => 'ورود و ثبت‌نام', 'href' => '/login'],
        ])->map(fn (array $page): array => $page + ['group' => 'page']);

        if ($term !== '') {
            $pages = $pages->filter(fn (array $page): bool => str_contains($page['label'], $term));
        }

        $categories = Category::query()
            ->active()
            ->when($term !== '', fn ($query) => $query->where('name', 'like', '%'.$term.'%'))
            ->orderBy('sort')
            ->limit(8)
            ->get(['id', 'name', 'slug'])
            ->map(fn (Category $category): array => [
                'label' => $category->name,
                'href' => '/categories/'.rawurlencode($category->slug),
                'group' => 'category',
            ]);

        $products = $term === ''
            ? collect()
            : Product::query()
                ->visibleInShop()
                ->search($term)
                ->limit(6)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Product $product): array => [
                    'label' => $product->name,
                    'href' => '/products/'.rawurlencode($product->slug),
                    'group' => 'product',
                ]);

        $packages = $term === ''
            ? collect()
            : Package::query()
                ->visibleInShop()
                ->search($term)
                ->limit(4)
                ->get(['id', 'name', 'slug'])
                ->map(fn (Package $package): array => [
                    'label' => $package->name,
                    'href' => '/packages/'.rawurlencode($package->slug),
                    'group' => 'package',
                ]);

        return ApiResponse::ok([
            'options' => $pages->values()
                ->concat($categories)
                ->concat($products)
                ->concat($packages)
                ->values()
                ->all(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return [
            'desktop.required' => 'تصویر دسکتاپ را انتخاب کنید.',
            'desktop.max' => 'حجم تصویر دسکتاپ بیش از ۶ مگابایت است.',
            'mobile.max' => 'حجم تصویر گوشی بیش از ۶ مگابایت است.',
            'link.regex' => 'لینک باید با «/» شروع شود (صفحه‌ای از همین سایت) یا یک نشانی کامل http باشد.',
            'title.max' => 'عنوان حداکثر ۱۲۰ نویسه است.',
        ];
    }
}

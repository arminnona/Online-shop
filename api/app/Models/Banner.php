<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BannerFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * یک اسلاید بنر بالای صفحهٔ اصلی.
 *
 * دو تصویر دارد چون یک تصویر برای هر دو اندازه بد درمی‌آید: بنرِ پهنِ
 * دسکتاپ روی گوشی نوار باریکی می‌شد و متن داخلش ناخوانا. تصویر گوشی
 * اختیاری است و نبودنش یعنی همان تصویر دسکتاپ.
 *
 * تصویرها مستقیم روی همین ردیف‌اند و نه در جدول `media`: بنر یک گالری
 * نیست، دقیقاً دو جای مشخص دارد.
 *
 * @property int $id
 * @property string|null $title
 * @property string|null $link
 * @property string $desktop_path
 * @property int $desktop_width
 * @property int $desktop_height
 * @property string|null $mobile_path
 * @property int|null $mobile_width
 * @property int|null $mobile_height
 * @property bool $is_active
 * @property int $sort
 */
class Banner extends Model
{
    /** @use HasFactory<BannerFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'link',
        'desktop_path',
        'desktop_width',
        'desktop_height',
        'mobile_path',
        'mobile_width',
        'mobile_height',
        'is_active',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'desktop_width' => 'integer',
            'desktop_height' => 'integer',
            'mobile_width' => 'integer',
            'mobile_height' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort')->orderBy('id');
    }

    /**
     * شکل بنر برای فروشگاه.
     *
     * @return array<string, mixed>
     */
    public function toShop(): array
    {
        $disk = Storage::disk('media');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'link' => $this->link,
            'desktop' => [
                'url' => $disk->url($this->desktop_path),
                'width' => $this->desktop_width,
                'height' => $this->desktop_height,
            ],
            'mobile' => $this->mobile_path === null ? null : [
                'url' => $disk->url($this->mobile_path),
                'width' => $this->mobile_width,
                'height' => $this->mobile_height,
            ],
        ];
    }

    /**
     * شکل بنر برای پنل: همان به‌علاوهٔ وضعیت و ترتیب.
     *
     * @return array<string, mixed>
     */
    public function toAdmin(): array
    {
        return $this->toShop() + [
            'is_active' => $this->is_active,
            'sort' => $this->sort,
        ];
    }
}

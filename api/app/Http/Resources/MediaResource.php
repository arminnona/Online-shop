<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * یک تصویر، همان‌طور که پنل و فروشگاه لازمش دارند.
 *
 * ابعاد فرستاده می‌شوند تا فرانت بتواند جای تصویر را پیش از بارگذاری
 * رزرو کند؛ بدون آن، فهرست محصول هنگام آمدن تصویرها می‌پرد.
 *
 * @see docs/SPEC.md بخش ۴
 *
 * @mixin Media
 */
class MediaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Media $media */
        $media = $this->resource;

        return [
            'id' => $media->id,
            'url' => $media->url(),
            'thumb_url' => $media->thumbUrl(),
            'alt' => $media->alt,
            'width' => $media->width,
            'height' => $media->height,
            'size_bytes' => $media->size_bytes,
            'is_primary' => $media->is_primary,
            'sort' => $media->sort,
        ];
    }
}

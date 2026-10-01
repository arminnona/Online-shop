<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\ImageStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Storage;

/**
 * یک تصویر متعلق به محصول، پکیج یا دسته.
 *
 * @see docs/ARCHITECTURE.md بخش ۴
 *
 * @property int $id
 * @property string $mediable_type
 * @property int $mediable_id
 * @property string $path
 * @property string|null $alt
 * @property bool $is_primary
 * @property int $sort
 */
class Media extends Model
{
    protected $table = 'media';

    /** @var list<string> */
    protected $fillable = [
        'path',
        'alt',
        'width',
        'height',
        'size_bytes',
        'is_primary',
        'sort',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'sort' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }

    /** آدرس عمومی تصویر؛ Caddy این مسیر را سرو می‌کند. */
    public function url(): string
    {
        return Storage::disk('media')->url($this->path);
    }

    /**
     * آدرس بندانگشتی — برای کارت محصول و فهرست‌ها.
     *
     * مسیرش از نام فایل اصلی درمی‌آید و ستون جدا ندارد؛ دلیلش در
     * `ImageStore::thumbPathFor` نوشته شده.
     */
    public function thumbUrl(): string
    {
        return Storage::disk('media')->url(ImageStore::thumbPathFor($this->path));
    }

    protected static function booted(): void
    {
        // فایل روی دیسک بی‌صاحب نماند — تصویر اصلی و بندانگشتی هر دو.
        static::deleted(function (self $media): void {
            app(ImageStore::class)->forget($media->path);
        });
    }
}

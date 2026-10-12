<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * پستی که برای یک محصول یا پکیج در کانال تلگرام گذاشته شده.
 *
 * @property int $id
 * @property string $channel پیام‌رسان: telegram | bale
 * @property string $postable_type نام چندریختی: product | package
 * @property int $postable_id
 * @property int $message_id
 * @property bool $has_photo
 * @property string|null $image_path
 * @property string $content_hash
 */
class TelegramPost extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'channel',
        'postable_type',
        'postable_id',
        'message_id',
        'has_photo',
        'image_path',
        'content_hash',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'message_id' => 'integer',
            'has_photo' => 'boolean',
        ];
    }

    public function key(): string
    {
        return $this->postable_type.':'.$this->postable_id;
    }
}

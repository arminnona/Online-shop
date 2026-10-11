<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Media\ImageStore;
use App\Domain\Payments\PaymentDocument;
use App\Models\Media;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * انتقال فیش‌های قدیمی پرداخت از دیسک عمومی `media` به دیسک `private`.
 *
 * فایل (و بندانگشتی‌اش) اول روی دیسک خصوصی نوشته و بررسی می‌شود، بعد از
 * دیسک عمومی پاک می‌شود. ردیف `media` همان می‌ماند چون مسیر نسبی عوض
 * نمی‌شود. اجرای دوباره بی‌خطر است.
 */
final class MovePaymentDocumentsCommand extends Command
{
    protected $signature = 'shop:move-payment-documents';

    protected $description = 'انتقال فیش‌های قدیمی پرداخت از دیسک عمومی به دیسک خصوصی';

    public function handle(): int
    {
        $public = Storage::disk('media');
        $private = Storage::disk(PaymentDocument::DISK);
        $moved = 0;
        $missing = 0;

        Media::query()
            ->where('mediable_type', 'payment')
            ->orWhere('path', 'like', 'payment/%')
            ->orderBy('id')
            ->each(function (Media $media) use ($public, $private, &$moved, &$missing): void {
                $any = false;

                foreach ([$media->path, ImageStore::thumbPathFor($media->path)] as $relative) {
                    if (! $public->exists($relative)) {
                        continue;
                    }

                    $any = true;
                    $private->put($relative, (string) $public->get($relative));

                    // پاک کردن از عمومی فقط پس از اطمینان از نوشته شدن.
                    if ($private->exists($relative) && $private->size($relative) === $public->size($relative)) {
                        $public->delete($relative);
                    }
                }

                if ($any) {
                    $moved++;
                } elseif (! $private->exists($media->path)) {
                    $missing++;
                }
            });

        $this->info("منتقل‌شده: {$moved} — فایل گم‌شده: {$missing}");

        return self::SUCCESS;
    }
}

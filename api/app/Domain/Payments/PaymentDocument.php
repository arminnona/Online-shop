<?php

declare(strict_types=1);

namespace App\Domain\Payments;

use App\Domain\Media\ImageStore;
use App\Exceptions\ApiException;
use App\Models\Payment;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * فیش و تصویر چک — روی دیسک **خصوصی**.
 *
 * فیش پرداخت شماره کارت و نام را نشان می‌دهد و نباید از `/files` عمومی
 * سرو شود. فایل فقط از طریق مسیرهای احراز‌شده (ادمین با دسترسی
 * `payments.view`، مشتری فقط برای سفارش خودش) برگردانده می‌شود.
 */
final class PaymentDocument
{
    public const DISK = 'private';

    /** آدرس دانلود احراز‌شده، یا null اگر فیشی نیست یا مسیر هنوز ثبت نشده. */
    public function url(Payment $payment, bool $forAccount, bool $thumb = false): ?string
    {
        if ($payment->media_id === null) {
            return null;
        }

        $name = $forAccount ? 'account.orders.payment-document' : 'admin.payments.document';

        if (! Route::has($name)) {
            return null;
        }

        $parameters = $forAccount
            ? ['order' => $payment->order_id, 'payment' => $payment->id]
            : ['payment' => $payment->id];

        if ($thumb) {
            $parameters['thumb'] = 1;
        }

        return route($name, $parameters, false);
    }

    public function response(Payment $payment, bool $thumb = false): BinaryFileResponse
    {
        $payment->loadMissing('document');
        $media = $payment->document;

        if ($media === null) {
            throw ApiException::unprocessable(ErrorCode::NOT_FOUND, 'این پرداخت فیشی ندارد.');
        }

        $path = $thumb ? ImageStore::thumbPathFor($media->path) : $media->path;

        // فایل‌های قدیمی که هنوز به دیسک خصوصی منتقل نشده‌اند (shop:move-payment-documents).
        $disk = Storage::disk(self::DISK)->exists($path)
            ? Storage::disk(self::DISK)
            : Storage::disk('media');

        if (! $disk->exists($path)) {
            throw ApiException::unprocessable(ErrorCode::NOT_FOUND, 'فایل فیش پیدا نشد.');
        }

        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Support;

use App\Domain\Media\ImageStore;
use App\Exceptions\ApiException;
use App\Models\TicketMessage;
use App\Support\ErrorCode;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * عکس ضمیمه پیام تیکت — روی دیسک خصوصی، فقط با مسیر احراز‌شده.
 */
final class TicketAttachment
{
    public function url(TicketMessage $message, bool $forAccount, bool $thumb = false): ?string
    {
        if ($message->media_id === null) {
            return null;
        }

        $name = $forAccount ? 'account.tickets.attachment' : 'admin.tickets.attachment';

        if (! Route::has($name)) {
            return null;
        }

        $parameters = ['ticket' => $message->ticket_id, 'message' => $message->id];

        if ($thumb) {
            $parameters['thumb'] = 1;
        }

        return route($name, $parameters, false);
    }

    public function response(TicketMessage $message, bool $thumb = false): BinaryFileResponse
    {
        $message->loadMissing('attachment');
        $media = $message->attachment;

        if ($media === null) {
            throw ApiException::unprocessable(ErrorCode::NOT_FOUND, 'این پیام عکسی ندارد.');
        }

        $path = $thumb ? ImageStore::thumbPathFor($media->path) : $media->path;
        $disk = Storage::disk(TicketDesk::DISK);

        if (! $disk->exists($path)) {
            throw ApiException::unprocessable(ErrorCode::NOT_FOUND, 'فایل پیدا نشد.');
        }

        return response()->file($disk->path($path), [
            'Cache-Control' => 'private, max-age=0, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Telegram\TelegramFileLink;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * فایلی که لینک امضاشده‌اش به تلگرام داده شده (TelegramFileLink).
 *
 * امضا و انقضا را middleware `signed` بررسی کرده؛ این‌جا فقط دیسک و مسیر
 * دوباره سنجیده می‌شوند تا حتی با امضای درست هم بیرون از دو دیسک مجاز چیزی
 * سرو نشود.
 */
class TelegramFileController extends Controller
{
    public function __invoke(Request $request): StreamedResponse
    {
        $disk = (string) $request->query('d');
        $path = (string) $request->query('p');

        abort_unless(in_array($disk, TelegramFileLink::DISKS, true), 404);
        abort_if($path === '' || str_contains($path, '..') || str_starts_with($path, '/'), 404);

        $storage = Storage::disk($disk);
        abort_unless($storage->exists($path), 404);

        return $storage->response($path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class Controller
{
    use AuthorizesRequests;

    /**
     * تعداد ردیف هر صفحه، با سقف تا یک درخواست نتواند کل جدول را بکشد.
     *
     * @see docs/ARCHITECTURE.md بخش ۵ — صفحه‌بندی
     */
    protected function perPage(Request $request, int $default = 20, int $max = 100): int
    {
        $perPage = (int) $request->integer('per_page', $default);

        return max(1, min($perPage, $max));
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Shop;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\ShopPages;
use Illuminate\Http\JsonResponse;

/**
 * صفحه‌های اطلاعاتی فروشگاه (درباره ما، قوانین، …). عمومی است.
 *
 * @see ShopPages
 */
class PageController extends Controller
{
    public function __construct(private readonly ShopPages $pages) {}

    public function show(string $slug): JsonResponse
    {
        $page = $this->pages->find($slug);

        if ($page === null) {
            throw ApiException::notFound('این صفحه پیدا نشد.');
        }

        return ApiResponse::ok(['page' => $page]);
    }
}

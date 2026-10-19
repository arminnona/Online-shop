<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Excel\ExcelImportResult;
use App\Domain\Excel\InventorySpreadsheet;
use App\Domain\Excel\PriceSpreadsheet;
use App\Domain\Excel\ProductSpreadsheet;
use App\Domain\Identity\Permissions;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use App\Support\ErrorCode;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * ورود و خروج اکسل — محصولات، قیمت‌ها و موجودی (SPEC بخش ۱۸).
 */
class ExcelController extends Controller
{
    public function __construct(
        private readonly ProductSpreadsheet $products,
        private readonly PriceSpreadsheet $prices,
        private readonly InventorySpreadsheet $inventory,
    ) {}

    /** سقف حجم فایل ورودی، کیلوبایت. */
    private const MAX_FILE_KB = 5120;

    /** @var list<string> */
    private const FILE_RULES = ['required', 'file', 'mimes:xlsx,csv', 'max:'.self::MAX_FILE_KB];

    /**
     * اجرای ورود فایل با مدیریت خطای کلی.
     *
     * فقط پیام RuntimeException/ApiException (خطای تجاری، مثل «فایل
     * بیش از حد ردیف دارد») به کاربر می‌رسد؛ هر خطای دیگر (فایل خراب،
     * خطای کتابخانه، دیتابیس) لاگ می‌شود و پیام عمومی برمی‌گردد تا
     * مسیر فایل یا جزئیات داخلی درز نکند.
     *
     * @param  Closure(): ExcelImportResult  $import
     */
    private function runImport(Closure $import): JsonResponse
    {
        try {
            return ApiResponse::ok($import()->toArray());
        } catch (ValidationException|ApiException $e) {
            throw $e;
        } catch (RuntimeException $e) {
            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $e->getMessage(), ['file' => [$e->getMessage()]]);
        } catch (Throwable $e) {
            Log::error('Excel import failed', ['exception' => $e]);

            $message = 'خواندن فایل ناموفق بود؛ فایل را بررسی کنید (فقط xlsx یا csv معتبر).';

            throw ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, ['file' => [$message]]);
        }
    }

    public function exportProducts(): StreamedResponse
    {
        return $this->products->export();
    }

    public function importProducts(Request $request): JsonResponse
    {
        $request->validate(['file' => self::FILE_RULES]);

        $user = $request->user();

        return $this->runImport(fn (): ExcelImportResult => $this->products->import(
            $request->file('file')->getRealPath(),
            $user?->id,
            canEditPrices: $user !== null && $user->can(Permissions::PRICES_EDIT),
        ));
    }

    public function exportPrices(): StreamedResponse
    {
        return $this->prices->export();
    }

    public function importPrices(Request $request): JsonResponse
    {
        $request->validate(['file' => self::FILE_RULES]);

        return $this->runImport(fn (): ExcelImportResult => $this->prices->import($request->file('file')->getRealPath()));
    }

    public function exportInventory(): StreamedResponse
    {
        return $this->inventory->export();
    }

    public function importInventory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'file' => self::FILE_RULES,
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ], [
            'reason.required' => 'دلیل اصلاح پیش‌فرض را بنویسید؛ هر ردیف می‌تواند دلیل خودش را هم داشته باشد.',
        ]);

        return $this->runImport(fn (): ExcelImportResult => $this->inventory->import(
            $request->file('file')->getRealPath(),
            $validated['reason'],
            $request->user()?->id,
        ));
    }
}

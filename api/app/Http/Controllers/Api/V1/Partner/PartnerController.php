<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Partner;

use App\Domain\Excel\SpreadsheetIO;
use App\Domain\Identity\UserType;
use App\Domain\Ledger\PartnerStatement;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Owner;
use App\Models\Settlement;
use App\Support\ApiResponse;
use App\Support\JalaliDateRange;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * پنل شریک — فقط خواندنی و **فقط داده خود شریک** (SPEC بخش ۱۸).
 *
 * شریک از روی حساب واردشده پیدا می‌شود، نه از پارامتر مسیر: هیچ شناسه‌ای
 * از بیرون نمی‌آید که بشود عوضش کرد و صورت‌حساب شریک دیگری را دید. حساب و
 * شریک را ادمین در صفحهٔ «شرکا» به هم وصل می‌کند (`LinkPartnerAccount`).
 *
 * محاسبه همان گزارش ادمین است (`PartnerStatement`)، تا شریک و ادمین یک عدد ببینند.
 */
class PartnerController extends Controller
{
    /** صورت‌حساب در بازه: فروش، سود و کارمزد، موجودی و مانده؛ `?export=1` اکسل. */
    public function statement(Request $request, PartnerStatement $statement): JsonResponse|StreamedResponse
    {
        $owner = $this->owner($request);
        $range = JalaliDateRange::fromRequest($request->string('from')->toString(), $request->string('to')->toString());

        $data = $statement->for($owner, $range);

        if ($request->boolean('export')) {
            [$header, $rows] = PartnerStatement::sheet($data['invoices']);

            return SpreadsheetIO::download('my-sales.xlsx', $header, $rows);
        }

        return ApiResponse::ok($data);
    }

    /** تسویه‌های انجام‌شده، تازه‌ترین اول. */
    public function settlements(Request $request): JsonResponse
    {
        $owner = $this->owner($request);

        return ApiResponse::ok(
            Settlement::query()
                ->where('owner_id', $owner->id)
                ->orderByDesc('id')
                ->get()
                ->map(fn (Settlement $settlement): array => [
                    'id' => $settlement->id,
                    'created_at' => $settlement->created_at->toIso8601String(),
                    'amount_rial' => $settlement->amount_rial,
                    'method' => $settlement->method,
                    'reference' => $settlement->reference,
                ])
                ->all(),
        );
    }

    private function owner(Request $request): Owner
    {
        $user = $request->user();

        if ($user === null || $user->type !== UserType::Partner) {
            throw ApiException::forbidden('این بخش برای حساب شریک است.');
        }

        $owner = Owner::query()->where('user_id', $user->id)->first();

        if ($owner === null) {
            throw ApiException::forbidden('حساب شما هنوز به شریکی وصل نشده است؛ با مدیر فروشگاه تماس بگیرید.');
        }

        return $owner;
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Ledger;

use App\Domain\Identity\Mobile;
use App\Domain\Identity\UserType;
use App\Exceptions\ApiException;
use App\Models\Owner;
use App\Models\User;
use App\Support\ErrorCode;

/**
 * حساب ورود شریک به پنل خودش، با شماره موبایل.
 *
 *   • شماره خالی: شریک حسابی ندارد (حساب قبلی جدا می‌شود، پاک نمی‌شود).
 *   • شماره‌ای که حسابی ندارد: حساب تازه از نوع «شریک»، بی‌رمز؛ ورود با کد پیامکی.
 *   • شماره‌ای که حساب «شریک» دارد و به شریک دیگری وصل نیست: همان وصل می‌شود.
 *   • شماره‌ای که حساب مشتری یا کارمند دارد: رد. هر حساب یک نوع دارد، و
 *     پنل شریک مبلغ خرید و سود شرکا را نشان می‌دهد که جای مشتری نیست.
 */
final class LinkPartnerAccount
{
    public function __invoke(Owner $owner, ?string $mobileInput): void
    {
        $input = trim((string) $mobileInput);

        if ($input === '') {
            $owner->update(['user_id' => null]);

            return;
        }

        $mobile = Mobile::normalize($input);

        if ($mobile === null) {
            throw $this->invalid('شماره موبایل معتبر نیست.');
        }

        $user = User::query()->where('mobile', $mobile)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => $owner->name,
                'mobile' => $mobile,
                'password' => null,
                'type' => UserType::Partner,
                'is_active' => true,
            ]);
        } elseif ($user->type !== UserType::Partner) {
            throw $this->invalid(sprintf('این شماره حساب %s است و نمی‌تواند حساب شریک باشد.', $user->type->label()));
        } elseif (Owner::query()->where('user_id', $user->id)->whereKeyNot($owner->id)->exists()) {
            throw $this->invalid('این شماره به شریک دیگری وصل است.');
        }

        $owner->update(['user_id' => $user->id]);
    }

    private function invalid(string $message): ApiException
    {
        return ApiException::unprocessable(ErrorCode::VALIDATION_FAILED, $message, ['account_mobile' => [$message]]);
    }
}

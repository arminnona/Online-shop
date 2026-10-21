<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

/**
 * ثبت سفارش توسط کارمند به‌جای مشتری.
 *
 * `exceed` اجازهٔ عبور از حد استاندارد چک است (سقف اعتبار، مدت، تاریخ،
 * رأس و نرخ افزوده). عبور بی‌صدا نیست: هر مورد یک هشدار متنی می‌سازد و تا
 * `confirmed` نیامده سفارش ثبت نمی‌شود. کنترلر فقط به کسی که دسترسی
 * `orders.exceed_limits` دارد `exceed` را روشن می‌کند.
 *
 * @see docs/ADMIN_ORDER_DESK.md
 */
final readonly class OrderOverride
{
    public function __construct(
        public int $userId,
        public bool $exceed = false,
        public bool $confirmed = false,
        /** درصد افزودهٔ ثابتِ چک به‌جای طرح کالا؛ فقط با `exceed`. */
        public ?float $markupPercent = null,
        /** کل سفارش (بعد از نرخ افزوده و مدت) چکی شود؛ فقط با `exceed`. */
        public bool $allCheque = false,
    ) {}
}

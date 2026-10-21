<?php

declare(strict_types=1);

namespace App\Domain\Identity;

/**
 * فهرست دسترسی‌های جزئی و نقش‌های پیش‌فرض.
 *
 * نقش‌ها از پنل قابل ساخت و ویرایش‌اند؛ این فهرست فقط نقطه شروع نصب است
 * و پس از آن ادمین می‌تواند هر نقشی را عوض کند.
 *
 * دسترسی همیشه سمت API بررسی می‌شود. پنهان کردن دکمه در فرانت فقط برای
 * راحتی است، نه امنیت.
 *
 * @see docs/SPEC.md بخش ۱۷ — docs/ARCHITECTURE.md بخش ۵
 */
final class Permissions
{
    // ─── کاتالوگ ────────────────────────────────────────────────────
    public const CATALOG_VIEW = 'catalog.view';

    public const CATALOG_EDIT = 'catalog.edit';

    public const CATALOG_DELETE = 'catalog.delete';

    // ─── قیمت و سقف ─────────────────────────────────────────────────
    public const PRICES_VIEW = 'prices.view';

    public const PRICES_EDIT = 'prices.edit';

    public const FESTIVALS_EDIT = 'festivals.edit';

    public const LIMITS_EDIT = 'limits.edit';

    // ─── مشتری و گروه ───────────────────────────────────────────────
    public const CUSTOMERS_VIEW = 'customers.view';

    public const CUSTOMERS_EDIT = 'customers.edit';

    public const CUSTOMER_GROUPS_EDIT = 'customer_groups.edit';

    // ─── سطح و امتیاز ───────────────────────────────────────────────
    public const LOYALTY_VIEW = 'loyalty.view';

    public const LOYALTY_MANAGE = 'loyalty.manage';

    public const LOYALTY_ADJUST = 'loyalty.adjust';

    // ─── انبار ──────────────────────────────────────────────────────
    public const INVENTORY_VIEW = 'inventory.view';

    public const INVENTORY_RECEIVE = 'inventory.receive';

    public const INVENTORY_ADJUST = 'inventory.adjust';

    /** بهای تمام‌شده، ارزش موجودی و نام مالک‌ها. */
    public const INVENTORY_VIEW_COSTS = 'inventory.view_costs';

    public const OWNERSHIP_VIEW = 'ownership.view';

    public const OWNERSHIP_TRANSFER = 'ownership.transfer';

    // ─── سفارش ──────────────────────────────────────────────────────
    public const ORDERS_VIEW = 'orders.view';

    public const ORDERS_CONFIRM = 'orders.confirm';

    public const ORDERS_PICK = 'orders.pick';

    public const ORDERS_PACK = 'orders.pack';

    public const ORDERS_SHIP = 'orders.ship';

    public const ORDERS_DELIVER = 'orders.deliver';

    public const ORDERS_CANCEL = 'orders.cancel';

    public const ORDERS_RETURN = 'orders.return';

    /** ثبت سفارش و ادامهٔ سبد به‌جای مشتری. */
    public const ORDERS_CREATE_FOR_CUSTOMER = 'orders.create_for_customer';

    /** عبور از سقف و تاریخ استاندارد چک هنگام ثبت سفارش برای مشتری. */
    public const ORDERS_EXCEED_LIMITS = 'orders.exceed_limits';

    // ─── پرداخت ─────────────────────────────────────────────────────
    public const PAYMENTS_VIEW = 'payments.view';

    public const PAYMENTS_REVIEW = 'payments.review';

    public const CHEQUES_MANAGE = 'cheques.manage';

    /** تأیید شناسهٔ صیاد چک‌ها؛ جدا تا فقط به مالی داده شود. */
    public const CHEQUES_VERIFY_SAYAD = 'cheques.verify_sayad';

    // ─── شرکا و مالی ────────────────────────────────────────────────
    public const PARTNERS_VIEW = 'partners.view';

    public const PARTNERS_EDIT = 'partners.edit';

    public const SETTLEMENTS_MANAGE = 'settlements.manage';

    public const CREDIT_VIEW = 'credit.view';

    // ─── گزارش ──────────────────────────────────────────────────────
    public const REPORTS_SALES = 'reports.sales';

    public const REPORTS_FINANCE = 'reports.finance';

    public const REPORTS_INVENTORY = 'reports.inventory';

    // ─── سیستم ──────────────────────────────────────────────────────
    public const USERS_MANAGE = 'users.manage';

    public const ROLES_MANAGE = 'roles.manage';

    public const SETTINGS_MANAGE = 'settings.manage';

    public const ACTIVITY_LOG_VIEW = 'activity_log.view';

    // ─── نظرات ───────────────────────────────────────────────────────
    public const REVIEWS_MODERATE = 'reviews.moderate';

    // ─── پشتیبانی ───────────────────────────────────────────────────
    public const TICKETS_VIEW = 'tickets.view';

    public const TICKETS_REPLY = 'tickets.reply';

    /**
     * همه دسترسی‌ها، همراه نام فارسی برای نمایش در پنل نقش‌ها.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            self::CATALOG_VIEW => 'دیدن کاتالوگ',
            self::CATALOG_EDIT => 'ویرایش دسته، محصول و پکیج',
            self::CATALOG_DELETE => 'حذف از کاتالوگ',

            self::PRICES_VIEW => 'دیدن قیمت‌ها',
            self::PRICES_EDIT => 'ویرایش قیمت پایه، گروهی و پله‌ای',
            self::FESTIVALS_EDIT => 'ویرایش جشنواره',
            self::LIMITS_EDIT => 'ویرایش سقف خرید',

            self::CUSTOMERS_VIEW => 'دیدن مشتری‌ها',
            self::CUSTOMERS_EDIT => 'ویرایش مشتری و درصد اعتبار',
            self::CUSTOMER_GROUPS_EDIT => 'ویرایش گروه‌های مشتری',

            self::LOYALTY_VIEW => 'دیدن سطح‌ها و امتیاز مشتری‌ها',
            self::LOYALTY_MANAGE => 'مدیریت سطح‌ها، قفل سطح و سقف چک مشتری',
            self::LOYALTY_ADJUST => 'تغییر دستی امتیاز مشتری',

            self::INVENTORY_VIEW => 'دیدن موجودی',
            self::INVENTORY_RECEIVE => 'ثبت رسید ورود',
            self::INVENTORY_ADJUST => 'اصلاح موجودی',
            self::INVENTORY_VIEW_COSTS => 'دیدن بهای تمام‌شده و ارزش موجودی',
            self::OWNERSHIP_VIEW => 'دیدن دفتر مالکیت',
            self::OWNERSHIP_TRANSFER => 'جابجایی مالکیت',

            self::ORDERS_VIEW => 'دیدن سفارش‌ها',
            self::ORDERS_CONFIRM => 'تأیید سفارش',
            self::ORDERS_PICK => 'جمع‌آوری',
            self::ORDERS_PACK => 'بسته‌بندی',
            self::ORDERS_SHIP => 'ارسال و کد رهگیری',
            self::ORDERS_DELIVER => 'ثبت تحویل',
            self::ORDERS_CANCEL => 'لغو سفارش',
            self::ORDERS_RETURN => 'ثبت مرجوعی',
            self::ORDERS_CREATE_FOR_CUSTOMER => 'ثبت سفارش برای مشتری',
            self::ORDERS_EXCEED_LIMITS => 'عبور از سقف و تاریخ استاندارد چک',

            self::PAYMENTS_VIEW => 'دیدن پرداخت‌ها',
            self::PAYMENTS_REVIEW => 'بررسی و تأیید پرداخت',
            self::CHEQUES_MANAGE => 'مدیریت چک‌ها',
            self::CHEQUES_VERIFY_SAYAD => 'تأیید صیادی چک',

            self::PARTNERS_VIEW => 'دیدن شرکا',
            self::PARTNERS_EDIT => 'ویرایش شرکا و درصد سهم',
            self::SETTLEMENTS_MANAGE => 'تسویه با شرکا',
            self::CREDIT_VIEW => 'دیدن اعتبار مشتری‌ها',

            self::REPORTS_SALES => 'گزارش‌های فروش',
            self::REPORTS_FINANCE => 'گزارش‌های مالی',
            self::REPORTS_INVENTORY => 'گزارش‌های موجودی',

            self::USERS_MANAGE => 'مدیریت کاربران',
            self::ROLES_MANAGE => 'مدیریت نقش‌ها و دسترسی‌ها',
            self::SETTINGS_MANAGE => 'مدیریت تنظیمات',
            self::ACTIVITY_LOG_VIEW => 'دیدن لاگ تغییرات',

            self::REVIEWS_MODERATE => 'تأیید نظرات مشتری',

            self::TICKETS_VIEW => 'دیدن تیکت‌های پشتیبانی',
            self::TICKETS_REPLY => 'پاسخ به تیکت‌ها و بستن آن‌ها',
        ];
    }

    /**
     * نقش‌های پیش‌فرض و دسترسی‌هایشان.
     *
     * «مدیر کل» فهرست ندارد: با Gate::before همه دسترسی‌ها را می‌گیرد، پس
     * دسترسی تازه‌ای که در فازهای بعد اضافه شود هم شامل او می‌شود.
     *
     * @return array<string, list<string>>
     */
    public static function defaultRoles(): array
    {
        return [
            Roles::SUPER_ADMIN => [],

            Roles::SALES_MANAGER => [
                self::CATALOG_VIEW,
                self::PRICES_VIEW, self::PRICES_EDIT,
                self::FESTIVALS_EDIT, self::LIMITS_EDIT,
                self::CUSTOMERS_VIEW, self::CUSTOMERS_EDIT, self::CUSTOMER_GROUPS_EDIT,
                self::LOYALTY_VIEW, self::LOYALTY_MANAGE, self::LOYALTY_ADJUST,
                self::ORDERS_VIEW, self::ORDERS_CONFIRM, self::ORDERS_CANCEL, self::ORDERS_RETURN,
                self::ORDERS_CREATE_FOR_CUSTOMER,
                self::INVENTORY_VIEW, self::INVENTORY_VIEW_COSTS,
                self::REPORTS_SALES,
                self::REVIEWS_MODERATE,
                self::TICKETS_VIEW, self::TICKETS_REPLY,
            ],

            Roles::ACCOUNTANT => [
                self::ORDERS_VIEW, self::ORDERS_RETURN,
                self::PAYMENTS_VIEW, self::PAYMENTS_REVIEW, self::CHEQUES_MANAGE, self::CHEQUES_VERIFY_SAYAD,
                self::PARTNERS_VIEW, self::SETTLEMENTS_MANAGE,
                self::OWNERSHIP_VIEW, self::OWNERSHIP_TRANSFER,
                self::CREDIT_VIEW,
                self::CUSTOMERS_VIEW, self::LOYALTY_VIEW,
                self::REPORTS_FINANCE, self::REPORTS_SALES,
            ],

            Roles::WAREHOUSE_KEEPER => [
                self::CATALOG_VIEW,
                self::INVENTORY_VIEW, self::INVENTORY_VIEW_COSTS, self::INVENTORY_RECEIVE, self::INVENTORY_ADJUST,
                self::OWNERSHIP_VIEW, self::OWNERSHIP_TRANSFER,
                self::ORDERS_VIEW, self::ORDERS_PICK, self::ORDERS_PACK,
                self::REPORTS_INVENTORY,
            ],

            Roles::SHIPPING_CLERK => [
                self::ORDERS_VIEW, self::ORDERS_SHIP, self::ORDERS_DELIVER,
            ],

            Roles::PRODUCT_OPERATOR => [
                self::CATALOG_VIEW, self::CATALOG_EDIT,
                self::PRICES_VIEW,
                self::INVENTORY_VIEW,
            ],

            // شریک و مشتری دسترسی پنل ادمین ندارند: پنل خودشان با
            // auth:sanctum و نوع کاربر محافظت می‌شود.
            Roles::PARTNER => [],
            Roles::CUSTOMER => [],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Support;

/**
 * صفحه‌های اطلاعاتی فروشگاه (درباره ما، قوانین، …) — متنشان از تنظیمات می‌آید.
 *
 * هر صفحه یک متن نمونهٔ پیش‌فرض دارد (resources/pages) که ادمین ویرایش می‌کند.
 * صفحه‌ای که خالی ذخیره شود «وجود ندارد»: نه لینکی در پابرگ می‌گیرد و نه آدرسش
 * چیزی جز ۴۰۴ نشان می‌دهد.
 * «تماس با ما» استثناست: تلفن و نشانی و ایمیل فروشگاه خودشان محتوای آن‌اند
 * و متن `pages.contact` فقط اضافه می‌شود (ساعت کاری و مانند آن).
 *
 * قالب متن ساده است: پاراگراف با خط خالی جدا می‌شود و خطی که با «## »
 * شروع شود عنوان است («## [truck] ارسال» با آیکون) — در «پرسش‌های پرتکرار»
 * هر عنوان یک پرسش است. خط «- » ردیف فهرست و «![توضیح](مسیر)» عکس است.
 */
final class ShopPages
{
    /** نامک → عنوان، به ترتیب نمایش در پابرگ. */
    public const TITLES = [
        'about' => 'درباره ما',
        'contact' => 'تماس با ما',
        'faq' => 'پرسش‌های پرتکرار',
        'terms' => 'قوانین و شرایط',
        'returns' => 'شرایط مرجوعی',
        'privacy' => 'حریم خصوصی',
    ];

    /** سقف طول متن هر صفحه (نویسه). */
    public const MAX_LENGTH = 20000;

    public function __construct(private readonly Settings $settings) {}

    /**
     * صفحه‌هایی که محتوا دارند، برای پابرگ و نقشهٔ سایت.
     *
     * @return list<array{slug: string, title: string}>
     */
    public function available(): array
    {
        $pages = [];

        foreach (self::TITLES as $slug => $title) {
            if ($this->find($slug) !== null) {
                $pages[] = ['slug' => $slug, 'title' => $title];
            }
        }

        return $pages;
    }

    /**
     * @return array{slug: string, title: string, body: string, contact: array{phone: string, email: string, address: string}|null}|null
     */
    public function find(string $slug): ?array
    {
        if (! array_key_exists($slug, self::TITLES)) {
            return null;
        }

        $body = trim((string) $this->settings->get("pages.{$slug}"));
        $contact = null;

        if ($slug === 'contact') {
            $contact = [
                'phone' => trim((string) $this->settings->get('brand.phone')),
                'email' => trim((string) $this->settings->get('brand.email')),
                'address' => trim((string) $this->settings->get('brand.address')),
            ];

            if ($body === '' && implode('', $contact) === '') {
                return null;
            }
        } elseif ($body === '') {
            return null;
        }

        return ['slug' => $slug, 'title' => self::TITLES[$slug], 'body' => $body, 'contact' => $contact];
    }
}

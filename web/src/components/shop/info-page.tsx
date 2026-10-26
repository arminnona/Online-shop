import type { Metadata } from "next";
import { notFound } from "next/navigation";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import { IconMail, IconPhone, IconPin } from "@/components/shop/icons";
import { serverGet } from "@/lib/api/server";
import type { ShopPage } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحه‌های اطلاعاتی فروشگاه (درباره ما، قوانین، …) — متن از تنظیمات ادمین.
 *
 * قالب متن ساده است: خط خالی پاراگراف را جدا می‌کند و خطی که با «## »
 * شروع شود عنوان است. صفحهٔ بی‌متن در API نیست و اینجا ۴۰۴ می‌شود.
 *
 * @see api/app/Support/ShopPages.php
 */
async function load(slug: string): Promise<ShopPage | null> {
  const result = await serverGet<{ page: ShopPage }>(`/shop/pages/${slug}`);

  return result?.data?.page ?? null;
}

export async function infoPageMetadata(slug: string): Promise<Metadata> {
  const page = await load(slug);

  return page === null ? {} : { title: page.title };
}

export async function InfoPage({ slug }: { slug: string }) {
  const page = await load(slug);

  if (page === null) notFound();

  const blocks = page.body
    .split(/\n\s*\n/)
    .map((block) => block.trim())
    .filter((block) => block !== "");

  const contact = page.contact;

  return (
    <div className="shop-wrap max-w-3xl space-y-6 pb-10">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: page.title }]} />

      <h1 className="text-xl font-bold sm:text-2xl">{page.title}</h1>

      {contact !== null && (
        <ul className="glass-card space-y-3 rounded-3xl p-5 text-sm">
          {contact.phone !== "" && (
            <li className="flex items-center gap-2">
              <IconPhone className="text-ink-muted size-4.5 shrink-0" />
              <a
                href={`tel:${contact.phone}`}
                dir="ltr"
                data-numeric
                className="hover:underline"
              >
                {toPersianDigits(contact.phone)}
              </a>
            </li>
          )}
          {contact.email !== "" && (
            <li className="flex items-center gap-2">
              <IconMail className="text-ink-muted size-4.5 shrink-0" />
              <a href={`mailto:${contact.email}`} dir="ltr" className="hover:underline">
                {contact.email}
              </a>
            </li>
          )}
          {contact.address !== "" && (
            <li className="flex items-start gap-2 leading-7">
              <IconPin className="text-ink-muted mt-1 size-4.5 shrink-0" />
              {contact.address}
            </li>
          )}
        </ul>
      )}

      {blocks.length > 0 && (
        <article className="glass-card space-y-4 rounded-3xl p-5 text-sm leading-8 sm:p-7">
          {blocks.map((block, index) => {
            const [first, ...rest] = block.split("\n");

            if (first.startsWith("## ")) {
              return (
                <section key={index} className="space-y-1.5">
                  <h2 className="text-base font-bold">{first.slice(3).trim()}</h2>
                  {rest.length > 0 && (
                    <p className="whitespace-pre-line">{rest.join("\n")}</p>
                  )}
                </section>
              );
            }

            return (
              <p key={index} className="whitespace-pre-line">
                {block}
              </p>
            );
          })}
        </article>
      )}
    </div>
  );
}

import type { Metadata } from "next";
import { notFound } from "next/navigation";
import type { ReactNode } from "react";

import { Breadcrumbs } from "@/components/shop/breadcrumbs";
import {
  IconBox,
  IconHeadset,
  IconInfo,
  IconMail,
  IconPhone,
  IconPin,
  IconReceipt,
  IconShield,
  IconStar,
} from "@/components/shop/icons";
import { PageContent } from "@/components/shop/page-content";
import { serverGet } from "@/lib/api/server";
import type { ShopPage } from "@/lib/api/shop";
import { toPersianDigits } from "@/lib/format";

/**
 * صفحه‌های اطلاعاتی فروشگاه (درباره ما، قوانین، …) — متن از تنظیمات ادمین.
 *
 * قالب متن در `PageContent` آمده (عنوان با آیکون، فهرست، عکس). صفحه‌ای که
 * خالی ذخیره شده در API نیست و اینجا ۴۰۴ می‌شود.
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

const HERO_ICONS: Record<string, ReactNode> = {
  about: <IconStar className="size-6" />,
  contact: <IconHeadset className="size-6" />,
  faq: <IconInfo className="size-6" />,
  terms: <IconReceipt className="size-6" />,
  returns: <IconBox className="size-6" />,
  privacy: <IconShield className="size-6" />,
};

export async function InfoPage({ slug }: { slug: string }) {
  const page = await load(slug);

  if (page === null) notFound();

  const contact = page.contact;

  return (
    <div className="shop-wrap max-w-4xl space-y-4 pb-10">
      <Breadcrumbs trail={[{ label: "خانه", href: "/" }, { label: page.title }]} />

      <PageContent
        body={page.body}
        accordion={slug === "faq"}
        hero={{
          title: page.title,
          icon: HERO_ICONS[slug] ?? <IconInfo className="size-6" />,
        }}
      />

      {contact !== null && (
        <div className="grid gap-3 sm:grid-cols-3">
          {contact.phone !== "" && (
            <ContactCard icon={<IconPhone className="size-5" />} label="تلفن">
              <a
                href={`tel:${contact.phone}`}
                dir="ltr"
                data-numeric
                className="hover:underline"
              >
                {toPersianDigits(contact.phone)}
              </a>
            </ContactCard>
          )}
          {contact.email !== "" && (
            <ContactCard icon={<IconMail className="size-5" />} label="ایمیل">
              <a href={`mailto:${contact.email}`} dir="ltr" className="hover:underline">
                {contact.email}
              </a>
            </ContactCard>
          )}
          {contact.address !== "" && (
            <ContactCard icon={<IconPin className="size-5" />} label="آدرس">
              {contact.address}
            </ContactCard>
          )}
        </div>
      )}
    </div>
  );
}

function ContactCard({
  icon,
  label,
  children,
}: {
  icon: ReactNode;
  label: string;
  children: ReactNode;
}) {
  return (
    <div className="glass-card flex items-start gap-3 rounded-3xl p-4">
      <span className="bg-brand-tint text-brand flex size-10 shrink-0 items-center justify-center rounded-2xl">
        {icon}
      </span>
      <div className="min-w-0 space-y-0.5 text-sm leading-7">
        <p className="text-ink-muted text-xs">{label}</p>
        <div className="text-ink font-medium break-words">{children}</div>
      </div>
    </div>
  );
}

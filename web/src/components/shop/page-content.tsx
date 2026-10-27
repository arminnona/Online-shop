import type { ReactNode } from "react";

import {
  IconBox,
  IconCheck,
  IconCheque,
  IconClock,
  IconClose,
  IconHeadset,
  IconHeart,
  IconInfo,
  IconMail,
  IconPhone,
  IconPin,
  IconReceipt,
  IconShield,
  IconStar,
  IconTag,
  IconTruck,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { cn } from "@/lib/cn";

/**
 * متن صفحه‌های اطلاعاتی (درباره ما، قوانین، …) به شکل کارت‌های آیکون‌دار.
 *
 * قالب متن عمداً ساده است تا ادمین بی‌ابزار بنویسد:
 *
 *   ## [truck] عنوان     → کارت تازه با آیکون (آیکون اختیاری است)
 *   - ردیف              → فهرست
 *   ![توضیح](مسیر)      → عکس (مسیر آپلودی یا آدرس https)
 *   **پررنگ**            → متن پررنگ
 *   خط خالی             → پاراگراف تازه
 *
 * متنِ پیش از اولین عنوان، مقدمهٔ بالای صفحه است. در «پرسش‌های پرتکرار»
 * (`accordion`) هر کارت باز و بسته می‌شود.
 *
 * بی‌وابستگی به سرور است تا پیش‌نمایش پنل ادمین هم از همین استفاده کند.
 */
export const PAGE_ICONS = {
  truck: { icon: IconTruck, label: "ارسال" },
  wallet: { icon: IconWallet, label: "پرداخت" },
  cheque: { icon: IconCheque, label: "چک" },
  receipt: { icon: IconReceipt, label: "فاکتور" },
  box: { icon: IconBox, label: "کالا" },
  tag: { icon: IconTag, label: "قیمت" },
  shield: { icon: IconShield, label: "امنیت" },
  user: { icon: IconUser, label: "حساب" },
  headset: { icon: IconHeadset, label: "پشتیبانی" },
  clock: { icon: IconClock, label: "زمان" },
  phone: { icon: IconPhone, label: "تلفن" },
  mail: { icon: IconMail, label: "ایمیل" },
  pin: { icon: IconPin, label: "آدرس" },
  star: { icon: IconStar, label: "ستاره" },
  heart: { icon: IconHeart, label: "قلب" },
  check: { icon: IconCheck, label: "تیک" },
  close: { icon: IconClose, label: "ضربدر" },
  info: { icon: IconInfo, label: "اطلاعات" },
} as const;

export type PageIconName = keyof typeof PAGE_ICONS;

type Block =
  | { kind: "text"; text: string }
  | { kind: "list"; items: string[] }
  | { kind: "image"; alt: string; src: string };

type Section = { title: string; icon: PageIconName | null; blocks: Block[] };

const HEADING = /^##\s+(?:\[([a-z]+)\]\s*)?(.+)$/;
const IMAGE = /^!\[([^\]]*)\]\(([^)\s]+)\)$/;

export function parsePageText(body: string): { intro: Block[]; sections: Section[] } {
  const intro: Block[] = [];
  const sections: Section[] = [];
  let target = intro;
  let paragraph: string[] = [];
  let list: string[] | null = null;

  const flush = () => {
    if (paragraph.length > 0) target.push({ kind: "text", text: paragraph.join("\n") });
    if (list !== null) target.push({ kind: "list", items: list });
    paragraph = [];
    list = null;
  };

  for (const raw of body.split("\n")) {
    const line = raw.trim();
    const heading = HEADING.exec(line);
    const image = IMAGE.exec(line);

    if (heading !== null) {
      flush();
      const name = heading[1];
      const icon =
        name !== undefined && name in PAGE_ICONS ? (name as PageIconName) : null;
      const section: Section = { title: heading[2].trim(), icon, blocks: [] };
      sections.push(section);
      target = section.blocks;
    } else if (image !== null) {
      flush();
      target.push({ kind: "image", alt: image[1], src: image[2] });
    } else if (line.startsWith("- ")) {
      if (paragraph.length > 0) flush();
      list = [...(list ?? []), line.slice(2).trim()];
    } else if (line === "") {
      flush();
    } else {
      if (list !== null) flush();
      paragraph.push(line);
    }
  }

  flush();

  return { intro, sections };
}

/** مسیر آپلودی از `/files/` سرو می‌شود؛ آدرس کامل فقط با https پذیرفته است. */
function imageSrc(src: string): string | null {
  if (src.startsWith("https://")) return src;
  if (/^[\w./-]+$/.test(src) && !src.includes(".."))
    return `/files/${src.replace(/^\/+/, "")}`;
  return null;
}

/** `**پررنگ**` — تنها قالب درون خطی. */
function Inline({ text }: { text: string }) {
  const parts = text.split(/\*\*(.+?)\*\*/g);

  return parts.map((part, index) =>
    index % 2 === 1 ? (
      <strong key={index} className="text-ink font-bold">
        {part}
      </strong>
    ) : (
      part
    ),
  );
}

function Blocks({ blocks }: { blocks: Block[] }) {
  return blocks.map((block, index) => {
    if (block.kind === "list") {
      return (
        <ul key={index} className="space-y-2">
          {block.items.map((item, i) => (
            <li key={i} className="flex gap-2.5">
              <span className="bg-brand mt-3 size-1.5 shrink-0 rounded-full" />
              <span>
                <Inline text={item} />
              </span>
            </li>
          ))}
        </ul>
      );
    }

    if (block.kind === "image") {
      const src = imageSrc(block.src);
      if (src === null) return null;

      return (
        <figure key={index} className="space-y-2">
          {/* eslint-disable-next-line @next/next/no-img-element */}
          <img
            src={src}
            alt={block.alt}
            loading="lazy"
            className="w-full rounded-2xl object-cover"
          />
          {block.alt !== "" && (
            <figcaption className="text-ink-muted text-center text-xs">
              {block.alt}
            </figcaption>
          )}
        </figure>
      );
    }

    return (
      <p key={index} className="whitespace-pre-line">
        <Inline text={block.text} />
      </p>
    );
  });
}

function SectionIcon({ name }: { name: PageIconName | null }) {
  const Icon = PAGE_ICONS[name ?? "info"].icon;

  return (
    <span className="bg-brand-tint text-brand flex size-10 shrink-0 items-center justify-center rounded-2xl">
      <Icon className="size-5" />
    </span>
  );
}

export function PageContent({
  body,
  accordion = false,
  hero,
}: {
  body: string;
  /** هر کارت باز و بسته شود (پرسش‌های پرتکرار). */
  accordion?: boolean;
  /** بالای صفحه: عنوان و آیکون صفحه؛ مقدمهٔ متن زیرش می‌نشیند. */
  hero: { title: string; icon: ReactNode };
}) {
  const { intro, sections } = parsePageText(body);

  return (
    <div className="space-y-4">
      <header className="brand-wash overflow-hidden rounded-3xl p-5 text-white [--wash-ring:88px] sm:p-7">
        <div className="flex items-center gap-4">
          <span className="flex size-12 shrink-0 items-center justify-center rounded-2xl bg-white/15">
            {hero.icon}
          </span>
          <h1 className="text-xl font-bold sm:text-2xl">{hero.title}</h1>
        </div>
        {intro.length > 0 && (
          <div className="mt-4 space-y-3 text-sm leading-8 text-white/90 [&_strong]:text-white">
            <Blocks blocks={intro} />
          </div>
        )}
      </header>

      <div className={cn("grid gap-3", !accordion && "sm:grid-cols-2")}>
        {sections.map((section, index) =>
          accordion ? (
            <details
              key={index}
              className="glass-card group rounded-3xl p-4 sm:p-5"
              open={index === 0}
            >
              <summary className="flex cursor-pointer list-none items-center gap-3 font-bold">
                <SectionIcon name={section.icon} />
                <span className="flex-1">{section.title}</span>
                <span className="text-ink-muted text-xl leading-none transition group-open:rotate-45">
                  +
                </span>
              </summary>
              <div className="text-ink-muted mt-3 space-y-3 ps-13 text-sm leading-8">
                <Blocks blocks={section.blocks} />
              </div>
            </details>
          ) : (
            <section
              key={index}
              className={cn(
                "glass-card space-y-3 rounded-3xl p-5",
                // کارت تک‌افتادهٔ آخر یا کارت عکس‌دار تمام‌عرض می‌شود.
                (section.blocks.some((block) => block.kind === "image") ||
                  (index === sections.length - 1 && sections.length % 2 === 1)) &&
                  "sm:col-span-2",
              )}
            >
              <h2 className="flex items-center gap-3 text-base font-bold">
                <SectionIcon name={section.icon} />
                {section.title}
              </h2>
              <div className="text-ink-muted space-y-3 text-sm leading-8">
                <Blocks blocks={section.blocks} />
              </div>
            </section>
          ),
        )}
      </div>
    </div>
  );
}

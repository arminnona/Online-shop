"use client";

import * as Dialog from "@radix-ui/react-dialog";
import Image from "next/image";
import { usePathname } from "next/navigation";
import { useEffect, useState, type ComponentType, type ReactNode } from "react";

import {
  IconCheck,
  IconClose,
  IconDotsVertical,
  IconInstall,
  IconMenu,
  IconPlusSquare,
  IconShare,
  IconShield,
  IconSpark,
} from "@/components/shop/icons";
import { hidesTabBar } from "@/components/shop/mobile/mobile-tab-bar";
import { toPersianDigits } from "@/lib/format";
import {
  closeInstallGuide,
  installSnoozed,
  snoozeInstall,
  startInstall,
  useInstall,
  type InstallState,
} from "@/lib/pwa";

/**
 * دعوت به نصب اپ (PWA) روی گوشی، و راهنمای نصب مخصوص همان گوشی.
 *
 * **پیام کوچک بالای نوار زبانه‌ها**، چند ثانیه بعد از ورود، نه پنجره‌ای که جلوی
 * صفحه را بگیرد. بستنش یعنی «یک هفته دیگر نپرس». در اپ نصب‌شده و روی دسکتاپ
 * نمی‌آید، و روی صفحهٔ کالا و پرداخت هم نه (پایین صفحه مال دکمهٔ خرید است).
 *
 * **«نصب» روی اندروید** پنجرهٔ نصب خود Chrome را باز می‌کند، اگر مرورگر آماده‌اش
 * کرده باشد. وگرنه (و همیشه روی آیفون، که نصب برنامه‌نویسی ندارد) برگهٔ پایین با
 * قدم‌های همان مرورگر باز می‌شود: Safari، Chrome، Samsung Internet، Firefox، یا
 * مرورگر داخلی برنامه‌هایی مثل تلگرام که اول باید از آن بیرون آمد.
 *
 * برگه را منوی حساب («نصب اپلیکیشن») هم باز می‌کند (`openInstallGuide`).
 */
export function InstallPrompt({ name }: { name: string }) {
  const install = useInstall();
  const pathname = usePathname();
  const [ready, setReady] = useState(false);
  const [dismissed, setDismissed] = useState(false);

  useEffect(() => {
    const timer = window.setTimeout(() => setReady(true), 2500);
    return () => window.clearTimeout(timer);
  }, []);

  if (install === null) return null;

  const banner =
    ready &&
    !dismissed &&
    install.os !== "other" &&
    !install.standalone &&
    !install.installed &&
    !install.guideOpen &&
    !hidesTabBar(pathname) &&
    !installSnoozed();

  const dismiss = () => {
    snoozeInstall();
    setDismissed(true);
  };

  return (
    <>
      {banner && (
        <div className="install-rise fixed inset-x-3 bottom-[calc(max(0.75rem,env(safe-area-inset-bottom))+4.75rem)] z-40 lg:hidden">
          <div className="bg-surface/95 ring-brand/15 relative flex items-center gap-3 rounded-3xl p-3 shadow-[0_14px_34px_-14px_color-mix(in_oklab,var(--brand)_55%,transparent)] ring-1 backdrop-blur-xl">
            <AppIcon className="size-12 rounded-2xl" />

            <div className="min-w-0 flex-1">
              <p className="truncate text-sm font-bold">اپ {name} را نصب کنید</p>
              <p className="text-ink-muted text-[11px] leading-5">
                تمام‌صفحه و سریع، از صفحهٔ اصلی گوشی
              </p>
            </div>

            <button
              type="button"
              onClick={() => {
                setDismissed(true);
                void startInstall();
              }}
              className="btn-brand h-10 shrink-0 rounded-2xl px-4 text-sm font-bold transition active:scale-95"
            >
              نصب
            </button>

            <button
              type="button"
              onClick={dismiss}
              aria-label="بستن"
              className="bg-surface ring-line/70 text-ink-muted absolute -end-1.5 -top-2 grid size-6 place-items-center rounded-full shadow-sm ring-1"
            >
              <IconClose className="size-3.5" />
            </button>
          </div>
        </div>
      )}

      <Guide install={install} name={name} />
    </>
  );
}

/* ─── برگهٔ راهنما ──────────────────────────────────────────────────── */

type Step = {
  icon: ComponentType<{ className?: string }>;
  title: ReactNode;
  hint: ReactNode;
};

function Guide({ install, name }: { install: InstallState; name: string }) {
  const { os, browser, canPrompt } = install;
  const ios = os === "ios";
  const steps = stepsFor(install);

  return (
    <Dialog.Root
      open={install.guideOpen}
      onOpenChange={(open) => {
        if (open) return;
        closeInstallGuide();
        snoozeInstall();
      }}
    >
      <Dialog.Portal>
        <Dialog.Overlay className="sheet-fade fixed inset-0 z-50 bg-slate-950/40 backdrop-blur-[2px]" />
        <Dialog.Content className="sheet-up bg-surface fixed inset-x-0 bottom-0 z-50 mx-auto flex max-h-[88vh] max-w-lg flex-col rounded-t-[2rem] shadow-[0_-20px_50px_-20px_rgb(0_0_0/0.45)] outline-none">
          <span aria-hidden className="bg-line mx-auto mt-2.5 h-1.5 w-10 rounded-full" />

          <header className="flex items-center gap-3 px-5 pt-3 pb-4">
            <AppIcon className="size-14 rounded-[1.1rem]" />
            <div className="min-w-0 flex-1">
              <Dialog.Title className="truncate text-base font-bold">
                نصب اپ {name}
              </Dialog.Title>
              <Dialog.Description className="text-ink-muted text-xs">
                {browser === "inapp"
                  ? "اول صفحه را در مرورگر اصلی باز کنید"
                  : ios
                    ? "روی آیفون، در سه قدم"
                    : "روی اندروید، در سه قدم"}
              </Dialog.Description>
            </div>
            <Dialog.Close
              aria-label="بستن"
              className="bg-page-tint text-ink-muted grid size-9 shrink-0 place-items-center rounded-full"
            >
              <IconClose className="size-4" />
            </Dialog.Close>
          </header>

          <div className="space-y-4 overflow-y-auto px-5 pb-2">
            <ul className="grid grid-cols-3 gap-2 text-center text-[11px]">
              <Perk icon={IconInstall} label="تمام‌صفحه" />
              <Perk icon={IconSpark} label="باز شدن سریع" />
              <Perk icon={IconShield} label="بی‌نیاز از استور" />
            </ul>

            {canPrompt && (
              <div className="space-y-2">
                <button
                  type="button"
                  onClick={() => void startInstall()}
                  className="btn-brand flex h-12 w-full items-center justify-center gap-2 rounded-2xl text-base font-bold"
                >
                  <IconInstall className="size-5" />
                  نصب با یک لمس
                </button>
                <p className="text-ink-muted text-center text-[11px]">
                  یا از منوی مرورگر:
                </p>
              </div>
            )}

            <ol className="space-y-2.5">
              {steps.map((step, index) => (
                <li
                  key={index}
                  className="bg-page-tint/60 ring-line/50 flex items-center gap-3 rounded-2xl p-3 ring-1"
                >
                  <span className="bg-surface ring-line/70 text-brand relative grid size-11 shrink-0 place-items-center rounded-xl ring-1">
                    <step.icon className="size-6" />
                    <span className="bg-brand absolute -start-1.5 -top-1.5 grid size-5 place-items-center rounded-full text-[11px] font-bold text-white">
                      {toPersianDigits(index + 1)}
                    </span>
                  </span>
                  <div className="min-w-0">
                    <p className="text-sm font-bold">{step.title}</p>
                    <p className="text-ink-muted text-[11px] leading-5">{step.hint}</p>
                  </div>
                </li>
              ))}
            </ol>

            {browser === "inapp" && <CopyLink />}

            {ios && browser !== "safari" && browser !== "inapp" && (
              <p className="text-ink-muted text-[11px] leading-5">
                گزینه را پیدا نکردید؟ همین صفحه را در <En>Safari</En> باز کنید؛ آنجا همیشه
                هست.
              </p>
            )}
          </div>

          <footer className="px-5 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
            <Dialog.Close className="bg-page-tint ring-line/70 flex h-12 w-full items-center justify-center rounded-2xl text-base font-bold ring-1">
              فهمیدم
            </Dialog.Close>
          </footer>
        </Dialog.Content>
      </Dialog.Portal>
    </Dialog.Root>
  );
}

/** قدم‌های نصب، مخصوص سیستم‌عامل و مرورگر. نام گزینه‌ها انگلیسی و فارسی، چون زبان گوشی معلوم نیست. */
function stepsFor({ os, browser }: InstallState): Step[] {
  const added: Step = {
    icon: IconCheck,
    title: (
      <>
        بالای صفحه <En>Add</En> را بزنید
      </>
    ),
    hint: "آیکون فروشگاه روی صفحهٔ اصلی گوشی می‌نشیند؛ از همان باز کنید.",
  };

  if (browser === "inapp") {
    return [
      {
        icon: IconDotsVertical,
        title: (
          <>
            از منوی همین برنامه <En>Open in browser</En> را بزنید
          </>
        ),
        hint: `یا «باز کردن در مرورگر». اگر نبود، لینک زیر را کپی کنید و در ${os === "ios" ? "Safari" : "Chrome"} باز کنید.`,
      },
      {
        icon: IconInstall,
        title: "در مرورگر، دوباره «نصب» را بزنید",
        hint: "داخل تلگرام، اینستاگرام و مانند آن‌ها نصب ممکن نیست.",
      },
    ];
  }

  if (os === "ios") {
    return [
      {
        icon: IconShare,
        title: "دکمهٔ اشتراک‌گذاری را بزنید",
        hint:
          browser === "safari" ? (
            <>
              در نوار Safari پایین صفحه. اگر نمی‌بینیدش، اول دکمهٔ <En>•••</En> را بزنید.
            </>
          ) : (
            "کنار نوار آدرس مرورگر؛ اگر نبود، در منوی ••• است."
          ),
      },
      {
        icon: IconPlusSquare,
        title: (
          <>
            گزینهٔ <En>Add to Home Screen</En> را بزنید
          </>
        ),
        hint: "یا «افزودن به صفحهٔ اصلی». اگر نبود، فهرست را کمی بالا بکشید.",
      },
      added,
    ];
  }

  if (browser === "samsung") {
    return [
      {
        icon: IconMenu,
        title: "منوی ☰ را بزنید",
        hint: "در نوار پایین Samsung Internet.",
      },
      {
        icon: IconPlusSquare,
        title: (
          <>
            <En>Add page to</En> ← <En>Home screen</En>
          </>
        ),
        hint: "یا «افزودن صفحه به» ← «صفحهٔ اصلی».",
      },
      {
        ...added,
        title: (
          <>
            <En>Add</En> را بزنید
          </>
        ),
      },
    ];
  }

  return [
    {
      icon: IconDotsVertical,
      title: "منوی ⋮ مرورگر را بزنید",
      hint:
        browser === "firefox"
          ? "کنار نوار آدرس، بالا یا پایین صفحه."
          : "گوشهٔ بالای Chrome، کنار نوار آدرس.",
    },
    {
      icon: IconInstall,
      title: (
        <>
          <En>Install app</En> را بزنید
        </>
      ),
      hint: "یا «Add to Home screen»، «نصب برنامه»، «افزودن به صفحهٔ اصلی».",
    },
    {
      icon: IconCheck,
      title: (
        <>
          <En>Install</En> را تأیید کنید
        </>
      ),
      hint: "اپ مثل بقیهٔ برنامه‌ها در فهرست برنامه‌های گوشی می‌آید.",
    },
  ];
}

function Perk({
  icon: Icon,
  label,
}: {
  icon: ComponentType<{ className?: string }>;
  label: string;
}) {
  return (
    <li className="bg-brand-tint text-brand-fg flex flex-col items-center gap-1.5 rounded-2xl px-2 py-3 leading-4">
      <Icon className="size-5" />
      {label}
    </li>
  );
}

/** نام گزینهٔ انگلیسی مرورگر، چپ‌به‌راست و پررنگ. */
function En({ children }: { children: ReactNode }) {
  return (
    <bdi dir="ltr" className="text-brand-fg font-bold">
      {children}
    </bdi>
  );
}

function AppIcon({ className }: { className: string }) {
  return (
    <Image
      src="/pwa/icon-192.png"
      alt=""
      width={192}
      height={192}
      unoptimized
      className={`${className} shrink-0 shadow-md`}
    />
  );
}

function CopyLink() {
  const [copied, setCopied] = useState(false);
  const url = window.location.href;

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(url);
      setCopied(true);
    } catch {
      // روی HTTP کلیپ‌بورد در دسترس نیست؛ متن انتخاب‌شده می‌ماند تا دستی کپی شود.
      document.getElementById("install-url")?.focus();
    }
  };

  return (
    <div className="ring-line/70 flex items-center gap-2 rounded-2xl p-1.5 ring-1">
      <input
        id="install-url"
        readOnly
        value={url}
        dir="ltr"
        onFocus={(event) => event.target.select()}
        className="text-ink-muted min-w-0 flex-1 bg-transparent px-2 text-xs outline-none"
      />
      <button
        type="button"
        onClick={() => void copy()}
        className="btn-brand h-9 shrink-0 rounded-xl px-3 text-xs font-bold"
      >
        {copied ? "کپی شد" : "کپی لینک"}
      </button>
    </div>
  );
}

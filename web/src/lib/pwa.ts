"use client";

import { useSyncExternalStore } from "react";

/**
 * وضعیت نصب PWA روی گوشی: سیستم‌عامل، مرورگر، نصب‌شده بودن و رویداد نصب بومی.
 *
 * **اندروید** (Chrome و Edge و…) رویداد `beforeinstallprompt` می‌دهد؛ آن را نگه
 * می‌داریم تا دکمهٔ «نصب» خودِ پنجرهٔ نصب مرورگر را باز کند. این رویداد فقط روی
 * HTTPS می‌آید و ممکن است زودتر از هیدریشن برسد، پس شنونده همین‌جا در سطح ماژول
 * ثبت می‌شود (`SwRegister` در چیدمان ریشه این فایل را وارد می‌کند).
 *
 * **آیفون** هیچ رویداد و هیچ راه برنامه‌نویسی برای نصب ندارد؛ فقط راهنمای
 * قدم‌به‌قدم «Add to Home Screen» می‌ماند. پس سیستم‌عامل و مرورگر از
 * user-agent خوانده می‌شوند تا راهنمای درست نشان داده شود.
 */

export type InstallOs = "ios" | "android" | "other";

/** `inapp`: مرورگر داخلی برنامه‌ای مثل اینستاگرام که نصب از آن ممکن نیست. */
export type InstallBrowser =
  "safari" | "chrome" | "samsung" | "firefox" | "inapp" | "other";

type InstallEvent = Event & {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: "accepted" | "dismissed" }>;
};

export type InstallState = {
  os: InstallOs;
  browser: InstallBrowser;
  /** همین حالا داخل اپ نصب‌شده باز است. */
  standalone: boolean;
  /** پنجرهٔ نصب بومی مرورگر آماده است (فقط اندروید). */
  canPrompt: boolean;
  /** همین الان نصب شد (`appinstalled`). */
  installed: boolean;
  /** برگهٔ راهنمای نصب باز است. */
  guideOpen: boolean;
};

let deferred: InstallEvent | null = null;
let installed = false;
let guideOpen = false;
let snapshot: InstallState | null = null;
const listeners = new Set<() => void>();

function emit() {
  snapshot = null;
  listeners.forEach((listener) => listener());
}

if (typeof window !== "undefined") {
  window.addEventListener("beforeinstallprompt", (event) => {
    // جلوی نوار کوچک خودکار Chrome را می‌گیرد؛ نصب از دکمهٔ خودمان است.
    event.preventDefault();
    deferred = event as InstallEvent;
    emit();
  });
  window.addEventListener("appinstalled", () => {
    deferred = null;
    installed = true;
    guideOpen = false;
    emit();
  });
}

function detect(): Pick<InstallState, "os" | "browser" | "standalone"> {
  const ua = navigator.userAgent;
  // iPadOS خودش را «Macintosh» معرفی می‌کند؛ لمسی بودن جدایش می‌کند.
  const ios =
    /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  const android = /Android/.test(ua);

  const inapp =
    /FBAN|FBAV|Instagram|Line\/|Telegram|WhatsApp|Snapchat|MicroMessenger/.test(ua) ||
    (android && /; wv\)/.test(ua));

  const browser: InstallBrowser = inapp
    ? "inapp"
    : /SamsungBrowser/.test(ua)
      ? "samsung"
      : /FxiOS|Firefox/.test(ua)
        ? "firefox"
        : /CriOS|EdgiOS|OPiOS|Chrome|EdgA/.test(ua)
          ? "chrome"
          : ios && /Safari/.test(ua)
            ? "safari"
            : "other";

  const standalone =
    window.matchMedia("(display-mode: standalone)").matches ||
    (navigator as Navigator & { standalone?: boolean }).standalone === true;

  return { os: ios ? "ios" : android ? "android" : "other", browser, standalone };
}

function read(): InstallState {
  snapshot ??= {
    ...detect(),
    canPrompt: deferred !== null,
    installed,
    guideOpen,
  };
  return snapshot;
}

function subscribe(listener: () => void) {
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

/** روی سرور و پیش از هیدریشن `null`. */
export function useInstall(): InstallState | null {
  return useSyncExternalStore(subscribe, read, () => null);
}

export function openInstallGuide() {
  guideOpen = true;
  emit();
}

export function closeInstallGuide() {
  guideOpen = false;
  emit();
}

/**
 * پنجرهٔ نصب بومی اندروید. `false` اگر آماده نبود یا مشتری رد کرد. رویداد
 * فقط یک بار مصرف می‌شود؛ مرورگر اگر بخواهد دوباره می‌فرستدش.
 */
export async function promptInstall(): Promise<boolean> {
  const event = deferred;
  if (event === null) return false;

  deferred = null;
  emit();
  await event.prompt();
  const { outcome } = await event.userChoice;
  return outcome === "accepted";
}

/** دکمهٔ «نصب»: پنجرهٔ بومی اگر آماده است، وگرنه راهنمای قدم‌به‌قدم. */
export async function startInstall(): Promise<void> {
  if (deferred === null) {
    openInstallGuide();
    return;
  }
  try {
    if (!(await promptInstall())) snoozeInstall();
  } catch {
    // مرورگر پنجره را نداد (مثلاً رویداد کهنه بود)؛ راه دستی می‌ماند.
    openInstallGuide();
  }
}

/* ─── به تعویق انداختن پیام ─────────────────────────────────────────── */

const SNOOZE_KEY = "shop.install.snooze";
const SNOOZE_DAYS = 7;

/** مشتری پیام را بسته؛ تا یک هفته دوباره نمی‌آید. */
export function snoozeInstall() {
  try {
    localStorage.setItem(SNOOZE_KEY, String(Date.now() + SNOOZE_DAYS * 86_400_000));
  } catch {
    // حالت خصوصی: پیام فقط در همین بازدید پنهان می‌ماند.
  }
}

export function installSnoozed(): boolean {
  try {
    return Number(localStorage.getItem(SNOOZE_KEY) ?? 0) > Date.now();
  } catch {
    return false;
  }
}

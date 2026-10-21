"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useRef, useState } from "react";

import { IconShield, IconTruck, IconWallet } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { api } from "@/lib/api/client";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useAuth, useLogin, type AuthUser } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { toEnglishDigits, toPersianDigits } from "@/lib/format";

import { useMutation, useQueryClient } from "@tanstack/react-query";

/**
 * ورود و ثبت‌نام — **یک صفحه**.
 *
 * ثبت‌نام جدا نداریم و این یک تصمیم است، نه کم‌کاری: ورود با کد پیامکی
 * برای شماره‌ای که حساب ندارد، خودش حساب می‌سازد. فرم ثبت‌نام جدا یعنی
 * پرسیدن نام و رمز از کسی که هنوز نمی‌داند می‌خواهد خرید کند یا نه، و
 * دو مسیر برای یک کار.
 *
 * رمز هم هست، برای حساب‌هایی که رمز دارند (کارمندان، و مشتری‌هایی که
 * خودشان رمز گذاشته‌اند).
 *
 * **سبد مهمان پس از ورود حفظ می‌شود.** کوکی سبد مهمان همان لحظه به حساب
 * منتقل می‌شود؛ بدون آن، مشتری‌ای که برای پرداخت وارد می‌شود سبدش را
 * خالی می‌دید — بدترین جای ممکن برای از دست دادن سبد.
 *
 * @see docs/SPEC.md بخش ۱ و ۱۳
 */
export default function LoginPage() {
  return (
    <Suspense fallback={null}>
      <LoginCard />
    </Suspense>
  );
}

type Mode = "otp" | "password";

/**
 * فقط مسیرهای هم‌مبدأ: با یک `/` شروع شود و `//host` یا `/\host` نباشد
 * (مرورگر هر دو را آدرس بیرونی می‌داند). هر چیز دیگر → صفحه اصلی.
 */
function safeNext(raw: string | null, fallback: string): string {
  if (raw === null) return fallback;

  if (!raw.startsWith("/") || raw.startsWith("//") || raw.startsWith("/\\")) {
    return "/";
  }

  return raw;
}

function LoginCard() {
  const params = useSearchParams();
  const router = useRouter();
  const queryClient = useQueryClient();

  const next = safeNext(params.get("next"), "/account");
  const [mode, setMode] = useState<Mode>("otp");
  // از لحظه موفق شدن ورود تا رفتن به مقصد، فرم‌ها قفل‌اند تا دوباره ارسال نشوند.
  const [finishing, setFinishing] = useState(false);
  const finishingRef = useRef(false);

  // کسی که از قبل وارد شده، به مقصد برمی‌گردد و فرم ورود نمی‌بیند.
  const { user: current } = useAuth();
  useEffect(() => {
    if (current !== null && !finishingRef.current) router.replace(next);
  }, [current, next, router]);

  /**
   * پس از هر ورودی، سبد مهمان به حساب منتقل می‌شود و بعد به مقصد
   * می‌رویم.
   */
  const afterLogin = async (user: AuthUser) => {
    if (finishingRef.current) return;
    finishingRef.current = true;
    setFinishing(true);

    queryClient.setQueryData(["auth", "me"], user);

    try {
      await api.post("/shop/cart/adopt");
    } catch {
      // نبودن سبد مهمان خطا نیست؛ ورود انجام شده و نباید متوقف شود.
    }

    // قیمت‌ها و علاقه‌مندی‌های فروشگاه به گروه مشتری بسته‌اند، پس بعد از
    // ورود باید دوباره گرفته شوند، نه از کش مهمان بمانند.
    void queryClient.invalidateQueries({ queryKey: ["cart"] });
    void queryClient.invalidateQueries({ queryKey: ["shop"] });
    router.push(next);
  };

  return (
    <div className="mx-auto max-w-md space-y-5 py-6">
      {/* بنر کوچک بالای فرم: به مشتری می‌گوید **چرا** وارد می‌شود. در
          خرید عمده، دلیل ورود «دیدن قیمت خودم» است و نه رسم سایت. */}
      <section className="brand-wash relative overflow-hidden rounded-3xl px-6 py-8 text-center text-white">
        <div
          aria-hidden
          className="absolute -end-10 -top-14 size-44 rounded-full bg-white/10 blur-2xl"
        />

        <div className="relative space-y-1.5">
          <h1 className="text-2xl font-bold">ورود به حساب</h1>
          <p className="text-sm text-white/85">
            شماره‌ای که حساب ندارد، با همین ورود ساخته می‌شود.
          </p>
        </div>
      </section>

      <div className="glass-card space-y-5 rounded-3xl p-5">
        <div className="bg-page-tint flex rounded-xl p-1">
          <Tab on={mode === "otp"} onClick={() => setMode("otp")}>
            کد پیامکی
          </Tab>
          <Tab on={mode === "password"} onClick={() => setMode("password")}>
            رمز
          </Tab>
        </div>

        {mode === "otp" ? (
          <OtpForm onDone={afterLogin} locked={finishing} />
        ) : (
          <PasswordForm onDone={afterLogin} locked={finishing} />
        )}
      </div>

      <ul className="grid gap-2 sm:grid-cols-3">
        {[
          { icon: IconWallet, label: "قیمت گروه خودتان" },
          { icon: IconTruck, label: "پیگیری سفارش‌ها" },
          { icon: IconShield, label: "اعتبار هدیه" },
        ].map((one) => (
          <li
            key={one.label}
            className="glass-card flex items-center gap-2 rounded-2xl px-3 py-2.5 text-xs"
          >
            <one.icon className="text-brand size-4 shrink-0" />
            {one.label}
          </li>
        ))}
      </ul>
    </div>
  );
}

function Tab({
  on,
  onClick,
  children,
}: {
  on: boolean;
  onClick: () => void;
  children: string;
}) {
  return (
    <button
      type="button"
      aria-pressed={on}
      onClick={onClick}
      className={cn(
        "flex-1 rounded-lg py-2 text-sm transition",
        on ? "bg-surface font-medium shadow-sm" : "text-ink-muted",
      )}
    >
      {children}
    </button>
  );
}

/* ─── ورود با کد پیامکی ──────────────────────────────────────────── */

/**
 * فاصله حداقلی بین دو درخواست کد، اگر سرور نگفته باشد. مقدار واقعی را سرور می‌دهد
 * (`resend_after_seconds`، الان ۲ دقیقه)؛ ثابت ۶۰ ثانیه‌ی قبلی با سرور نمی‌خواند و
 * دکمه زودتر از مجاز فعال می‌شد.
 */
const RESEND_SECONDS = 120;

/** ثانیه را «دقیقه:ثانیه» می‌نویسد، مثل ۲:۰۰. */
function clock(seconds: number): string {
  const minutes = Math.floor(seconds / 60);
  const rest = String(seconds % 60).padStart(2, "0");

  return toPersianDigits(`${minutes}:${rest}`);
}

function OtpForm({
  onDone,
  locked,
}: {
  onDone: (user: AuthUser) => void;
  locked: boolean;
}) {
  const [mobile, setMobile] = useState("");
  const [code, setCode] = useState("");
  const [sent, setSent] = useState(false);
  const [cooldown, setCooldown] = useState(0);

  const request = useMutation({
    mutationFn: async () =>
      (
        await api.post<{ resend_after_seconds?: number }>("/shop/auth/otp/request", {
          mobile,
        })
      ).data,
    onSuccess: (data) => {
      setSent(true);
      setCooldown(data.resend_after_seconds ?? RESEND_SECONDS);
    },
  });

  // شمارش معکوس ارسال دوباره؛ هر ثانیه یک واحد کم می‌شود.
  useEffect(() => {
    if (cooldown <= 0) return;

    const timer = window.setTimeout(() => setCooldown((old) => old - 1), 1000);
    return () => window.clearTimeout(timer);
  }, [cooldown]);

  const verify = useMutation({
    mutationFn: async () =>
      (await api.post<{ user: AuthUser }>("/shop/auth/otp/verify", { mobile, code })).data
        .user,
    onSuccess: onDone,
  });

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();

        if (sent) {
          verify.mutate();
        } else {
          request.mutate();
        }
      }}
    >
      <Field
        label="شماره موبایل"
        required
        error={fieldError(request.error, "mobile")}
        hint="مثل ۰۹۱۲۳۴۵۶۷۸۹"
      >
        {(props) => (
          <input
            {...props}
            className={inputClass}
            dir="ltr"
            inputMode="tel"
            autoComplete="tel"
            disabled={sent}
            value={mobile}
            // ارقام فارسی هم پذیرفته می‌شوند؛ سرور هم خودش یکسان می‌کند،
            // ولی اینجا هم تبدیل می‌شود تا کاربر عدد درست را ببیند.
            onChange={(event) => setMobile(toEnglishDigits(event.target.value))}
          />
        )}
      </Field>

      {sent && (
        <>
          <Alert tone="success">کد به {toPersianDigits(mobile)} فرستاده شد.</Alert>

          <Field label="کد پیامکی" required error={fieldError(verify.error, "code")}>
            {(props) => (
              <input
                {...props}
                className={cn(inputClass, "text-center text-lg tracking-[0.4em]")}
                dir="ltr"
                inputMode="numeric"
                autoComplete="one-time-code"
                autoFocus
                value={code}
                onChange={(event) => setCode(toEnglishDigits(event.target.value))}
              />
            )}
          </Field>
        </>
      )}

      {request.isError && !sent && (
        <Alert tone="error">{errorMessage(request.error)}</Alert>
      )}
      {verify.isError && <Alert tone="error">{errorMessage(verify.error)}</Alert>}

      <Button
        type="submit"
        className="h-12 w-full justify-center rounded-2xl"
        loading={request.isPending || verify.isPending || locked}
      >
        {sent ? "ورود" : "فرستادن کد"}
      </Button>

      {sent && (
        <div className="flex gap-2">
          <Button
            type="button"
            variant="ghost"
            size="sm"
            className="flex-1 justify-center"
            disabled={cooldown > 0 || locked}
            loading={request.isPending}
            onClick={() => request.mutate()}
          >
            {cooldown > 0 ? `ارسال دوباره کد (${clock(cooldown)})` : "ارسال دوباره کد"}
          </Button>

          <Button
            type="button"
            variant="ghost"
            size="sm"
            className="flex-1 justify-center"
            disabled={locked}
            onClick={() => {
              setSent(false);
              setCode("");
              setCooldown(0);
            }}
          >
            عوض کردن شماره
          </Button>
        </div>
      )}
    </form>
  );
}

/* ─── ورود با رمز ────────────────────────────────────────────────── */

function PasswordForm({
  onDone,
  locked,
}: {
  onDone: (user: AuthUser) => void;
  locked: boolean;
}) {
  const login = useLogin();

  const [identifier, setIdentifier] = useState("");
  const [password, setPassword] = useState("");

  return (
    <form
      className="space-y-4"
      onSubmit={(event) => {
        event.preventDefault();
        login.mutate({ identifier, password }, { onSuccess: onDone });
      }}
    >
      <Field
        label="موبایل یا نام کاربری"
        required
        error={fieldError(login.error, "identifier")}
      >
        {(props) => (
          <input
            {...props}
            className={inputClass}
            dir="ltr"
            autoComplete="username"
            value={identifier}
            // موبایل با ارقام فارسی هم پذیرفته می‌شود؛ نام کاربری لاتین است،
            // پس تبدیل ارقام به آن آسیب نمی‌زند.
            onChange={(event) => setIdentifier(toEnglishDigits(event.target.value))}
          />
        )}
      </Field>

      <Field label="رمز" required error={fieldError(login.error, "password")}>
        {(props) => (
          <input
            {...props}
            type="password"
            className={inputClass}
            dir="ltr"
            autoComplete="current-password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
          />
        )}
      </Field>

      {login.isError && <Alert tone="error">{errorMessage(login.error)}</Alert>}

      <Button
        type="submit"
        className="w-full justify-center"
        loading={login.isPending || locked}
      >
        ورود
      </Button>
    </form>
  );
}

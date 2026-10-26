"use client";

import Link from "next/link";
import { useState } from "react";

import { PartnerStatementView, Table } from "@/components/partner/partner-statement";
import { Alert } from "@/components/ui/alert";
import {
  IconBox,
  IconLogout,
  IconReceipt,
  IconUser,
  IconWallet,
} from "@/components/shop/icons";
import { Button } from "@/components/ui/button";
import { Money } from "@/components/ui/money";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { usePartnerSettlements, usePartnerStatement } from "@/lib/api/partner";
import { useAuth, useLogout } from "@/lib/auth";
import { formatJalaliShort } from "@/lib/format";

/**
 * پنل شریک (SPEC بخش ۱۸): موجودی من، فروش‌های من ردیف‌به‌ردیف، سود و
 * کارمزد، و تسویه‌ها و مانده طلب — فقط خواندنی.
 *
 * حساب را ادمین در صفحهٔ «شرکا» با شماره موبایل به شریک وصل می‌کند؛ ورود با
 * همان صفحهٔ ورود فروشگاه و کد پیامکی است.
 */
export function PartnerPanel() {
  const { user, isLoading } = useAuth();
  const logout = useLogout();

  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const range = { from: from || undefined, to: to || undefined };

  const isPartner = user?.type === "partner";
  const statement = usePartnerStatement(range, isPartner);
  const settlements = usePartnerSettlements(isPartner);

  if (isLoading) return <LoadingBlock label="در حال بررسی ورود…" />;

  if (user === null) {
    return (
      <Gate
        title="پنل شریک"
        text="مانده طلب، فروش‌ها و تسویه‌های خود را هر لحظه ببینید. با همان شماره موبایلی وارد شوید که به فروشگاه داده‌اید."
      >
        <ul className="space-y-3 text-sm">
          <Feature icon={<IconWallet className="size-5" />}>مانده طلب و تسویه‌ها</Feature>
          <Feature icon={<IconReceipt className="size-5" />}>
            فروش‌ها ردیف‌به‌ردیف، با سود و کارمزد
          </Feature>
          <Feature icon={<IconBox className="size-5" />}>
            موجودی باقی‌مانده و خروجی اکسل
          </Feature>
        </ul>
        <Button asChild className="h-12 w-full rounded-2xl text-base">
          <Link href="/login?next=/partner">ورود با شماره موبایل</Link>
        </Button>
        <Link
          href="/"
          className="text-ink-muted block text-center text-sm hover:underline"
        >
          بازگشت به فروشگاه
        </Link>
      </Gate>
    );
  }

  if (!isPartner) {
    return (
      <Gate
        title="این پنل مخصوص شرکاست"
        text={`حساب شما (${user.type_label}) به پنل شریک دسترسی ندارد. اگر شریک فروشگاه هستید، از مدیر فروشگاه بخواهید شماره‌تان را به حساب شریک وصل کند.`}
      >
        <Button asChild variant="secondary" className="h-12 w-full rounded-2xl">
          <Link href="/">رفتن به فروشگاه</Link>
        </Button>
      </Gate>
    );
  }

  return (
    <div className="mx-auto w-full max-w-6xl space-y-6 px-4 py-6 sm:px-6">
      <div className="brand-wash relative overflow-hidden rounded-3xl p-5 text-white shadow-sm [--wash-ring:88px] sm:p-7">
        <div className="relative flex flex-wrap items-center justify-between gap-4">
          <div className="flex items-center gap-4">
            <span className="flex size-12 items-center justify-center rounded-2xl bg-white/15 text-white">
              <IconUser className="size-6" />
            </span>
            <div>
              <p className="text-sm text-white/80">پنل شریک</p>
              <h1 className="text-lg font-bold sm:text-xl">
                {user.name || "شریک گرامی"}
              </h1>
            </div>
          </div>
          <button
            type="button"
            disabled={logout.isPending}
            onClick={() => logout.mutate()}
            className="flex h-10 items-center gap-2 rounded-xl bg-white/15 px-4 text-sm font-medium text-white transition hover:bg-white/25 disabled:opacity-60"
          >
            <IconLogout className="size-4" />
            خروج
          </button>
        </div>
        <p className="relative mt-4 max-w-xl text-sm leading-7 text-white/85">
          مانده طلب، فروش‌های جنس شما، سود و کارمزد و تسویه‌ها — به‌روز و فقط برای خودتان.
        </p>
      </div>

      {statement.isError && <Alert tone="error">{errorMessage(statement.error)}</Alert>}

      {statement.isLoading ? (
        <LoadingBlock />
      ) : statement.data === undefined ? null : (
        <PartnerStatementView
          data={statement.data}
          from={from}
          to={to}
          onFromChange={setFrom}
          onToChange={setTo}
          exportPath="/partner/statement"
          exportQuery={{ export: "1", ...(from ? { from } : {}), ...(to ? { to } : {}) }}
          self
        />
      )}

      {statement.data !== undefined && (
        <section className="space-y-2">
          <h2 className="text-sm font-bold">تسویه‌ها</h2>
          {settlements.isError && (
            <Alert tone="error">{errorMessage(settlements.error)}</Alert>
          )}
          <Table
            head={["تاریخ", "مبلغ", "روش", "شماره پیگیری"]}
            rows={(settlements.data ?? []).map((row) => [
              formatJalaliShort(row.created_at),
              <Money key="amount_rial" rial={row.amount_rial} />,
              row.method ?? "—",
              row.reference ?? "—",
            ])}
            emptyMessage="هنوز تسویه‌ای ثبت نشده."
          />
        </section>
      )}
    </div>
  );
}

/** کارت وسط صفحه برای حالت‌های بیرون از پنل (وارد نشده / شریک نیست). */
function Gate({
  title,
  text,
  children,
}: {
  title: string;
  text: string;
  children: React.ReactNode;
}) {
  return (
    <div className="flex justify-center px-4 py-10 sm:py-16">
      <div className="bg-surface border-line w-full max-w-md space-y-6 rounded-3xl border p-6 shadow-sm sm:p-8">
        <div className="space-y-3 text-center">
          <span className="bg-brand-tint text-brand mx-auto flex size-14 items-center justify-center rounded-2xl">
            <IconUser className="size-7" />
          </span>
          <h1 className="text-ink text-xl font-bold">{title}</h1>
          <p className="text-ink-muted text-sm leading-7">{text}</p>
        </div>
        {children}
      </div>
    </div>
  );
}

function Feature({
  icon,
  children,
}: {
  icon: React.ReactNode;
  children: React.ReactNode;
}) {
  return (
    <li className="flex items-center gap-3">
      <span className="bg-brand-tint text-brand flex size-9 shrink-0 items-center justify-center rounded-xl">
        {icon}
      </span>
      <span className="text-ink">{children}</span>
    </li>
  );
}

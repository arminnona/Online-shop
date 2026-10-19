"use client";

import Link from "next/link";
import { useMemo, useState } from "react";

import {
  AreaChart,
  ChartCard,
  Donut,
  HBars,
  Sparkline,
  VIZ,
} from "@/components/admin/charts/charts";
import { useStock } from "@/lib/api/inventory";
import { useOrderBoard } from "@/lib/api/orders";
import {
  useChequeReport,
  useCreditReport,
  useOutstandingReport,
  usePartnerProfitReport,
  useSalesReport,
} from "@/lib/api/reports";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatNumber, formatToman, toPersianDigits } from "@/lib/format";
import {
  formatJalaliIso,
  gregorianToJalali,
  jalaliToGregorian,
  todayJalali,
  type JalaliDate,
} from "@/lib/jalali";

const RANGES = [
  { days: 7, label: "۷ روز" },
  { days: 30, label: "۳۰ روز" },
  { days: 90, label: "۹۰ روز" },
];

/** امروز + offset روز، به تاریخ شمسی. */
function shiftDay(base: JalaliDate, offset: number): JalaliDate {
  const date = jalaliToGregorian(base.jy, base.jm, base.jd);
  date.setDate(date.getDate() + offset);

  return gregorianToJalali(date.getFullYear(), date.getMonth() + 1, date.getDate());
}

const toLabel = (d: JalaliDate) => formatJalaliIso(d).replace(/-/g, "/");
const money = (rial: number) => formatToman(rial);

/** نمودارهای داشبورد؛ هر کارت فقط با دسترسی خودش ساخته و درخواست می‌شود. */
export function DashboardCharts() {
  const { can } = useAuth();
  const [days, setDays] = useState(30);

  const seeSales = can("reports.sales");
  const seeFinance = can("reports.finance");
  const seeOrders = can("orders.view");
  const seeStock = can("inventory.view");

  const { range, labels, chequeRange } = useMemo(() => {
    const today = todayJalali();
    const list = Array.from({ length: days }, (_, i) =>
      toLabel(shiftDay(today, i - (days - 1))),
    );

    return {
      range: {
        from: formatJalaliIso(shiftDay(today, -(days - 1))),
        to: formatJalaliIso(today),
      },
      labels: list,
      chequeRange: {
        from: formatJalaliIso(today),
        to: formatJalaliIso(shiftDay(today, 14)),
      },
    };
  }, [days]);

  const daily = useSalesReport(range, "day", seeSales);
  const products = useSalesReport(range, "product", seeSales);
  const board = useOrderBoard({}, seeOrders);
  const partners = usePartnerProfitReport(range, seeFinance);
  const cheques = useChequeReport(chequeRange, seeFinance);
  const outstanding = useOutstandingReport(seeFinance);
  const credit = useCreditReport(range, seeFinance);
  const lowStock = useStock({ lowStock: true }, seeStock);

  const trend = useMemo(() => {
    const byLabel = new Map((daily.data?.rows ?? []).map((r) => [r.label, r.gross_rial]));

    return labels.map((label) => ({ label, value: byLabel.get(label) ?? 0 }));
  }, [daily.data, labels]);

  const trendTotal = trend.reduce((s, p) => s + p.value, 0);
  const orderCount = (daily.data?.rows ?? []).reduce((s, r) => s + r.order_count, 0);

  const stages = (board.data ?? [])
    .map((c) => ({ label: c.label, value: c.total }))
    .filter((c) => c.value > 0);

  const topProducts = [...(products.data?.rows ?? [])]
    .sort((a, b) => b.gross_rial - a.gross_rial)
    .slice(0, 5)
    .map((r) => ({ label: r.label, value: r.gross_rial }));

  const partnerRows = (partners.data ?? []).map((r) => ({
    label: r.owner_name,
    value: Math.max(0, r.final_profit_rial),
  }));

  const dueCheques = [...(cheques.data ?? [])].sort((a, b) =>
    a.due_date.localeCompare(b.due_date),
  );
  const chequeTotal = dueCheques.reduce((s, c) => s + c.amount_rial, 0);

  const debtors = [...(outstanding.data ?? [])]
    .sort((a, b) => b.outstanding_rial - a.outstanding_rial)
    .slice(0, 5)
    .map((r) => ({
      label: `${r.customer_name} · ${toPersianDigits(r.number)}`,
      value: r.outstanding_rial,
    }));
  const debtTotal = (outstanding.data ?? []).reduce((s, r) => s + r.outstanding_rial, 0);

  const creditParts = credit.data
    ? [
        { label: "مصرف‌شده", value: credit.data.spent_rial },
        { label: "برگشتی", value: credit.data.refunded_rial },
        { label: "مانده", value: Math.max(0, credit.data.balance_rial) },
      ]
    : [];

  const lowRows = lowStock.data?.rows ?? [];

  if (!seeSales && !seeFinance && !seeOrders && !seeStock) return null;

  return (
    <section className="space-y-3" aria-label="نمودارها">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-bold">نمای کلی</h2>

        <div
          className="flex gap-1 rounded-2xl bg-[var(--admin-canvas-2)] p-1"
          role="group"
          aria-label="بازه زمانی"
        >
          {RANGES.map((r) => (
            <button
              key={r.days}
              type="button"
              onClick={() => setDays(r.days)}
              aria-pressed={days === r.days}
              className={cn(
                "rounded-xl px-3 py-1 text-xs transition",
                days === r.days
                  ? "bg-[color:var(--admin-teal)] font-medium text-white"
                  : "text-ink-muted hover:text-ink",
              )}
            >
              {r.label}
            </button>
          ))}
        </div>
      </div>

      <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        {seeSales && (
          <ChartCard
            className="md:col-span-2"
            title={`روند فروش ${toPersianDigits(days)} روز اخیر`}
            summary={`جمع ${money(trendTotal)} · میانگین روزانه ${money(Math.round(trendTotal / days))}`}
            loading={daily.isLoading}
            error={daily.isError}
            empty={trendTotal === 0}
          >
            <AreaChart points={trend} format={money} label="نمودار روند فروش روزانه" />
            <div
              className="text-ink-muted mt-1 flex justify-between text-[11px]"
              data-numeric
            >
              <span>{toPersianDigits(labels[0] ?? "")}</span>
              <span>{toPersianDigits(labels[labels.length - 1] ?? "")}</span>
            </div>
            <div className="mt-2">
              <Sparkline
                values={trend.map((p) => p.value)}
                label="ستون‌های روزانه فروش"
              />
            </div>
          </ChartCard>
        )}

        {seeSales && (
          <ChartCard
            title="پرفروش‌ترین کالاها"
            summary={`${toPersianDigits(orderCount)} سفارش`}
            loading={products.isLoading}
            error={products.isError}
            empty={topProducts.length === 0}
          >
            <HBars
              rows={topProducts}
              format={money}
              label="پرفروش‌ترین کالاها بر اساس فروش"
              color={VIZ[2]}
            />
          </ChartCard>
        )}

        {seeOrders && (
          <ChartCard
            title="سفارش‌ها به تفکیک مرحله"
            summary={`${formatNumber(stages.reduce((s, r) => s + r.value, 0))} سفارش`}
            loading={board.isLoading}
            error={board.isError}
            empty={stages.length === 0}
          >
            <HBars
              rows={stages}
              format={(v) => toPersianDigits(v)}
              label="تعداد سفارش در هر مرحله"
            />
          </ChartCard>
        )}

        {seeFinance && (
          <ChartCard
            title="سود نهایی شرکا"
            loading={partners.isLoading}
            error={partners.isError}
            empty={partnerRows.every((r) => r.value === 0)}
          >
            <HBars
              rows={partnerRows}
              format={money}
              label="سود نهایی هر شریک"
              color={VIZ[3]}
            />
          </ChartCard>
        )}

        {seeFinance && (
          <ChartCard
            title="بدهکاران برتر"
            summary={`مانده کل ${money(debtTotal)}`}
            loading={outstanding.isLoading}
            error={outstanding.isError}
            empty={debtors.length === 0}
          >
            <HBars
              rows={debtors}
              format={money}
              label="بیشترین مانده بدهی مشتریان"
              color={VIZ[1]}
            />
          </ChartCard>
        )}

        {seeFinance && (
          <ChartCard
            title="اعتبار در بازه"
            summary={
              credit.data ? `صادرشده ${money(credit.data.issued_rial)}` : undefined
            }
            loading={credit.isLoading}
            error={credit.isError}
            empty={creditParts.every((p) => p.value === 0)}
          >
            <Donut parts={creditParts} format={money} label="ترکیب اعتبار صادرشده" />
          </ChartCard>
        )}

        {seeFinance && (
          <ChartCard
            title="چک‌های ۱۴ روز آینده"
            summary={`${toPersianDigits(dueCheques.length)} چک · ${money(chequeTotal)}`}
            loading={cheques.isLoading}
            error={cheques.isError}
            empty={dueCheques.length === 0}
          >
            <ol className="space-y-2 text-xs">
              {dueCheques.slice(0, 6).map((c, i) => (
                <li key={`${c.number}-${i}`} className="flex items-center gap-2">
                  <span
                    className="size-2 shrink-0 rounded-full"
                    style={{ background: VIZ[0] }}
                    aria-hidden
                  />
                  <span className="text-ink-muted w-20 shrink-0" data-numeric>
                    {toPersianDigits(c.due_date)}
                  </span>
                  <span className="min-w-0 flex-1 truncate">{c.bank}</span>
                  <span data-numeric>{money(c.amount_rial)}</span>
                </li>
              ))}
            </ol>
          </ChartCard>
        )}

        {seeStock && (
          <ChartCard
            title="کالاهای کم‌موجودی"
            summary={`${toPersianDigits(lowStock.data?.meta.total ?? lowRows.length)} کالا`}
            loading={lowStock.isLoading}
            error={lowStock.isError}
            empty={lowRows.length === 0}
          >
            <ul className="space-y-2 text-xs">
              {lowRows.slice(0, 6).map((r) => (
                <li
                  key={r.product_id}
                  className="flex items-center justify-between gap-2"
                >
                  <span className="min-w-0 truncate">{r.name}</span>
                  <span className="text-ink-muted shrink-0" data-numeric>
                    {toPersianDigits(r.free)} / {toPersianDigits(r.low_stock_threshold)}
                  </span>
                </li>
              ))}
            </ul>
            <Link href="/admin/inventory" className="text-brand mt-3 text-xs">
              مشاهده موجودی
            </Link>
          </ChartCard>
        )}
      </div>
    </section>
  );
}

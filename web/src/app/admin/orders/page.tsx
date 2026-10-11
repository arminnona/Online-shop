"use client";

import { useSearchParams } from "next/navigation";
import { Suspense, useState } from "react";

import { OrderBoard } from "@/components/admin/order-board";
import { OrderDetailPanel } from "@/components/admin/order-detail";
import { IconGrid, IconList } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import { useOrders, type OrderRow } from "@/lib/api/orders";
import { cn } from "@/lib/cn";
import { formatJalaliShort, formatToman } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * فهرست سفارش‌ها.
 *
 * **دو نما برای یک فهرست:** جدول برای مرور و فیلتر دقیق (موبایل هم
 * کار می‌کند)، کانبان برای دیدن همه مرحله‌ها یکجا و جابجایی سریع. فاز ۱
 * فقط جدول داشت (تصمیم کاربر)؛ کانبان در فاز ۲ اضافه شد.
 *
 * انتخاب نما در localStorage می‌ماند، نه در آدرس: مثل تم تاریک، یک
 * ترجیح شخصی است و نه فیلتری که باید قابل اشتراک باشد.
 *
 * دو فیلتر «معوق» و «چک نقد نشده» کنار هم‌اند چون همان دو سؤالی هستند
 * که صبح اول وقت پرسیده می‌شوند (SPEC بخش ۱۳). این دو و فیلتر مرحله
 * فقط در نمای جدول معنا دارند — کانبان خودش همه مرحله‌ها را کنار هم
 * نشان می‌دهد.
 *
 * **فیلترها از آدرس خوانده می‌شوند.** داشبورد روی هر کارت عددی لینک
 * می‌دهد و آن لینک باید دقیقاً همان فهرستی را باز کند که عدد از آن
 * آمده؛ وگرنه ادمین روی «۳ معوق» می‌زند و فهرست کامل می‌بیند و خودش
 * باید دوباره فیلتر کند.
 *
 * آدرس فقط **مقدار اولیه** را می‌دهد و بعد از آن state داخلی حاکم است:
 * نوشتن هر تغییر فیلتر در آدرس، تاریخچه مرورگر را با ده‌ها ورودی پر
 * می‌کند و دکمه بازگشت را بی‌معنا.
 *
 * @see docs/SPEC.md بخش ۱۳
 */
const VIEW_KEY = "admin.orders.view";

export default function OrdersPage() {
  // `useSearchParams` مرز رندر سمت کلاینت می‌خواهد.
  return (
    <Suspense fallback={<LoadingBlock />}>
      <OrdersList />
    </Suspense>
  );
}

function OrdersList() {
  const params = useSearchParams();

  const [search, setSearch] = useState(() => params.get("q") ?? "");
  const [stage, setStage] = useState(() => params.get("stage") ?? "");
  const [overdue, setOverdue] = useState(() => params.get("overdue") === "1");
  const [unclearedCheque, setUnclearedCheque] = useState(
    () => params.get("uncleared_cheque") === "1",
  );
  const [awaitingSettlement, setAwaitingSettlement] = useState(
    () => params.get("awaiting_cheque_settlement") === "1",
  );
  const [page, setPage] = useState(1);
  const [openId, setOpenId] = useState<number | null>(null);
  const [view, setView] = useState<"list" | "board">(() => {
    if (typeof window === "undefined") return "list";
    return window.localStorage.getItem(VIEW_KEY) === "board" ? "board" : "list";
  });

  const setViewPersisted = (next: "list" | "board") => {
    setView(next);
    try {
      window.localStorage.setItem(VIEW_KEY, next);
    } catch {
      // ترجیح نما مهم نیست که از دست برود.
    }
  };

  const debouncedSearch = useDebouncedValue(search);
  const orders = useOrders({
    q: debouncedSearch || undefined,
    stage: stage || undefined,
    overdue,
    uncleared_cheque: unclearedCheque,
    awaiting_cheque_settlement: awaitingSettlement,
    page,
  });

  const reset = () => setPage(1);

  /*
   | آمدن با `?q=<شماره>` از بیرون، **خودِ سفارش را باز می‌کند**.
   |
   | داشبورد و کارت‌های کانبان روی شماره سفارش لینک می‌دهند. تا پیش از
   | این، آن لینک فقط کادر جستجو را پر می‌کرد و کاربر یک جدول تک‌ردیفی
   | می‌دید و باید دوباره «جزئیات» را می‌زد — عملاً انگار لینک کار
   | نمی‌کرد.
   |
   | حین رندر حساب می‌شود و نه در یک `useEffect` با `setState`: افکت
   | یعنی یک رندر اضافه که کاربر در آن جدول را بدون پنجره می‌بیند و بعد
   | پنجره می‌پرد بالا.
   |
   | سه شرط دارد. `rows.length === 1`: اگر جستجو چند سفارش برگرداند،
   | باز کردن خودسرانهٔ اولی غلط است. `!autoDismissed`: بستن پنجره باید
   | بسته نگهش دارد. و برابری جستجو با `q` اولیه: کاربری که متن را عوض
   | کرده دیگر «از لینک آمده» نیست و نباید پنجره جلوی دستش باز شود.
   */
  const initialQuery = params.get("q");
  const [autoDismissed, setAutoDismissed] = useState(false);

  /*
   | وقتی در همین صفحه `?q=` عوض می‌شود (مثلاً از لینک کارت داشبورد یا
   | کانبان)، کادر جستجو باید با آن هم‌گام شود؛ مقدار اولیهٔ `useState`
   | فقط بار اول خوانده می‌شود. همان الگوی «مقدار قبلی را نگه دار» به‌جای
   | افکت، تا رندر اضافه با جدول بی‌پنجره پیش نیاید.
   */
  const [seenQuery, setSeenQuery] = useState(initialQuery);
  if (initialQuery !== seenQuery) {
    setSeenQuery(initialQuery);
    setSearch(initialQuery ?? "");
    setPage(1);
    setOpenId(null);
    setAutoDismissed(false);
  }
  const rows = orders.data?.rows ?? [];

  const autoOpenId =
    initialQuery !== null &&
    !autoDismissed &&
    search === initialQuery &&
    rows.length === 1
      ? rows[0].id
      : null;

  const shownId = openId ?? autoOpenId;

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 className="text-brand text-2xl font-bold">سفارش‌ها</h1>
          <p className="text-ink-muted mt-1 text-sm">
            برچسب «معوق» لحظه‌ای حساب می‌شود و در جایی ذخیره نشده، پس همیشه درست است.
          </p>
        </div>

        <div
          className="border-line bg-surface/50 inline-flex rounded-2xl border p-0.5"
          role="radiogroup"
          aria-label="نمای سفارش‌ها"
        >
          <button
            type="button"
            role="radio"
            aria-checked={view === "list"}
            onClick={() => setViewPersisted("list")}
            className={cn(
              "flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-sm transition",
              view === "list"
                ? "bg-brand text-white"
                : "text-ink-muted hover:bg-page-tint",
            )}
          >
            <IconList className="size-4" />
            جدول
          </button>

          <button
            type="button"
            role="radio"
            aria-checked={view === "board"}
            onClick={() => setViewPersisted("board")}
            className={cn(
              "flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-sm transition",
              view === "board"
                ? "bg-brand text-white"
                : "text-ink-muted hover:bg-page-tint",
            )}
          >
            <IconGrid className="size-4" />
            کانبان
          </button>
        </div>
      </header>

      <div className="flex flex-wrap items-center gap-3">
        <input
          className={inputClass + " max-w-xs"}
          placeholder="شماره سفارش، نام یا موبایل…"
          aria-label="جستجوی سفارش"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            reset();
          }}
        />

        {view === "list" && (
          <>
            <select
              className={inputClass + " max-w-[12rem]"}
              aria-label="مرحله سفارش"
              value={stage}
              onChange={(event) => {
                setStage(event.target.value);
                reset();
              }}
            >
              <option value="">همه مرحله‌ها</option>
              {(orders.data?.stages ?? []).map((option) => (
                <option key={option.value} value={option.value}>
                  {option.label}
                </option>
              ))}
            </select>

            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={overdue}
                onChange={(event) => {
                  setOverdue(event.target.checked);
                  reset();
                }}
              />
              معوق
            </label>

            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={unclearedCheque}
                onChange={(event) => {
                  setUnclearedCheque(event.target.checked);
                  reset();
                }}
              />
              چک نقد نشده
            </label>

            <label className="flex items-center gap-2 text-sm">
              <input
                type="checkbox"
                checked={awaitingSettlement}
                onChange={(event) => {
                  setAwaitingSettlement(event.target.checked);
                  reset();
                }}
              />
              در انتظار تسویه چک
            </label>
          </>
        )}
      </div>

      {view === "board" ? (
        <OrderBoard search={debouncedSearch} onOpen={setOpenId} />
      ) : orders.isError ? (
        <Alert tone="error">{errorMessage(orders.error)}</Alert>
      ) : orders.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">شماره</th>
                <th className="px-4 py-3 text-start font-medium">مشتری</th>
                <th className="px-4 py-3 text-start font-medium">مرحله</th>
                <th className="px-4 py-3 text-start font-medium">مبلغ</th>
                <th className="px-4 py-3 text-start font-medium">مانده</th>
                <th className="px-4 py-3 text-start font-medium">تاریخ</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {rows.map((row) => (
                <OrderRowView key={row.id} row={row} onOpen={() => setOpenId(row.id)} />
              ))}

              {rows.length === 0 && (
                <tr>
                  <td colSpan={7} className="text-ink-muted px-4 py-8 text-center">
                    سفارشی با این فیلترها نیست.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      {view === "list" && (
        <Pagination
          page={Number(orders.data?.meta.page ?? 1)}
          lastPage={Number(orders.data?.meta.last_page ?? 1)}
          total={Number(orders.data?.meta.total ?? 0)}
          onChange={setPage}
        />
      )}

      {shownId !== null && (
        <Modal
          open
          size="xl"
          title="سفارش"
          onClose={() => {
            setOpenId(null);
            setAutoDismissed(true);
          }}
          description="ردیف‌ها، دفتر مالکیت، پرداخت‌ها و خط زمانی."
        >
          <OrderDetailPanel orderId={shownId} />
        </Modal>
      )}
    </div>
  );
}

function OrderRowView({ row, onOpen }: { row: OrderRow; onOpen: () => void }) {
  return (
    <tr>
      <td className="px-4 py-3">
        <button
          type="button"
          onClick={onOpen}
          className="hover:text-brand font-medium"
          data-numeric
        >
          {row.number}
        </button>

        <span className="mt-1 flex flex-wrap gap-1">
          {row.is_overdue && <Badge tone="danger">معوق</Badge>}
          {row.has_uncleared_cheque && <Badge tone="warning">چک نقد نشده</Badge>}
          {row.awaiting_cheque_settlement && (
            <Badge tone="warning">در انتظار تسویه چک</Badge>
          )}
        </span>
      </td>

      <td className="px-4 py-3">
        {row.customer_name}
        <span className="text-ink-muted block text-xs" data-numeric>
          {row.customer_mobile} — {row.group_name}
        </span>
      </td>

      <td className="px-4 py-3">
        <Badge tone={stageTone(row.stage)}>{row.stage_label}</Badge>
      </td>

      <td className="px-4 py-3" data-numeric>
        {formatToman(row.total_rial)}
      </td>

      <td className="px-4 py-3" data-numeric>
        {row.outstanding_rial === 0 ? (
          <span className="text-ink-muted text-xs">تسویه</span>
        ) : (
          formatToman(row.outstanding_rial)
        )}
      </td>

      <td className="text-ink-muted px-4 py-3 text-xs">
        {formatJalaliShort(row.placed_at)}
        {row.payment_due_at !== null && (
          <span className="block">مهلت: {formatJalaliShort(row.payment_due_at)}</span>
        )}
      </td>

      <td className="px-4 py-3 text-end">
        <Button variant="ghost" size="sm" onClick={onOpen}>
          جزئیات
        </Button>
      </td>
    </tr>
  );
}

/**
 * رنگ برچسب مرحله.
 *
 * لغوشده قرمز است و بسته‌شده سبز؛ بقیه خنثی می‌مانند تا جدول پر از
 * رنگ نشود و چشم روی همان دو حالت مهم بیفتد.
 */
function stageTone(
  stage: string,
): "neutral" | "success" | "danger" | "warning" | "brand" {
  switch (stage) {
    case "closed":
    case "delivered":
      return "success";
    case "cancelled":
      return "danger";
    case "awaiting_payment":
    case "payment_review":
      return "warning";
    case "shipped":
      return "brand";
    default:
      return "neutral";
  }
}

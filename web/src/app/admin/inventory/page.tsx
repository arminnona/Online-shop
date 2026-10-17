"use client";

import { useState } from "react";

import { ExcelToolbar } from "@/components/admin/excel-toolbar";
import { ReceiptForm } from "@/components/admin/receipt-form";
import { StockLots } from "@/components/admin/stock-lots";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage } from "@/lib/api/errors";
import {
  useReceipts,
  useStock,
  useStockMovements,
  type StockRow,
} from "@/lib/api/inventory";
import { useAuth } from "@/lib/auth";
import { formatJalaliDateTime, formatNumber } from "@/lib/format";
import { cn } from "@/lib/cn";
import { useDebouncedValue } from "@/lib/use-debounced-value";

import { Money } from "@/components/ui/money";
/**
 * انبار: موجودی، رسیدها و حرکت‌ها.
 *
 * سه نما در یک صفحه، چون سه سؤال یک کار است: «چند تا داریم»، «کی آمد»،
 * «چه شد». جدا کردنشان در سه مسیر، انباردار را وادار می‌کرد برای یک
 * کار بین صفحه‌ها برود و بیاید.
 *
 * @see docs/SPEC.md بخش ۹
 */

type View = "stock" | "receipts" | "movements";

const VIEWS: { id: View; label: string }[] = [
  { id: "stock", label: "موجودی" },
  { id: "receipts", label: "رسیدهای ورود" },
  { id: "movements", label: "حرکت‌ها" },
];

export default function InventoryPage() {
  const { can } = useAuth();

  const [view, setView] = useState<View>("stock");
  const [receiptOpen, setReceiptOpen] = useState(false);

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">انبار</h1>
          <p className="text-ink-muted mt-1 text-sm">
            موجودی هر کالا، دسته‌های هر مالک، و ردپای تغییرناپذیر هر حرکت.
          </p>
        </div>

        <ExcelToolbar kind="inventory" canImport={can("inventory.adjust")} needsReason />

        {can("inventory.receive") && (
          <Button onClick={() => setReceiptOpen(true)}>رسید ورود تازه</Button>
        )}
      </header>

      <nav className="plain-surface flex gap-1 rounded-2xl p-1">
        {VIEWS.map((item) => (
          <button
            key={item.id}
            type="button"
            aria-current={view === item.id ? "page" : undefined}
            className={cn(
              "flex-1 rounded-xl px-3 py-2 text-sm transition",
              view === item.id ? "bg-brand text-white" : "hover:bg-page-tint",
            )}
            onClick={() => setView(item.id)}
          >
            {item.label}
          </button>
        ))}
      </nav>

      {view === "stock" && <StockView />}
      {view === "receipts" && <ReceiptsView />}
      {view === "movements" && <MovementsView />}

      {receiptOpen && (
        <Modal
          open
          size="xl"
          title="رسید ورود تازه"
          description="برای هر ردیف: کالا، تعداد، مالک و قیمت خرید. تاریخ «همین حالا» ثبت می‌شود."
          onClose={() => setReceiptOpen(false)}
        >
          <ReceiptForm onDone={() => setReceiptOpen(false)} />
        </Modal>
      )}
    </div>
  );
}

/* ─── موجودی ─────────────────────────────────────────────────────────── */

function StockView() {
  const [search, setSearch] = useState("");
  const [lowStock, setLowStock] = useState(false);
  const [page, setPage] = useState(1);
  const [openProduct, setOpenProduct] = useState<StockRow | null>(null);

  const debouncedSearch = useDebouncedValue(search);
  const stock = useStock({ search: debouncedSearch || undefined, lowStock, page });

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center gap-3">
        <input
          className={inputClass + " max-w-xs"}
          placeholder="جستجوی کالا…"
          aria-label="جستجوی کالا"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
        />

        <label className="flex items-center gap-2 text-sm">
          <input
            type="checkbox"
            checked={lowStock}
            onChange={(event) => {
              setLowStock(event.target.checked);
              setPage(1);
            }}
          />
          فقط کمبودها
        </label>
      </div>

      {stock.isError && <Alert tone="error">{errorMessage(stock.error)}</Alert>}

      {stock.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">کالا</th>
                <th className="px-4 py-3 text-start font-medium">در انبار</th>
                <th className="px-4 py-3 text-start font-medium">رزرو</th>
                <th className="px-4 py-3 text-start font-medium">آزاد</th>
                <th className="px-4 py-3 text-start font-medium">ارزش خرید</th>
                <th className="px-4 py-3" />
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(stock.data?.rows ?? []).map((row) => (
                <tr key={row.product_id}>
                  <td className="px-4 py-3">
                    <span className="font-medium">{row.name}</span>
                    {row.reserved_for_packages > 0 && (
                      <span className="text-ink-muted block text-xs">
                        {formatNumber(row.reserved_for_packages)} عدد کنار گذاشته برای
                        پکیج
                      </span>
                    )}
                  </td>

                  <td className="px-4 py-3" data-numeric>
                    {formatNumber(row.on_hand)} {row.unit_symbol ?? ""}
                  </td>

                  <td className="text-ink-muted px-4 py-3" data-numeric>
                    {formatNumber(row.reserved)}
                  </td>

                  <td className="px-4 py-3" data-numeric>
                    {row.is_low ? (
                      <Badge tone={row.free === 0 ? "danger" : "warning"}>
                        {formatNumber(row.free)}
                      </Badge>
                    ) : (
                      formatNumber(row.free)
                    )}
                  </td>

                  <td className="px-4 py-3" data-numeric>
                    <Money rial={row.value_rial} />
                  </td>

                  <td className="px-4 py-3 text-end">
                    <Button variant="ghost" size="sm" onClick={() => setOpenProduct(row)}>
                      دسته‌ها
                    </Button>
                  </td>
                </tr>
              ))}

              {(stock.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
                    {lowStock ? "هیچ کالایی زیر آستانه نیست." : "کالایی پیدا نشد."}
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(stock.data?.meta.page ?? 1)}
        lastPage={Number(stock.data?.meta.last_page ?? 1)}
        total={Number(stock.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {openProduct !== null && (
        <Modal
          open
          size="lg"
          title={`دسته‌های «${openProduct.name}»`}
          description="هر دسته یک مالک و یک قیمت خرید دارد. کسر از قدیمی‌ترین دسته هر مالک شروع می‌شود."
          onClose={() => setOpenProduct(null)}
        >
          <StockLots productId={openProduct.product_id} />
        </Modal>
      )}
    </div>
  );
}

/* ─── رسیدها ─────────────────────────────────────────────────────────── */

function ReceiptsView() {
  const [page, setPage] = useState(1);
  const receipts = useReceipts(page);

  if (receipts.isLoading) return <LoadingBlock />;
  if (receipts.isError) return <Alert tone="error">{errorMessage(receipts.error)}</Alert>;

  return (
    <div className="space-y-4">
      <Alert tone="info">
        رسید ثبت‌شده ویرایش و حذف نمی‌شود. اشتباه با «اصلاح موجودی» و ثبت دلیل درست
        می‌شود، تا ردپای اصل ماجرا بماند.
      </Alert>

      <div className="plain-surface overflow-x-auto rounded-2xl">
        <table className="w-full text-sm">
          <thead className="bg-page-tint text-ink-muted text-xs">
            <tr>
              <th className="px-4 py-3 text-start font-medium">تاریخ</th>
              <th className="px-4 py-3 text-start font-medium">ردیف</th>
              <th className="px-4 py-3 text-start font-medium">تعداد کل</th>
              <th className="px-4 py-3 text-start font-medium">ارزش خرید</th>
              <th className="px-4 py-3 text-start font-medium">ثبت‌کننده</th>
              <th className="px-4 py-3 text-start font-medium">یادداشت</th>
            </tr>
          </thead>

          <tbody className="divide-line divide-y">
            {(receipts.data?.rows ?? []).map((row) => (
              <tr key={row.id}>
                <td className="px-4 py-3">{formatJalaliDateTime(row.received_at)}</td>
                <td className="px-4 py-3" data-numeric>
                  {formatNumber(row.line_count)}
                </td>
                <td className="px-4 py-3" data-numeric>
                  {formatNumber(row.total_qty)}
                </td>
                <td className="px-4 py-3" data-numeric>
                  <Money rial={row.total_cost_rial} />
                </td>
                <td className="text-ink-muted px-4 py-3">{row.created_by_name ?? "—"}</td>
                <td className="text-ink-muted px-4 py-3">{row.note ?? "—"}</td>
              </tr>
            ))}

            {(receipts.data?.rows ?? []).length === 0 && (
              <tr>
                <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
                  هنوز رسیدی ثبت نشده است.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <Pagination
        page={Number(receipts.data?.meta.page ?? 1)}
        lastPage={Number(receipts.data?.meta.last_page ?? 1)}
        total={Number(receipts.data?.meta.total ?? 0)}
        onChange={setPage}
      />
    </div>
  );
}

/* ─── حرکت‌ها ────────────────────────────────────────────────────────── */

function MovementsView() {
  const [type, setType] = useState("");
  const [page, setPage] = useState(1);

  const movements = useStockMovements({ type: type || undefined, page });

  if (movements.isLoading) return <LoadingBlock />;
  if (movements.isError)
    return <Alert tone="error">{errorMessage(movements.error)}</Alert>;

  return (
    <div className="space-y-4">
      <select
        className={inputClass + " max-w-xs"}
        aria-label="نوع حرکت"
        value={type}
        onChange={(event) => {
          setType(event.target.value);
          setPage(1);
        }}
      >
        <option value="">همه نوع‌ها</option>
        {movements.data?.types.map((option) => (
          <option key={option.value} value={option.value}>
            {option.label}
          </option>
        ))}
      </select>

      <div className="plain-surface overflow-x-auto rounded-2xl">
        <table className="w-full text-sm">
          <thead className="bg-page-tint text-ink-muted text-xs">
            <tr>
              <th className="px-4 py-3 text-start font-medium">زمان</th>
              <th className="px-4 py-3 text-start font-medium">نوع</th>
              <th className="px-4 py-3 text-start font-medium">کالا</th>
              <th className="px-4 py-3 text-start font-medium">مالک</th>
              <th className="px-4 py-3 text-start font-medium">تعداد</th>
              <th className="px-4 py-3 text-start font-medium">دلیل</th>
            </tr>
          </thead>

          <tbody className="divide-line divide-y">
            {(movements.data?.rows ?? []).map((row) => (
              <tr key={row.id}>
                <td className="px-4 py-3">{formatJalaliDateTime(row.created_at)}</td>
                <td className="px-4 py-3">
                  <Badge tone={row.qty > 0 ? "success" : "neutral"}>
                    {row.type_label}
                  </Badge>
                </td>
                <td className="px-4 py-3">{row.product_name}</td>
                <td className="text-ink-muted px-4 py-3">{row.owner_name}</td>
                <td className="px-4 py-3" data-numeric>
                  {/* علامت حفظ می‌شود: ورود مثبت، خروج منفی. */}
                  {row.qty > 0 ? "+" : "−"}
                  {formatNumber(Math.abs(row.qty))}
                </td>
                <td className="text-ink-muted px-4 py-3">{row.reason ?? "—"}</td>
              </tr>
            ))}

            {(movements.data?.rows ?? []).length === 0 && (
              <tr>
                <td colSpan={6} className="text-ink-muted px-4 py-8 text-center">
                  حرکتی ثبت نشده است.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>

      <Pagination
        page={Number(movements.data?.meta.page ?? 1)}
        lastPage={Number(movements.data?.meta.last_page ?? 1)}
        total={Number(movements.data?.meta.total ?? 0)}
        onChange={setPage}
      />
    </div>
  );
}

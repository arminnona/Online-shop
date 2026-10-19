"use client";

import { useState } from "react";

import { ProductPicker } from "@/components/admin/product-picker";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { Pagination } from "@/components/ui/pagination";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useOwners } from "@/lib/api/inventory";
import { useStockLots } from "@/lib/api/inventory";
import { useCreateOwnershipTransfer, useOwnershipTransfers } from "@/lib/api/ledger";
import { useAuth } from "@/lib/auth";
import { formatJalaliDateTime, formatNumber } from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

import { Money } from "@/components/ui/money";
/**
 * دفتر مالکیت — انتقال مستقیم موجودی بین دو شریک (SPEC بخش ۱۱).
 *
 * جابجایی دستی تخصیص یک **ردیف سفارش** از همین‌جا نیست؛ چون به آن
 * سفارش بند است، از صفحه خود سفارش انجام می‌شود (دکمه «جابجایی» کنار
 * هر ردیف دفتر مالکیت).
 *
 * @see docs/SPEC.md بخش ۱۱
 */
export default function OwnershipPage() {
  const { can } = useAuth();
  const canTransfer = can("ownership.transfer");

  const [page, setPage] = useState(1);
  const [open, setOpen] = useState(false);

  const transfers = useOwnershipTransfers({ page });

  return (
    <div className="space-y-6">
      <header className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 flex-1">
          <h1 className="text-brand text-2xl font-bold">دفتر مالکیت</h1>
          <p className="text-ink-muted mt-1 text-sm">
            انتقال مستقیم موجودی یک مالک به مالک دیگر، با قیمت توافقی و دلیل.
          </p>
        </div>

        {canTransfer && <Button onClick={() => setOpen(true)}>انتقال تازه</Button>}
      </header>

      {transfers.isError && <Alert tone="error">{errorMessage(transfers.error)}</Alert>}

      {transfers.isLoading ? (
        <LoadingBlock />
      ) : (
        <div className="plain-surface overflow-x-auto rounded-2xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                <th className="px-4 py-3 text-start font-medium">تاریخ</th>
                <th className="px-4 py-3 text-start font-medium">کالا</th>
                <th className="px-4 py-3 text-start font-medium">از</th>
                <th className="px-4 py-3 text-start font-medium">به</th>
                <th className="px-4 py-3 text-start font-medium">تعداد</th>
                <th className="px-4 py-3 text-start font-medium">قیمت واحد</th>
                <th className="px-4 py-3 text-start font-medium">دلیل</th>
              </tr>
            </thead>

            <tbody className="divide-line divide-y">
              {(transfers.data?.rows ?? []).map((row) => (
                <tr key={row.id}>
                  <td className="text-ink-muted px-4 py-3 text-xs" data-numeric>
                    {formatJalaliDateTime(row.created_at)}
                  </td>
                  <td className="px-4 py-3">{row.product_name}</td>
                  <td className="px-4 py-3">{row.from_owner_name}</td>
                  <td className="px-4 py-3">{row.to_owner_name}</td>
                  <td className="px-4 py-3" data-numeric>
                    {formatNumber(row.qty)}
                  </td>
                  <td className="px-4 py-3" data-numeric>
                    <Money rial={row.unit_price_rial} />
                  </td>
                  <td className="text-ink-muted px-4 py-3 text-xs">{row.reason}</td>
                </tr>
              ))}

              {(transfers.data?.rows ?? []).length === 0 && (
                <tr>
                  <td colSpan={7} className="text-ink-muted px-4 py-8 text-center">
                    هنوز انتقالی ثبت نشده است.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      )}

      <Pagination
        page={Number(transfers.data?.meta.page ?? 1)}
        lastPage={Number(transfers.data?.meta.last_page ?? 1)}
        total={Number(transfers.data?.meta.total ?? 0)}
        onChange={setPage}
      />

      {open && <TransferForm onClose={() => setOpen(false)} />}
    </div>
  );
}

function TransferForm({ onClose }: { onClose: () => void }) {
  // هر کدام از این سه فهرست دسترسی خودش را می‌خواهد؛ بدون آن، درخواستش را
  // نمی‌فرستیم و به‌جای فهرست خالی، علت را می‌گوییم.
  const { can } = useAuth();
  const canPickProduct = can("catalog.view");
  const canListLots = can("inventory.view");
  const canListOwners = can("partners.view");
  const owners = useOwners(canListOwners);
  const create = useCreateOwnershipTransfer();

  const [productId, setProductId] = useState<number | null>(null);
  const [productName, setProductName] = useState<string | null>(null);
  const [fromLotId, setFromLotId] = useState<number | null>(null);
  const [toOwnerId, setToOwnerId] = useState<number | null>(null);
  const [qty, setQty] = useState("");
  const [price, setPrice] = useState("");
  const [reason, setReason] = useState("");

  const lots = useStockLots(productId, canListLots);
  const [tried, setTried] = useState(false);

  const qtyValue = parseNumberInput(qty);
  const priceValue = parseNumberInput(price);
  const qtyError =
    tried && (qtyValue === null || qtyValue < 1)
      ? "تعداد باید عددی بزرگ‌تر از صفر باشد."
      : undefined;
  const priceError =
    tried && (priceValue === null || priceValue < 0)
      ? "قیمت واحد را به عدد وارد کنید."
      : undefined;
  const missing = [
    !canPickProduct && "دیدن کالاها (catalog.view)",
    !canListLots && "دیدن موجودی (inventory.view)",
    !canListOwners && "دیدن شرکا (partners.view)",
  ].filter((item): item is string => item !== false);

  return (
    <Modal
      open
      title="انتقال مالکیت تازه"
      onClose={onClose}
      footer={
        <>
          <Button variant="secondary" onClick={onClose}>
            بستن
          </Button>
          <Button
            loading={create.isPending}
            disabled={missing.length > 0}
            onClick={() => {
              setTried(true);
              if (
                fromLotId === null ||
                toOwnerId === null ||
                qtyValue === null ||
                qtyValue < 1 ||
                priceValue === null ||
                priceValue < 0
              ) {
                return;
              }

              create.mutate(
                {
                  from_stock_lot_id: fromLotId,
                  to_owner_id: toOwnerId,
                  qty: qtyValue,
                  unit_price_rial: Math.round(priceValue * 10),
                  reason,
                },
                { onSuccess: onClose },
              );
            }}
          >
            ثبت انتقال
          </Button>
        </>
      }
    >
      <div className="space-y-4">
        {missing.length > 0 && (
          <Alert tone="warning">
            برای ثبت انتقال این دسترسی‌ها هم لازم است: {missing.join("، ")}.
          </Alert>
        )}

        {create.isError && <Alert tone="error">{errorMessage(create.error)}</Alert>}

        <Field
          label="کالا"
          required
          error={fieldError(create.error, "from_stock_lot_id")}
        >
          {() => (
            <ProductPicker
              productId={productId}
              productName={productName}
              onPick={(product) => {
                setProductId(product.id);
                setProductName(product.name);
                setFromLotId(null);
              }}
            />
          )}
        </Field>

        {productId !== null && (
          <Field
            label="دسته مبدأ"
            required
            hint="فقط موجودی آزاد (رزرونشده) قابل انتقال است."
          >
            {(props) => (
              <select
                {...props}
                className={inputClass}
                value={fromLotId ?? ""}
                onChange={(event) => setFromLotId(Number(event.target.value) || null)}
              >
                <option value="">انتخاب کنید…</option>
                {(lots.data?.lots ?? []).map((lot) => (
                  <option key={lot.id} value={lot.id}>
                    {lot.owner_name} — آزاد {formatNumber(lot.free)} — خرید{" "}
                    <Money rial={lot.unit_cost_rial} />
                  </option>
                ))}
              </select>
            )}
          </Field>
        )}

        <Field label="مالک مقصد" required error={fieldError(create.error, "to_owner_id")}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              value={toOwnerId ?? ""}
              onChange={(event) => setToOwnerId(Number(event.target.value) || null)}
            >
              <option value="">انتخاب کنید…</option>
              {(owners.data?.owners ?? []).map((owner) => (
                <option key={owner.id} value={owner.id}>
                  {owner.name}
                </option>
              ))}
            </select>
          )}
        </Field>

        <div className="grid grid-cols-2 gap-3">
          <Field
            label="تعداد"
            required
            error={qtyError ?? fieldError(create.error, "qty")}
          >
            {(props) => (
              <input
                {...props}
                className={inputClass}
                inputMode="numeric"
                value={qty}
                onChange={(event) => setQty(event.target.value)}
              />
            )}
          </Field>

          <Field
            label="قیمت واحد (تومان)"
            required
            error={priceError ?? fieldError(create.error, "unit_price_rial")}
          >
            {(props) => (
              <input
                {...props}
                className={inputClass}
                inputMode="decimal"
                value={price}
                onChange={(event) => setPrice(event.target.value)}
              />
            )}
          </Field>
        </div>

        <Field label="دلیل" required error={fieldError(create.error, "reason")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>
      </div>
    </Modal>
  );
}

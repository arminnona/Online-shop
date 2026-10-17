"use client";

import { useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { LoadingBlock } from "@/components/ui/spinner";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useAdjustLot, useStockLots, type StockLot } from "@/lib/api/inventory";
import { useAuth } from "@/lib/auth";
import { formatJalaliDate, formatNumber } from "@/lib/format";

import { Money } from "@/components/ui/money";
/**
 * دسته‌های موجودی یک کالا، و اصلاح هر دسته.
 *
 * اصلاح **دلیل اجباری** دارد و چیزی را پاک نمی‌کند: یک حرکت تازه ثبت
 * می‌شود و ردپای اشتباه سر جایش می‌ماند.
 *
 * @see docs/SPEC.md بخش ۹ و ۱۱
 */
export function StockLots({ productId }: { productId: number }) {
  const { can } = useAuth();
  const lots = useStockLots(productId);

  const [adjusting, setAdjusting] = useState<StockLot | null>(null);

  if (lots.isLoading) return <LoadingBlock />;
  if (lots.isError) return <Alert tone="error">{errorMessage(lots.error)}</Alert>;

  const rows = lots.data?.lots ?? [];

  if (rows.length === 0) {
    return (
      <Alert tone="info">
        این کالا هیچ دسته موجودی ندارد. با ثبت رسید ورود، دسته ساخته می‌شود.
      </Alert>
    );
  }

  return (
    <div className="space-y-4">
      <div className="overflow-x-auto">
        <table className="w-full text-sm">
          <thead className="bg-page-tint text-ink-muted text-xs">
            <tr>
              <th className="px-3 py-2 text-start font-medium">مالک</th>
              <th className="px-3 py-2 text-start font-medium">قیمت خرید</th>
              <th className="px-3 py-2 text-start font-medium">در انبار</th>
              <th className="px-3 py-2 text-start font-medium">رزرو</th>
              <th className="px-3 py-2 text-start font-medium">آزاد</th>
              <th className="px-3 py-2 text-start font-medium">سری / انقضا</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>

          <tbody className="divide-line divide-y">
            {rows.map((lot) => (
              <tr key={lot.id}>
                <td className="px-3 py-2 font-medium">{lot.owner_name}</td>
                <td className="px-3 py-2" data-numeric>
                  <Money rial={lot.unit_cost_rial} />
                </td>
                <td className="px-3 py-2" data-numeric>
                  {formatNumber(lot.qty_on_hand)}
                </td>
                <td className="text-ink-muted px-3 py-2" data-numeric>
                  {formatNumber(lot.qty_reserved)}
                </td>
                <td className="px-3 py-2" data-numeric>
                  {formatNumber(lot.free)}
                </td>
                <td className="text-ink-muted px-3 py-2 text-xs">
                  {lot.batch_no ?? "—"}
                  {lot.expires_at !== null && (
                    <span className="block">{formatJalaliDate(lot.expires_at)}</span>
                  )}
                </td>
                <td className="px-3 py-2 text-end">
                  {can("inventory.adjust") && (
                    <Button variant="ghost" size="sm" onClick={() => setAdjusting(lot)}>
                      اصلاح
                    </Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {adjusting !== null && (
        <AdjustPanel lot={adjusting} onDone={() => setAdjusting(null)} />
      )}
    </div>
  );
}

function AdjustPanel({ lot, onDone }: { lot: StockLot; onDone: () => void }) {
  const adjust = useAdjustLot();

  const [delta, setDelta] = useState("");
  const [reason, setReason] = useState("");

  return (
    <div className="plain-surface space-y-3 rounded-2xl p-4">
      <div>
        <h3 className="text-sm font-medium">اصلاح دسته «{lot.owner_name}»</h3>
        <p className="text-ink-muted text-xs">
          عدد مثبت یعنی پیدا شد، منفی یعنی کم آمد. موجودی رزروشده قابل کسر نیست.
        </p>
      </div>

      {adjust.isError && <Alert tone="error">{errorMessage(adjust.error)}</Alert>}

      <div className="grid gap-3 sm:grid-cols-[8rem_minmax(0,1fr)]">
        <Field label="تعداد" required error={fieldError(adjust.error, "delta")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              inputMode="numeric"
              placeholder="‎-۳"
              value={delta}
              onChange={(event) => setDelta(event.target.value)}
            />
          )}
        </Field>

        <Field label="دلیل" required error={fieldError(adjust.error, "reason")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              placeholder="مثلاً: شمارش انبار، سه عدد شکسته بود"
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>
      </div>

      <div className="flex justify-end gap-2">
        <Button variant="secondary" size="sm" onClick={onDone}>
          انصراف
        </Button>

        <Button
          size="sm"
          loading={adjust.isPending}
          onClick={() =>
            adjust.mutate({ lotId: lot.id, delta, reason }, { onSuccess: onDone })
          }
        >
          ثبت اصلاح
        </Button>
      </div>
    </div>
  );
}

"use client";

import { useState } from "react";

import { IconClose, IconSearch } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { Money } from "@/components/ui/money";
import { Spinner } from "@/components/ui/spinner";
import {
  useDeskCart,
  useDeskItems,
  type Desk,
  type DeskItemHit,
  type DeskLine,
} from "@/lib/api/order-desk";
import { errorMessage } from "@/lib/api/errors";
import { formatJalaliDateTime, toEnglishDigits, toPersianDigits } from "@/lib/format";
import { useDebouncedValue } from "@/lib/use-debounced-value";

/**
 * سبد مشتری: جستجوی کالا و پکیج، تغییر تعداد، حذف.
 *
 * قیمت هر ردیف را سرور برای گروه **همین مشتری** حساب می‌کند (پله‌ها و جشنواره
 * هم)، پس ادمین عددی می‌بیند که خود مشتری هم می‌دید.
 */
export function DeskCart({ desk, customerId }: { desk: Desk; customerId: number }) {
  const cart = useDeskCart(customerId);
  const [term, setTerm] = useState("");
  const debounced = useDebouncedValue(toEnglishDigits(term));
  const hits = useDeskItems(customerId, debounced);

  const error =
    cart.add.error ?? cart.setQty.error ?? cart.remove.error ?? cart.clear.error ?? null;

  const lines = desk.cart.lines;

  return (
    <section className="space-y-4">
      <header className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-semibold">ردیف‌های سبد</h3>
        {lines.length > 0 && (
          <Button
            variant="ghost"
            size="sm"
            loading={cart.clear.isPending}
            onClick={() => cart.clear.mutate()}
          >
            خالی کردن سبد
          </Button>
        )}
      </header>

      {lines.length > 0 && desk.cart.last_activity_at !== null && (
        <p className="text-ink-muted text-xs">
          این سبد پیش‌تر پر شده بود؛ آخرین تغییر{" "}
          {formatJalaliDateTime(desk.cart.last_activity_at)}.
        </p>
      )}

      {error !== null && <Alert tone="error">{errorMessage(error)}</Alert>}

      <div className="relative">
        <IconSearch className="text-ink-muted pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
        <input
          value={term}
          onChange={(event) => setTerm(event.target.value)}
          placeholder="جستجوی کالا یا پکیج برای افزودن (نام یا کد)"
          className={`${inputClass} ps-9`}
          aria-label="جستجوی کالا"
        />
      </div>

      {hits.isFetching && <Spinner className="text-ink-muted text-sm" />}

      {debounced.trim().length >= 2 &&
        !hits.isFetching &&
        (hits.data?.length ?? 0) === 0 && (
          <p className="text-ink-muted text-sm">کالایی پیدا نشد.</p>
        )}

      {(hits.data?.length ?? 0) > 0 && (
        <ul className="border-line divide-line divide-y rounded-xl border">
          {(hits.data ?? []).map((hit) => (
            <HitRow
              key={`${hit.item_type}-${hit.item_id}`}
              hit={hit}
              adding={cart.add.isPending}
              onAdd={(qty, unitId) =>
                cart.add.mutate(
                  {
                    item_type: hit.item_type,
                    item_id: hit.item_id,
                    qty,
                    unit_id: unitId,
                  },
                  { onSuccess: () => setTerm("") },
                )
              }
            />
          ))}
        </ul>
      )}

      {lines.length === 0 ? (
        <p className="text-ink-muted rounded-xl border border-dashed p-4 text-center text-sm">
          سبد خالی است. کالا را جستجو و اضافه کنید.
        </p>
      ) : (
        <div className="overflow-x-auto">
          <table className="w-full text-sm">
            <thead className="text-ink-muted text-xs">
              <tr className="text-start">
                <th className="py-2 text-start font-medium">کالا</th>
                <th className="py-2 text-start font-medium">قیمت واحد</th>
                <th className="py-2 text-start font-medium">تعداد</th>
                <th className="py-2 text-start font-medium">جمع</th>
                <th className="w-8" />
              </tr>
            </thead>
            <tbody className="divide-line divide-y">
              {lines.map((line) => (
                <LineRow
                  key={line.id}
                  line={line}
                  busy={cart.setQty.isPending || cart.remove.isPending}
                  onQty={(qty) => cart.setQty.mutate({ id: line.id, qty })}
                  onRemove={() => cart.remove.mutate(line.id)}
                />
              ))}
            </tbody>
          </table>
        </div>
      )}

      {lines.length > 0 && (
        <dl className="border-line space-y-1 border-t pt-3 text-sm">
          <div className="flex justify-between">
            <dt className="text-ink-muted">جمع کالاها</dt>
            <dd>
              <Money rial={desk.cart.totals.items_gross_rial} />
            </dd>
          </div>
          <div className="flex justify-between">
            <dt className="text-ink-muted">هزینهٔ ارسال</dt>
            <dd>
              <Money rial={desk.cart.totals.shipping_rial} />
            </dd>
          </div>
          <div className="flex justify-between font-semibold">
            <dt>جمع نقدی</dt>
            <dd>
              <Money rial={desk.cart.totals.total_rial} />
            </dd>
          </div>
          {desk.cart.totals.below_minimum && (
            <p className="text-xs text-red-700 dark:text-red-300">
              حداقل مبلغ سفارش <Money rial={desk.cart.totals.min_total_rial} /> است.
            </p>
          )}
        </dl>
      )}
    </section>
  );
}

function HitRow({
  hit,
  adding,
  onAdd,
}: {
  hit: DeskItemHit;
  adding: boolean;
  onAdd: (qty: number, unitId: number | null) => void;
}) {
  const [qty, setQty] = useState("1");
  const [unitId, setUnitId] = useState<number | null>(hit.units[0]?.id ?? null);
  const parsed = Number(toEnglishDigits(qty));
  const valid = Number.isInteger(parsed) && parsed >= 1;

  return (
    <li className="flex flex-wrap items-center gap-2 px-3 py-2">
      <div className="min-w-40 flex-1">
        <p className="font-medium">{hit.name}</p>
        <p className="text-ink-muted text-xs">
          {hit.item_type === "package" ? "پکیج" : "محصول"}
          {hit.sku ? ` · ${hit.sku}` : ""} · <Money rial={hit.unit_price_rial} />
        </p>
      </div>

      {hit.units.length > 1 && (
        <select
          value={unitId ?? ""}
          onChange={(event) => setUnitId(Number(event.target.value))}
          className={`${inputClass} w-auto`}
          aria-label="واحد فروش"
        >
          {hit.units.map((unit) => (
            <option key={unit.id} value={unit.id}>
              {unit.name}
              {unit.factor > 1 ? ` (${toPersianDigits(unit.factor)} عددی)` : ""}
            </option>
          ))}
        </select>
      )}

      <input
        value={qty}
        onChange={(event) => setQty(event.target.value)}
        inputMode="numeric"
        aria-label="تعداد"
        className={`${inputClass} w-20 text-center`}
      />

      <Button
        size="sm"
        disabled={!valid}
        loading={adding}
        onClick={() => onAdd(parsed, hit.units.length > 1 ? unitId : null)}
      >
        افزودن
      </Button>
    </li>
  );
}

function LineRow({
  line,
  busy,
  onQty,
  onRemove,
}: {
  line: DeskLine;
  busy: boolean;
  onQty: (qty: number) => void;
  onRemove: () => void;
}) {
  const [draft, setDraft] = useState<string | null>(null);

  const commit = () => {
    const parsed = Number(toEnglishDigits(draft ?? ""));
    setDraft(null);

    if (Number.isInteger(parsed) && parsed >= 1 && parsed !== line.qty) onQty(parsed);
  };

  return (
    <tr className="align-top">
      <td className="py-2 pe-3">
        <p className="font-medium">{line.name}</p>
        {line.unit_name !== null && (
          <p className="text-ink-muted text-xs">{line.unit_name}</p>
        )}
        {line.problem !== null && (
          <p className="mt-1 text-xs text-red-700 dark:text-red-300">{line.problem}</p>
        )}
      </td>
      <td className="py-2 pe-3 whitespace-nowrap">
        <Money rial={line.unit_price_rial} />
      </td>
      <td className="py-2 pe-3">
        <input
          value={draft ?? toPersianDigits(line.qty)}
          onChange={(event) => setDraft(event.target.value)}
          onBlur={commit}
          onKeyDown={(event) => {
            if (event.key === "Enter") event.currentTarget.blur();
          }}
          inputMode="numeric"
          disabled={busy}
          aria-label={`تعداد ${line.name}`}
          className={`${inputClass} w-20 text-center`}
        />
      </td>
      <td className="py-2 pe-3 whitespace-nowrap">
        <Money rial={line.gross_rial} />
      </td>
      <td className="py-2">
        <button
          type="button"
          onClick={onRemove}
          disabled={busy}
          aria-label={`حذف ${line.name}`}
          className="text-ink-muted rounded-lg p-1.5 hover:bg-red-50 hover:text-red-700 dark:hover:bg-red-950/40"
        >
          <IconClose className="size-4" />
        </button>
      </td>
    </tr>
  );
}

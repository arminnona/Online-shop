"use client";

import Link from "next/link";
import { useState } from "react";

import { IconArrowLeft, IconClock } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { errorMessage } from "@/lib/api/errors";
import {
  useAdvanceStage,
  useOrderBoard,
  type OrderBoardColumn,
  type OrderRow,
  type OrderStage,
} from "@/lib/api/orders";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import { formatJalaliShort, formatToman, toPersianDigits } from "@/lib/format";

/**
 * نمای کانبان سفارش‌ها.
 *
 * **داده از یک endpoint واحد می‌آید** (`/admin/orders/board`) که خودش
 * ستون‌ها را می‌چیند و سقف هر ستون را اعمال می‌کند — همان چیزی که در
 * فهرست معمولی صفحه‌بندی انجام می‌دهد. اینجا هیچ قاعده‌ای (چه کسی چه
 * مرحله‌ای را می‌بیند، کدام گذار مجاز است) دوباره نوشته نمی‌شود.
 *
 * **جابجایی با کشیدن نیست، با دکمه است.** کشیدن‌و‌رهاکردن روی لمس و با
 * صفحه‌کلید دردسر دارد (همان دلیلی که ترتیب تصویر کالا هم دکمه‌ای شد)،
 * و اینجا عدد مالی پشت هر جابجایی است — یک رهاسازی اشتباه نباید سفارش
 * کسی را جابجا کند.
 *
 * **لغو از کارت ممکن است ولی با یک پنجره،** چون سرور دلیل لغو را
 * اجباری می‌داند؛ جابجایی‌های دیگر مستقیم انجام می‌شوند چون یادداشتشان
 * اختیاری است.
 *
 * @see docs/ROADMAP.md — api/app/Http/Controllers/Api/V1/Admin/OrderController.php
 */
export function OrderBoard({ search }: { search: string }) {
  const board = useOrderBoard(search);
  const { can } = useAuth();

  const [cancelling, setCancelling] = useState<OrderRow | null>(null);

  if (board.isLoading) {
    return (
      <div className="flex gap-3 overflow-x-auto pb-2" aria-hidden>
        {Array.from({ length: 5 }, (_, index) => (
          <div key={index} className="skeleton h-96 w-72 shrink-0 rounded-2xl" />
        ))}
      </div>
    );
  }

  if (board.isError) {
    return <Alert tone="error">{errorMessage(board.error)}</Alert>;
  }

  const columns = board.data ?? [];

  return (
    <>
      <div className="flex items-start gap-3 overflow-x-auto pb-2">
        {columns.map((column) => (
          <Column key={column.stage} column={column} can={can} onCancel={setCancelling} />
        ))}
      </div>

      {cancelling !== null && (
        <CancelModal order={cancelling} onClose={() => setCancelling(null)} />
      )}
    </>
  );
}

function Column({
  column,
  can,
  onCancel,
}: {
  column: OrderBoardColumn;
  can: (permission: string) => boolean;
  onCancel: (order: OrderRow) => void;
}) {
  const hidden = column.total - column.orders.length;

  return (
    <div className="flex w-72 shrink-0 flex-col gap-2">
      <div className="flex items-center gap-2 px-1">
        <h3 className="text-sm font-medium">{column.label}</h3>
        <Badge tone="neutral">{toPersianDigits(column.total)}</Badge>
      </div>

      <div className="plain-surface flex min-h-24 flex-col gap-2 rounded-2xl p-2">
        {column.orders.length === 0 ? (
          <p className="text-ink-muted px-2 py-6 text-center text-xs">سفارشی نیست</p>
        ) : (
          column.orders.map((order) => (
            <Card key={order.id} order={order} can={can} onCancel={onCancel} />
          ))
        )}

        {hidden > 0 && (
          <Link
            href={`/admin/orders?stage=${column.stage}`}
            className="text-brand hover:bg-page-tint flex items-center justify-center gap-1 rounded-xl py-2 text-xs"
          >
            {toPersianDigits(hidden)} سفارش دیگر
            <IconArrowLeft className="size-3" />
          </Link>
        )}
      </div>
    </div>
  );
}

function Card({
  order,
  can,
  onCancel,
}: {
  order: OrderRow;
  can: (permission: string) => boolean;
  onCancel: (order: OrderRow) => void;
}) {
  const advance = useAdvanceStage();
  const allowed = order.next_stages.filter((stage) => can(stage.permission));

  return (
    <div className="bg-surface border-line space-y-2 rounded-xl border p-3 text-sm">
      <div className="flex items-start justify-between gap-2">
        <Link
          href={`/admin/orders?q=${encodeURIComponent(order.number)}`}
          className="hover:text-brand min-w-0 truncate font-medium"
          dir="ltr"
          data-numeric
        >
          {order.number}
        </Link>

        {order.is_overdue && <Badge tone="danger">معوق</Badge>}
      </div>

      <p className="text-ink-muted truncate text-xs">{order.customer_name}</p>

      <div className="flex items-center justify-between">
        <span className="font-bold" data-numeric>
          {formatToman(order.total_rial)}
        </span>
        <span className="text-ink-muted flex items-center gap-1 text-[11px]">
          <IconClock className="size-3" />
          {formatJalaliShort(order.placed_at)}
        </span>
      </div>

      {advance.isError && (
        <p className="text-xs text-rose-600 dark:text-rose-400">
          {errorMessage(advance.error)}
        </p>
      )}

      {allowed.length > 0 && (
        <div className="flex flex-wrap gap-1 pt-1">
          {allowed.map((stage) => (
            <button
              key={stage.value}
              type="button"
              disabled={advance.isPending}
              onClick={() => {
                if (stage.value === "cancelled") {
                  onCancel(order);
                  return;
                }

                advance.mutate({ orderId: order.id, stage: stage.value as OrderStage });
              }}
              className={cn(
                "rounded-full border px-2 py-1 text-[11px] transition",
                stage.value === "cancelled"
                  ? "border-rose-200 text-rose-700 hover:bg-rose-50 dark:border-rose-900 dark:text-rose-400 dark:hover:bg-rose-950/40"
                  : "border-line hover:bg-page-tint",
              )}
            >
              {stage.label}
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

/**
 * پنجره لغو.
 *
 * تنها جایی که کانبان فرم کامل می‌خواهد — بقیه گذارها یادداشت اختیاری
 * دارند و مستقیم انجام می‌شوند.
 */
function CancelModal({ order, onClose }: { order: OrderRow; onClose: () => void }) {
  const advance = useAdvanceStage();
  const [reason, setReason] = useState("");

  return (
    <Modal open title={`لغو سفارش ${order.number}`} onClose={onClose} size="md">
      <div className="space-y-4">
        {advance.isError && <Alert tone="error">{errorMessage(advance.error)}</Alert>}

        <Field
          label="دلیل لغو"
          required
          hint="لغو بی‌دلیل ثبت نمی‌شود: رزرو آزاد و اعتبار برگشت می‌خورد."
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              value={reason}
              onChange={(event) => setReason(event.target.value)}
            />
          )}
        </Field>

        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={onClose}>
            انصراف
          </Button>

          <Button
            variant="danger"
            loading={advance.isPending}
            disabled={reason.trim() === ""}
            onClick={() =>
              advance.mutate(
                { orderId: order.id, stage: "cancelled", note: reason },
                { onSuccess: onClose },
              )
            }
          >
            لغو سفارش
          </Button>
        </div>
      </div>
    </Modal>
  );
}

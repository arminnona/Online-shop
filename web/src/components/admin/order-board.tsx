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
 * **جابجایی هم با کشیدن ممکن است هم با دکمه.** کارت را می‌شود روی ستون
 * مقصد کشید؛ ولی فقط وقتی آن مرحله واقعاً در `next_stages` سفارش و در
 * دسترسی کاربر باشد — رهاسازی روی ستونی که مجاز نیست، بی‌اثر می‌ماند
 * (و کارت برمی‌گردد). دکمه‌ها هم می‌مانند، چون کشیدن روی لمس و با
 * صفحه‌کلید دردسر دارد.
 *
 * **لغو از کارت ممکن است ولی با یک پنجره،** چون سرور دلیل لغو را
 * اجباری می‌داند؛ جابجایی‌های دیگر (چه با کشیدن، چه با دکمه) مستقیم
 * انجام می‌شوند چون یادداشتشان اختیاری است.
 *
 * @see docs/ROADMAP.md — api/app/Http/Controllers/Api/V1/Admin/OrderController.php
 */
export function OrderBoard({ search }: { search: string }) {
  const board = useOrderBoard(search);
  const { can } = useAuth();
  const advance = useAdvanceStage();

  const [cancelling, setCancelling] = useState<OrderRow | null>(null);
  const [dragging, setDragging] = useState<OrderRow | null>(null);
  const [overStage, setOverStage] = useState<string | null>(null);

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

  function handleDrop(targetStage: string) {
    setOverStage(null);

    if (dragging === null) return;

    const target = dragging.next_stages.find(
      (stage) => stage.value === targetStage && can(stage.permission),
    );
    setDragging(null);

    if (target === undefined) return;

    if (target.value === "cancelled") {
      setCancelling(dragging);
      return;
    }

    advance.mutate({ orderId: dragging.id, stage: target.value as OrderStage });
  }

  return (
    <>
      <div className="flex items-start gap-3 overflow-x-auto pb-2">
        {columns.map((column) => (
          <Column
            key={column.stage}
            column={column}
            can={can}
            onCancel={setCancelling}
            draggable={dragging !== null}
            canAccept={
              dragging !== null &&
              dragging.next_stages.some(
                (stage) => stage.value === column.stage && can(stage.permission),
              )
            }
            isOver={overStage === column.stage}
            onDragEnter={() => setOverStage(column.stage)}
            onDragLeave={() => setOverStage((current) => (current === column.stage ? null : current))}
            onDrop={() => handleDrop(column.stage)}
            onCardDragStart={setDragging}
            onCardDragEnd={() => {
              setDragging(null);
              setOverStage(null);
            }}
          />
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
  draggable,
  canAccept,
  isOver,
  onDragEnter,
  onDragLeave,
  onDrop,
  onCardDragStart,
  onCardDragEnd,
}: {
  column: OrderBoardColumn;
  can: (permission: string) => boolean;
  onCancel: (order: OrderRow) => void;
  draggable: boolean;
  canAccept: boolean;
  isOver: boolean;
  onDragEnter: () => void;
  onDragLeave: () => void;
  onDrop: () => void;
  onCardDragStart: (order: OrderRow) => void;
  onCardDragEnd: () => void;
}) {
  const hidden = column.total - column.orders.length;

  return (
    <div className="flex w-72 shrink-0 flex-col gap-2">
      <div className="flex items-center gap-2 px-1">
        <h3 className="text-sm font-medium">{column.label}</h3>
        <Badge tone="neutral">{toPersianDigits(column.total)}</Badge>
      </div>

      <div
        onDragOver={(event) => {
          if (!draggable) return;
          event.preventDefault();
        }}
        onDragEnter={() => draggable && onDragEnter()}
        onDragLeave={() => draggable && onDragLeave()}
        onDrop={(event) => {
          if (!draggable) return;
          event.preventDefault();
          onDrop();
        }}
        className={cn(
          "admin-glass-1 flex min-h-24 flex-col gap-2 p-2 transition duration-300",
          draggable && canAccept && "ring-brand-ring ring-2",
          draggable && !canAccept && "opacity-40",
          isOver && canAccept && "bg-brand-tint-2",
        )}
      >
        {column.orders.length === 0 ? (
          <p className="text-ink-muted px-2 py-6 text-center text-xs">سفارشی نیست</p>
        ) : (
          column.orders.map((order) => (
            <Card
              key={order.id}
              order={order}
              can={can}
              onCancel={onCancel}
              onDragStart={() => onCardDragStart(order)}
              onDragEnd={onCardDragEnd}
            />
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
  onDragStart,
  onDragEnd,
}: {
  order: OrderRow;
  can: (permission: string) => boolean;
  onCancel: (order: OrderRow) => void;
  onDragStart: () => void;
  onDragEnd: () => void;
}) {
  const advance = useAdvanceStage();
  const allowed = order.next_stages.filter((stage) => can(stage.permission));
  const canDrag = allowed.length > 0;

  return (
    <div
      draggable={canDrag}
      onDragStart={(event) => {
        if (!canDrag) return;
        event.dataTransfer.effectAllowed = "move";
        onDragStart();
      }}
      onDragEnd={onDragEnd}
      className={cn(
        // کارت معوق کار دیگری دارد (باید چشم را بگیرد) و شیشه‌اش هم
        // غلیظ‌تر است؛ کارت معمولی کم‌رنگ‌تر می‌ماند تا رقابت نکند.
        order.is_overdue ? "admin-glass-3" : "admin-glass-2",
        "hover-lift enter-fade space-y-2 p-3 text-sm transition-transform duration-300",
        canDrag && "cursor-grab active:cursor-grabbing",
      )}
    >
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

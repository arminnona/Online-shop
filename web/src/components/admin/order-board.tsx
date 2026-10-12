"use client";

import Link from "next/link";
import { useQueryClient } from "@tanstack/react-query";
import { useState } from "react";

import { type OrderSelection } from "@/components/admin/order-selection";
import { IconArrowLeft, IconChevronDown, IconClock } from "@/components/shop/icons";
import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { errorMessage } from "@/lib/api/errors";
import {
  orderKeys,
  useAdvanceStage,
  useAwaitingChequeTotal,
  useOrderBoard,
  type BoardFilters,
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
 * ستون هر مرحله را می‌چیند و سقف هر کدام را اعمال می‌کند — همان چیزی
 * که در فهرست معمولی صفحه‌بندی انجام می‌دهد. اینجا هیچ قاعده‌ای (چه
 * کسی چه مرحله‌ای را می‌بیند، کدام گذار مجاز است) دوباره نوشته نمی‌شود.
 *
 * **این تخته فقط برای بعد از پرداخت است.** سه مرحلهٔ مالی (ثبت‌شده، در
 * انتظار پرداخت، بررسی پرداخت) روی تخته نیستند — بررسی و تأیید فیش و
 * چک در صفحه «پرداخت‌ها و چک‌ها» انجام می‌شود، و سفارش فقط وقتی که
 * پرداختش تأیید و بدهی‌اش صفر شد (خودکار، نه با دکمه) وارد تخته
 * می‌شود؛ ورودش به «تأییدشده» است، نه قبلش. این یعنی تخته هیچ‌وقت
 * سفارش بدهکار نشان نمی‌دهد (خواسته کاربر، ۱۴۰۵/۰۷/۱۲).
 * `OrderStage::awaitingPaymentValues` این سه مرحله را جای دیگری (برچسب
 * «معوق») هنوز می‌شناسد؛ همان فهرستِ فیلترِ جدولِ سفارش‌ها هم آن‌ها را
 * دارد، فقط تخته ندارد.
 *
 * **دو مرحلهٔ پایانی روی تخته نیستند.** بسته‌شده و لغوشده جایی نمی‌روند
 * و ستونشان فقط هر روز بلندتر می‌شود؛ تخته صف کار است و نه بایگانی. در
 * یک کشوی باریک پایین جمع شده‌اند و باز که شود، فهرست ردیفی فشرده‌اند
 * نه کارت: کارت برای چیزی است که می‌خواهی برداری و جابه‌جا کنی.
 * جستجوی بالای صفحه همچنان همه‌شان را پیدا می‌کند.
 *
 * **جابجایی هم با کشیدن ممکن است هم با دکمه.** کارت را می‌شود روی خط
 * مقصد کشید؛ مقصد دقیق، **اولین مرحلهٔ آن خط** است که هم در
 * `next_stages` سفارش باشد و هم در دسترسی کاربر — پس رها کردن روی خطی
 * که هیچ مرحله‌اش مجاز نیست بی‌اثر می‌ماند. برای رفتن به مرحله‌ای
 * غیر از ورودیِ خط، دکمه‌های روی کارت سر جایشان هستند.
 *
 * **لغو از کارت ممکن است ولی با یک پنجره،** چون سرور دلیل لغو را
 * اجباری می‌داند؛ جابجایی‌های دیگر مستقیم انجام می‌شوند چون یادداشتشان
 * اختیاری است. به همین دلیل کشو هم **مقصد کشیدن نیست**: لغو با کشیدن،
 * یعنی یک پنجرهٔ اجباری وسط حرکتی که کاربر فکر می‌کرد تمام شده.
 *
 * @see docs/ROADMAP.md — api/app/Http/Controllers/Api/V1/Admin/OrderController.php
 */

interface Lane {
  key: string;
  label: string;
  /** مرحله‌های این خط، به ترتیب جریان کار. اولینِ مجاز، مقصد رها کردن است. */
  stages: OrderStage[];
}

const LANES: Lane[] = [
  { key: "confirmed", label: "تأییدشده", stages: ["confirmed"] },
  { key: "picking", label: "جمع‌آوری", stages: ["picking"] },
  { key: "packing", label: "بسته‌بندی", stages: ["packing"] },
  { key: "shipped", label: "ارسال‌شده", stages: ["shipped"] },
  { key: "delivered", label: "تحویل‌شده", stages: ["delivered"] },
];

/** مرحله‌های پایانی: روی تخته نیستند، در کشوی بایگانی‌اند. */
const ARCHIVED: OrderStage[] = ["closed", "cancelled"];

export function OrderBoard({
  filters,
  onOpen,
  selection,
}: {
  /** همان فیلترهای فهرست (بدون مرحله)؛ هر ستون خودش مرحله دارد. */
  filters: BoardFilters;
  selection: OrderSelection;
  /** باز کردن پنجرهٔ جزئیات — پنجره مال صفحه است، نه تخته. */
  onOpen: (orderId: number) => void;
}) {
  const board = useOrderBoard(filters);
  const awaitingCheques = useAwaitingChequeTotal(filters).data ?? 0;
  const { can } = useAuth();
  const advance = useAdvanceStage();
  const queryClient = useQueryClient();

  const [cancelling, setCancelling] = useState<OrderRow | null>(null);
  const [moveError, setMoveError] = useState<string | null>(null);
  const [pendingId, setPendingId] = useState<number | null>(null);
  const [dragging, setDragging] = useState<OrderRow | null>(null);
  const [overLane, setOverLane] = useState<string | null>(null);

  if (board.isLoading) {
    return (
      <div
        className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5"
        aria-hidden
      >
        {Array.from({ length: 5 }, (_, index) => (
          <div key={index} className="skeleton h-64 rounded-3xl" />
        ))}
      </div>
    );
  }

  if (board.isError) {
    return <Alert tone="error">{errorMessage(board.error)}</Alert>;
  }

  const columns = board.data ?? [];

  /**
   * مقصد دقیق رها کردن روی یک خط.
   *
   * `undefined` یعنی این سفارش اصلاً نمی‌تواند به این خط برود — نه چون
   * مرحله‌اش نیست، بلکه چون یا گذارش مجاز نیست یا کاربر دسترسی‌اش را
   * ندارد. هر دو حالت یک پاسخ دارند: رها کردن بی‌اثر.
   */
  function dropTarget(order: OrderRow, lane: Lane) {
    /*
     | رها کردن روی خطی که سفارش **همین حالا** در آن است، بی‌اثر است.
     |
     | بدون این شرط، کشیدن یک کارتِ «بررسی پرداخت» و رها کردنش چند
     | سانت آن‌طرف‌تر در همان خط، آن را به «در انتظار پرداخت» برمی‌گرداند
     | — یعنی رد کردن فیش، با یک حرکتِ اتفاقی. برگشت عقب کار درستی است
     | ولی باید **خواسته** باشد، و دکمه‌اش روی کارت هست.
     */
    if (lane.stages.includes(order.stage)) return undefined;

    for (const stage of lane.stages) {
      const match = order.next_stages.find(
        (next) => next.value === stage && can(next.permission),
      );

      if (match !== undefined) return match;
    }

    return undefined;
  }

  /**
   * جابجایی با به‌روزرسانی خوش‌بینانه: کارت بی‌درنگ به ستون مقصد می‌رود و اگر
   * سرور نپذیرفت، وضعیت قبلی برمی‌گردد و خطا نشان داده می‌شود.
   */
  function move(order: OrderRow, stage: OrderStage) {
    const key = orderKeys.board(filters);
    const previous = queryClient.getQueryData<OrderBoardColumn[]>(key);
    const label = order.next_stages.find((next) => next.value === stage)?.label;

    setMoveError(null);
    setPendingId(order.id);

    if (previous !== undefined) {
      queryClient.setQueryData<OrderBoardColumn[]>(
        key,
        previous.map((column) => {
          if (column.stage === order.stage) {
            return {
              ...column,
              total: Math.max(0, column.total - 1),
              orders: column.orders.filter((one) => one.id !== order.id),
            };
          }

          if (column.stage === stage) {
            return {
              ...column,
              total: column.total + 1,
              orders: [
                ...column.orders,
                { ...order, stage, stage_label: label ?? order.stage_label },
              ],
            };
          }

          return column;
        }),
      );
    }

    advance.mutate(
      { orderId: order.id, stage },
      {
        onError: (error) => {
          if (previous !== undefined) queryClient.setQueryData(key, previous);
          setMoveError(errorMessage(error));
          void queryClient.invalidateQueries({ queryKey: orderKeys.all });
        },
        onSettled: () => setPendingId(null),
      },
    );
  }

  function handleDrop(lane: Lane) {
    setOverLane(null);

    if (dragging === null) return;

    const target = dropTarget(dragging, lane);
    const order = dragging;
    setDragging(null);

    if (target === undefined) return;

    move(order, target.value as OrderStage);
  }

  return (
    <>
      {moveError !== null && (
        <Alert tone="error" className="mb-3">
          {moveError}
        </Alert>
      )}

      <div className="grid items-start gap-3 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-5">
        {LANES.map((lane) => (
          <LaneColumn
            key={lane.key}
            lane={lane}
            columns={columns}
            can={can}
            onOpen={onOpen}
            onCancel={setCancelling}
            onMove={move}
            pendingId={pendingId}
            selection={selection}
            filters={filters}
            dragging={dragging !== null}
            canAccept={dragging !== null && dropTarget(dragging, lane) !== undefined}
            isOver={overLane === lane.key}
            onDragEnter={() => setOverLane(lane.key)}
            onDragLeave={() =>
              setOverLane((current) => (current === lane.key ? null : current))
            }
            onDrop={() => handleDrop(lane)}
            onCardDragStart={setDragging}
            onCardDragEnd={() => {
              setDragging(null);
              setOverLane(null);
            }}
          />
        ))}
      </div>

      {/* سفارش تحویل‌شده‌ای که فقط منتظر پاس شدن چک است کار صف نیست و ماه‌ها
          می‌ماند؛ جایش «میز چک» است؛ زیر تخته و بالای بایگانی. */}
      {awaitingCheques > 0 && (
        <Link
          href="/admin/cheques"
          className="plain-surface hover:bg-page-tint my-3 flex flex-wrap items-center gap-2 rounded-2xl px-4 py-3 text-sm transition"
        >
          <IconClock className="text-ink-muted size-4.5" />
          <span>
            <span className="font-bold" data-numeric>
              {toPersianDigits(awaitingCheques)}
            </span>{" "}
            سفارش تحویل‌شده منتظر پاس شدن چک است
          </span>
          <span className="text-ink-muted text-xs">
            — با پاس شدن آخرین چک خودکار بسته می‌شود
          </span>
          <span className="text-brand ms-auto flex items-center gap-1 text-xs font-medium">
            رفتن به میز چک
            <IconArrowLeft className="size-3.5" />
          </span>
        </Link>
      )}

      <ArchiveDrawer columns={columns} onOpen={onOpen} />

      {cancelling !== null && (
        <CancelModal order={cancelling} onClose={() => setCancelling(null)} />
      )}
    </>
  );
}

/**
 * یک خط از تخته.
 *
 * ارتفاعش **سقف دارد** و داخلش اسکرول می‌خورد. بدون این سقف، یک خط
 * شلوغ کل صفحه را بلند می‌کرد و خط‌های کناری‌اش را به یک نوار خالی
 * دراز تبدیل. با سقف، تخته همیشه در یک نگاه جا می‌شود.
 */
function LaneColumn({
  lane,
  columns,
  can,
  onOpen,
  onCancel,
  onMove,
  pendingId,
  dragging,
  canAccept,
  isOver,
  onDragEnter,
  onDragLeave,
  onDrop,
  onCardDragStart,
  onCardDragEnd,
  selection,
  filters,
}: {
  selection: OrderSelection;
  filters: BoardFilters;
  lane: Lane;
  columns: OrderBoardColumn[];
  can: (permission: string) => boolean;
  onOpen: (orderId: number) => void;
  onCancel: (order: OrderRow) => void;
  onMove: (order: OrderRow, stage: OrderStage) => void;
  pendingId: number | null;
  dragging: boolean;
  canAccept: boolean;
  isOver: boolean;
  onDragEnter: () => void;
  onDragLeave: () => void;
  onDrop: () => void;
  onCardDragStart: (order: OrderRow) => void;
  onCardDragEnd: () => void;
}) {
  const mine = columns.filter((column) => lane.stages.includes(column.stage));

  const total = mine.reduce((sum, column) => sum + column.total, 0);

  /*
   | ترتیب داخل خط **قدیمی‌ترین اول** است، همان قاعده‌ای که سرور برای هر
   | ستون دارد. چون دو ستون را به هم می‌چسبانیم، باید دوباره مرتب شوند
   | وگرنه کل «جمع‌آوری» بالای کل «بسته‌بندی» می‌نشیند و صف به هم
   | می‌ریزد.
   */
  const orders = mine
    .flatMap((column) => column.orders)
    .sort((a, b) => a.placed_at.localeCompare(b.placed_at));

  const hidden = total - orders.length;

  return (
    <div className="flex min-w-0 flex-col gap-2">
      <div className="flex items-center gap-2 px-1">
        <input
          type="checkbox"
          aria-label={`انتخاب همهٔ ${lane.label}`}
          disabled={orders.length === 0}
          checked={
            orders.length > 0 && orders.every((one) => selection.isSelected(one.id))
          }
          onChange={(event) => selection.setMany(orders, event.target.checked)}
        />
        <h3 className="text-sm font-medium">{lane.label}</h3>
        <Badge tone="neutral">{toPersianDigits(total)}</Badge>

        {/* ستون سقف نمایش دارد؛ «همه» با فیلتر سمت سرور انتخاب می‌شود. */}
        {hidden > 0 &&
          selection.all === null &&
          orders.every((one) => selection.isSelected(one.id)) && (
            <button
              type="button"
              className="text-brand text-xs"
              onClick={() =>
                selection.selectAllMatching(
                  { ...filters, stages: lane.stages },
                  total,
                  orders,
                )
              }
            >
              انتخاب هر {toPersianDigits(total)}
            </button>
          )}
      </div>

      <div
        onDragOver={(event) => {
          if (!dragging) return;
          event.preventDefault();
        }}
        onDragEnter={() => dragging && onDragEnter()}
        onDragLeave={(event) => {
          if (!dragging) return;
          // ورود به فرزند همین ستون خروج حساب نمی‌شود (جلوگیری از چشمک).
          if (event.currentTarget.contains(event.relatedTarget as Node | null)) return;
          onDragLeave();
        }}
        onDrop={(event) => {
          if (!dragging) return;
          event.preventDefault();
          onDrop();
        }}
        className={cn(
          "admin-card thin-scroll flex max-h-[min(34rem,65vh)] min-h-20 flex-col gap-1.5 overflow-y-auto p-1.5 transition duration-300",
          dragging && canAccept && "ring-brand-ring ring-2",
          dragging && !canAccept && "opacity-40",
          isOver && canAccept && "bg-brand-tint-2",
        )}
      >
        {orders.length === 0 ? (
          <p className="text-ink-muted px-2 py-5 text-center text-xs">سفارشی نیست</p>
        ) : (
          orders.map((order) => (
            <Card
              key={order.id}
              order={order}
              can={can}
              /* بَج مرحله فقط وقتی لازم است که خط چند مرحله داشته باشد. */
              showStage={lane.stages.length > 1}
              onOpen={onOpen}
              onCancel={onCancel}
              onMove={onMove}
              pending={pendingId === order.id}
              selected={selection.isSelected(order.id)}
              onToggle={() => selection.toggle(order, orders)}
              onDragStart={() => onCardDragStart(order)}
              onDragEnd={onCardDragEnd}
            />
          ))
        )}

        {hidden > 0 && (
          <Link
            href={`/admin/orders?stage=${lane.stages[0]}`}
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

/**
 * کشوی بایگانی: بسته‌شده و لغوشده.
 *
 * بسته است مگر اینکه کاربر بخواهد، و باز هم که شود **کارت نمی‌سازد**:
 * ردیف‌های یک‌خطی. اینها فقط خوانده می‌شوند و هیچ‌وقت جابه‌جا نمی‌شوند،
 * پس نه دکمهٔ گذار دارند و نه قابل کشیدن‌اند.
 */
function ArchiveDrawer({
  columns,
  onOpen,
}: {
  columns: OrderBoardColumn[];
  onOpen: (orderId: number) => void;
}) {
  const [open, setOpen] = useState(false);

  const mine = columns.filter((column) => ARCHIVED.includes(column.stage));
  const total = mine.reduce((sum, column) => sum + column.total, 0);

  if (total === 0) {
    return null;
  }

  return (
    <section className="admin-card mt-3 overflow-hidden">
      <button
        type="button"
        onClick={() => setOpen((value) => !value)}
        aria-expanded={open}
        className="hover:bg-page-tint flex w-full items-center gap-3 px-4 py-3 text-start transition"
      >
        <IconChevronDown
          className={cn("size-4 transition-transform", open && "rotate-180")}
        />

        <span className="text-sm font-medium">بایگانی</span>

        <span className="text-ink-muted flex flex-wrap gap-3 text-xs">
          {mine.map((column) => (
            <span key={column.stage}>
              {column.label} {toPersianDigits(column.total)}
            </span>
          ))}
        </span>

        <span className="flex-1" />

        <span className="text-ink-muted text-xs">{open ? "بستن" : "دیدن"}</span>
      </button>

      {open && (
        <div className="border-line thin-scroll max-h-80 overflow-y-auto border-t">
          {mine.map((column) => (
            <div key={column.stage}>
              {column.orders.map((order) => (
                <button
                  key={order.id}
                  type="button"
                  onClick={() => onOpen(order.id)}
                  className="border-line hover:bg-page-tint flex w-full items-center gap-3 border-b px-4 py-2 text-start text-sm transition last:border-b-0"
                >
                  <span className="w-28 shrink-0 font-medium" dir="ltr" data-numeric>
                    {order.number}
                  </span>

                  <span className="min-w-0 flex-1 truncate">{order.customer_name}</span>

                  <Badge tone={order.stage === "cancelled" ? "danger" : "success"}>
                    {order.stage_label}
                  </Badge>

                  <span className="text-ink-muted hidden w-24 shrink-0 text-end text-xs sm:block">
                    {formatJalaliShort(order.placed_at)}
                  </span>

                  <span className="w-28 shrink-0 text-end font-medium" data-numeric>
                    {formatToman(order.total_rial)}
                  </span>
                </button>
              ))}

              {column.total > column.orders.length && (
                <Link
                  href={`/admin/orders?stage=${column.stage}`}
                  className="text-brand hover:bg-page-tint flex items-center justify-center gap-1 py-2.5 text-xs"
                >
                  {toPersianDigits(column.total - column.orders.length)} سفارش دیگر در{" "}
                  {column.label}
                  <IconArrowLeft className="size-3" />
                </Link>
              )}
            </div>
          ))}
        </div>
      )}
    </section>
  );
}

/**
 * کارت سفارش — فشرده.
 *
 * دو خط است و نه پنج: شماره و مبلغ بالا، مشتری و تاریخ پایین. بَج فقط
 * وقتی می‌آید که چیزی **غیرعادی** باشد (معوق، چک نقد نشده) — وضعیت
 * عادی خبر نیست و جا گرفتنش یعنی کمتر کارت در یک نگاه.
 *
 * دکمه‌های گذار **همیشه دیده می‌شوند.** یک بار پنهانشان کردیم تا با
 * hover باز شوند؛ ولی کاری که روی کارت می‌شود کرد، نباید پیدا کردن
 * داشته باشد — و روی لمس اصلاً hover وجود ندارد.
 */
function Card({
  order,
  can,
  showStage,
  onOpen,
  onCancel,
  onMove,
  pending,
  selected,
  onToggle,
  onDragStart,
  onDragEnd,
}: {
  selected: boolean;
  onToggle: () => void;
  order: OrderRow;
  can: (permission: string) => boolean;
  showStage: boolean;
  onOpen: (orderId: number) => void;
  onCancel: (order: OrderRow) => void;
  onMove: (order: OrderRow, stage: OrderStage) => void;
  pending: boolean;
  onDragStart: () => void;
  onDragEnd: () => void;
}) {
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
        "rounded-2xl border bg-[color:var(--admin-canvas)] px-2.5 py-2 text-sm shadow-sm transition",
        // کارت معوق کار دیگری دارد و باید چشم را بگیرد.
        order.is_overdue
          ? "border-[color:var(--admin-amber)]"
          : "border-[color:var(--admin-line)]",
        canDrag && "cursor-grab active:cursor-grabbing",
        selected && "ring-brand-ring ring-2",
      )}
    >
      <div className="flex items-center gap-2">
        <input
          type="checkbox"
          aria-label={`انتخاب سفارش ${order.number}`}
          checked={selected}
          onChange={onToggle}
          className="shrink-0"
        />

        {/*
          شماره، پنجرهٔ جزئیات را باز می‌کند و نه یک لینک جستجو: کاربر
          همین حالا در صفحهٔ سفارش‌هاست و فرستادنش به فهرستِ فیلترشدهٔ
          همین صفحه، یک کلیک اضافه است.
        */}
        <button
          type="button"
          onClick={() => onOpen(order.id)}
          className="hover:text-brand min-w-0 truncate text-start font-medium"
          dir="ltr"
          data-numeric
        >
          {order.number}
        </button>

        <span className="flex-1" />

        <span className="shrink-0 text-xs font-bold" data-numeric>
          {formatToman(order.total_rial)}
        </span>
      </div>

      <div className="text-ink-muted mt-1 flex items-center gap-2 text-[11px]">
        <span className="min-w-0 flex-1 truncate">{order.customer_name}</span>

        <span className="flex shrink-0 items-center gap-1">
          <IconClock className="size-3" />
          {formatJalaliShort(order.placed_at)}
        </span>
      </div>

      {(showStage ||
        order.is_overdue ||
        order.has_uncleared_cheque ||
        order.awaiting_cheque_settlement) && (
        <div className="mt-1.5 flex flex-wrap gap-1">
          {showStage && <Badge tone="neutral">{order.stage_label}</Badge>}
          {order.is_overdue && <Badge tone="danger">معوق</Badge>}
          {order.has_uncleared_cheque && <Badge tone="warning">چک نقد نشده</Badge>}
          {order.awaiting_cheque_settlement && (
            <Badge tone="warning">در انتظار تسویه چک</Badge>
          )}
        </div>
      )}

      {allowed.length > 0 && (
        <div className="mt-1.5 flex flex-wrap gap-1">
          {allowed.map((stage) => (
            <button
              key={stage.value}
              type="button"
              disabled={pending}
              onClick={() => {
                if (stage.value === "cancelled") {
                  onCancel(order);
                  return;
                }

                onMove(order, stage.value as OrderStage);
              }}
              className={cn(
                "rounded-full border px-2 py-0.5 text-[11px] transition",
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

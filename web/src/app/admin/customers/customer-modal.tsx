"use client";

import Link from "next/link";
import { useState, type ReactNode } from "react";

import { LoyaltyTab } from "./loyalty-tab";

import { Alert } from "@/components/ui/alert";
import { Badge } from "@/components/ui/badge";
import { Button } from "@/components/ui/button";
import { ConfirmDialog } from "@/components/ui/confirm-dialog";
import { Field, inputClass } from "@/components/ui/field";
import { Modal } from "@/components/ui/modal";
import { LoadingBlock } from "@/components/ui/spinner";
import { useCreditLedger } from "@/lib/api/credit";
import {
  useCustomer,
  useSetCustomerPassword,
  useUpdateCustomer,
  type CustomerDetail,
  type CustomerGroup,
  type CustomerOrderSummary,
  type CustomerOverview,
} from "@/lib/api/customers";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useAuth } from "@/lib/auth";
import { cn } from "@/lib/cn";
import {
  formatJalaliDate,
  formatJalaliDateTime,
  formatJalaliShort,
  formatNumber,
  toPersianDigits,
} from "@/lib/format";
import { parseNumberInput } from "@/lib/number-input";

import { Money } from "@/components/ui/money";
type Tab =
  | "overview"
  | "info"
  | "password"
  | "orders"
  | "credit"
  | "loyalty"
  | "addresses"
  | "activity";

const EVENT_LABELS: Record<string, string> = {
  created: "ایجاد",
  updated: "ویرایش",
  deactivated: "غیرفعال‌سازی",
  password_changed: "تغییر رمز عبور توسط مدیر",
};

function Info({ label, value, dir }: { label: string; value: ReactNode; dir?: string }) {
  return (
    <div className="plain-surface rounded-xl p-3 text-center">
      <p className="text-ink-muted text-xs">{label}</p>
      <p className="mt-1 font-medium" dir={dir} data-numeric>
        {value}
      </p>
    </div>
  );
}

export function CustomerDetailModal({
  customerId,
  canEdit,
  groups,
  onClose,
}: {
  customerId: number;
  canEdit: boolean;
  groups: CustomerGroup[];
  onClose: () => void;
}) {
  const { can } = useAuth();
  const detail = useCustomer(customerId);
  const [tab, setTab] = useState<Tab>("overview");

  const customer = detail.data?.customer;

  const tabs: { key: Tab; label: string; show: boolean }[] = [
    { key: "overview", label: "نمای کلی", show: true },
    { key: "info", label: "اطلاعات", show: true },
    { key: "password", label: "رمز عبور", show: canEdit },
    { key: "orders", label: "سفارش‌ها", show: true },
    { key: "credit", label: "اعتبار", show: can("credit.view") },
    { key: "loyalty", label: "سطح و امتیاز", show: can("loyalty.view") },
    { key: "addresses", label: "آدرس‌ها", show: true },
    { key: "activity", label: "فعالیت", show: can("activity_log.view") },
  ];

  const title =
    customer === undefined
      ? "مشتری"
      : customer.name !== null && customer.name.trim() !== ""
        ? customer.name
        : toPersianDigits(customer.mobile);

  return (
    <Modal open title={title} onClose={onClose} size="xl">
      {detail.isError && <Alert tone="error">{errorMessage(detail.error)}</Alert>}

      {detail.isLoading || customer === undefined ? (
        <LoadingBlock />
      ) : (
        <div className="space-y-5">
          <nav
            className="bg-page-tint flex flex-wrap gap-1 rounded-xl p-1"
            role="tablist"
          >
            {tabs
              .filter((item) => item.show)
              .map((item) => (
                <button
                  key={item.key}
                  type="button"
                  role="tab"
                  aria-selected={tab === item.key}
                  className={cn(
                    "flex-1 rounded-lg px-3 py-1.5 text-sm whitespace-nowrap transition",
                    tab === item.key ? "bg-brand text-white" : "hover:bg-white/60",
                  )}
                  onClick={() => setTab(item.key)}
                >
                  {item.label}
                </button>
              ))}
          </nav>

          {tab === "overview" && detail.data?.overview !== undefined && (
            <OverviewTab
              customer={customer}
              overview={detail.data.overview}
              orders={detail.data.recent_orders}
              onGoTab={setTab}
            />
          )}
          {tab === "info" && (
            <InfoTab
              customer={customer}
              canEdit={canEdit}
              groups={groups}
              customerId={customerId}
            />
          )}
          {tab === "password" && canEdit && (
            <PasswordTab customer={customer} customerId={customerId} />
          )}
          {tab === "orders" && (
            <OrdersTab customer={customer} orders={detail.data?.recent_orders ?? []} />
          )}
          {tab === "credit" && <CreditTab customerId={customerId} customer={customer} />}
          {tab === "loyalty" && <LoyaltyTab customerId={customerId} />}
          {tab === "addresses" && <AddressesTab customer={customer} />}
          {tab === "activity" && <ActivityTab items={detail.data?.activity ?? []} />}
        </div>
      )}
    </Modal>
  );
}

/* ─── نمای کلی ────────────────────────────────────────────────────────── */

/**
 * همه‌چیز دربارهٔ مشتری در یک نگاه: خرید، بدهی، اعتبار، وضعیت چک، و کارهای
 * معلق (سفارش منتظر پرداخت، تیکت باز، سبد نیمه‌کاره) با میان‌بر به همان بخش.
 * عددها از قاعده‌های خود سامانه می‌آیند؛ اینجا چیزی حساب نمی‌شود.
 */
function OverviewTab({
  customer,
  overview,
  orders,
  onGoTab,
}: {
  customer: CustomerDetail;
  overview: CustomerOverview;
  orders: CustomerOrderSummary[];
  onGoTab: (tab: Tab) => void;
}) {
  const { can } = useAuth();
  const cheque = overview.cheque;
  const usedPct =
    cheque.limit_rial > 0
      ? Math.min(100, (cheque.used_rial / cheque.limit_rial) * 100)
      : 100;

  const todo: { key: string; text: ReactNode; action?: ReactNode }[] = [];

  if (overview.awaiting_payment_orders > 0) {
    todo.push({
      key: "orders",
      text: `${toPersianDigits(overview.awaiting_payment_orders)} سفارش منتظر پرداخت است.`,
      action: (
        <button
          type="button"
          className="text-brand font-medium underline"
          onClick={() => onGoTab("orders")}
        >
          دیدن سفارش‌ها
        </button>
      ),
    });
  }

  if (cheque.bounced_count > 0) {
    todo.push({
      key: "bounced",
      text: (
        <span className="font-medium text-red-700 dark:text-red-300">
          {toPersianDigits(cheque.bounced_count)} چک برگشتی (
          <Money rial={cheque.bounced_rial} />
          ).
        </span>
      ),
    });
  }

  if (overview.open_tickets > 0) {
    todo.push({
      key: "tickets",
      text: `${toPersianDigits(overview.open_tickets)} تیکت باز دارد.`,
      action: can("tickets.view") ? (
        <Link href="/admin/tickets" className="text-brand font-medium underline">
          دیدن تیکت‌ها
        </Link>
      ) : undefined,
    });
  }

  if (overview.cart_items > 0) {
    todo.push({
      key: "cart",
      text: `سبد نیمه‌کاره دارد: ${toPersianDigits(overview.cart_items)} ردیف${
        overview.cart_last_activity_at
          ? ` (آخرین تغییر ${formatJalaliDateTime(overview.cart_last_activity_at)})`
          : ""
      }.`,
      action: can("orders.create_for_customer") ? (
        <Link
          href={`/admin/orders/new?customer=${customer.id}`}
          className="text-brand font-medium underline"
        >
          ادامهٔ سفارش برای مشتری
        </Link>
      ) : undefined,
    });
  }

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        <Info label="مجموع خرید" value={<Money rial={customer.total_purchase_rial} />} />
        <Info label="تعداد سفارش" value={formatNumber(customer.orders_count)} />
        <Info label="بدهی (مانده)" value={<Money rial={customer.outstanding_rial} />} />
        <Info label="اعتبار" value={<Money rial={customer.credit_balance_rial} />} />
        <Info label="سطح" value={overview.level_name ?? "—"} />
      </div>

      <section className="plain-surface space-y-3 rounded-2xl p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h3 className="font-bold">وضعیت چک</h3>
          {cheque.eligible ? (
            <Badge tone="success">مجاز به خرید چکی</Badge>
          ) : (
            <Badge tone="danger">{cheque.reason_label ?? "خرید چکی ممکن نیست"}</Badge>
          )}
        </div>

        <div className="bg-page-tint h-2 overflow-hidden rounded-full" aria-hidden>
          <div className="bg-brand h-full" style={{ width: `${usedPct}%` }} />
        </div>

        <dl className="grid grid-cols-2 gap-3 text-sm md:grid-cols-5">
          <div>
            <dt className="text-ink-muted text-xs">سقف</dt>
            <dd className="font-medium">
              <Money rial={cheque.limit_rial} />
            </dd>
          </div>
          <div>
            <dt className="text-ink-muted text-xs">مصرف‌شده</dt>
            <dd className="font-medium">
              <Money rial={cheque.used_rial} />
            </dd>
          </div>
          <div>
            <dt className="text-ink-muted text-xs">باقی‌مانده</dt>
            <dd className="font-medium">
              <Money rial={cheque.available_rial} />
            </dd>
          </div>
          <div>
            <dt className="text-ink-muted text-xs">چک باز</dt>
            <dd className="font-medium">
              {toPersianDigits(cheque.open_count)} ({<Money rial={cheque.open_rial} />})
            </dd>
          </div>
          <div>
            <dt className="text-ink-muted text-xs">چک برگشتی</dt>
            <dd className={cn("font-medium", cheque.bounced_count > 0 && "text-red-600")}>
              {toPersianDigits(cheque.bounced_count)}
            </dd>
          </div>
        </dl>
      </section>

      <section className="plain-surface space-y-2 rounded-2xl p-4">
        <h3 className="font-bold">نیاز به پیگیری</h3>
        {todo.length === 0 ? (
          <p className="text-ink-muted text-sm">مورد معلقی نیست.</p>
        ) : (
          <ul className="space-y-1.5 text-sm">
            {todo.map((item) => (
              <li key={item.key} className="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span>{item.text}</span>
                {item.action}
              </li>
            ))}
          </ul>
        )}

        {can("orders.create_for_customer") && (
          <div className="pt-2">
            <Button asChild size="sm">
              <Link href={`/admin/orders/new?customer=${customer.id}`}>
                ثبت سفارش برای این مشتری
              </Link>
            </Button>
          </div>
        )}
      </section>

      <section className="space-y-2">
        <div className="flex items-center justify-between">
          <h3 className="font-bold">آخرین سفارش‌ها</h3>
          <button
            type="button"
            className="text-brand text-sm"
            onClick={() => onGoTab("orders")}
          >
            همه
          </button>
        </div>

        {orders.length === 0 ? (
          <p className="text-ink-muted text-sm">هنوز سفارشی ندارد.</p>
        ) : (
          <ul className="plain-surface divide-line divide-y rounded-2xl text-sm">
            {orders.slice(0, 5).map((order) => (
              <li
                key={order.id}
                className="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5"
              >
                <Link
                  href={`/admin/orders?q=${order.number}`}
                  className="text-brand font-medium"
                  dir="ltr"
                >
                  {order.number}
                </Link>
                <span className="text-ink-muted text-xs">{order.stage_label}</span>
                <span className="text-ink-muted text-xs">
                  {order.placed_at ? formatJalaliShort(order.placed_at) : "—"}
                </span>
                <Money rial={order.total_rial} />
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

/* ─── اطلاعات ─────────────────────────────────────────────────────────── */

function InfoTab({
  customer,
  customerId,
  canEdit,
  groups,
}: {
  customer: CustomerDetail;
  customerId: number;
  canEdit: boolean;
  groups: CustomerGroup[];
}) {
  const update = useUpdateCustomer();
  const [tried, setTried] = useState(false);
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [saved, setSaved] = useState(false);

  const [name, setName] = useState(customer.name ?? "");
  const [mobile, setMobile] = useState(customer.mobile);
  const [invoiceName, setInvoiceName] = useState(customer.invoice_name ?? "");
  const [nationalId, setNationalId] = useState(customer.national_id ?? "");
  const [economicCode, setEconomicCode] = useState(customer.economic_code ?? "");
  const [note, setNote] = useState(customer.note ?? "");
  const [groupId, setGroupId] = useState(customer.group_id);
  const [creditPercent, setCreditPercent] = useState(
    String(customer.credit_rate_bp / 100),
  );
  const [isActive, setIsActive] = useState(customer.is_active);

  const creditValue = parseNumberInput(creditPercent);
  const creditInvalid = creditValue === null || creditValue < 0 || creditValue > 100;
  const creditError =
    tried && creditInvalid ? "درصد اعتبار را عددی بین ۰ تا ۱۰۰ وارد کنید." : undefined;

  const err = (field: string) => fieldError(update.error, field);

  const save = () => {
    if (creditValue === null) return;
    setSaved(false);
    update.mutate(
      {
        id: customerId,
        input: {
          name,
          mobile,
          invoice_name: invoiceName,
          national_id: nationalId,
          economic_code: economicCode,
          note,
          group_id: groupId,
          credit_rate_percent: creditValue,
          is_active: isActive,
        },
      },
      {
        onSuccess: () => {
          setSaved(true);
          setConfirmOpen(false);
        },
      },
    );
  };

  return (
    <div className="space-y-5">
      <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Info label="مانده اعتبار" value=<Money rial={customer.credit_balance_rial} /> />
        <Info label="تعداد سفارش" value={formatNumber(customer.orders_count)} />
        <Info label="مجموع خرید" value=<Money rial={customer.total_purchase_rial} /> />
        <Info label="عضویت" value={formatJalaliDate(customer.created_at)} />
      </div>

      {update.isError && <Alert tone="error">{errorMessage(update.error)}</Alert>}
      {saved && <Alert tone="success">تغییرات ذخیره شد.</Alert>}

      <div className="grid gap-3 sm:grid-cols-2">
        <Field
          label="نام"
          error={err("name")}
          hint="اگر خالی باشد «بدون نام» نمایش داده می‌شود."
        >
          {(props) => (
            <input
              {...props}
              className={inputClass}
              disabled={!canEdit}
              value={name}
              onChange={(event) => setName(event.target.value)}
            />
          )}
        </Field>

        <Field label="موبایل" error={err("mobile")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              inputMode="tel"
              disabled={!canEdit}
              value={mobile}
              onChange={(event) => setMobile(event.target.value)}
            />
          )}
        </Field>

        <Field label="نام روی فاکتور (حقیقی/حقوقی)" error={err("invoice_name")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              disabled={!canEdit}
              value={invoiceName}
              onChange={(event) => setInvoiceName(event.target.value)}
            />
          )}
        </Field>

        <Field label="کد ملی / شناسه ملی" error={err("national_id")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              disabled={!canEdit}
              value={nationalId}
              onChange={(event) => setNationalId(event.target.value)}
            />
          )}
        </Field>

        <Field label="کد اقتصادی" error={err("economic_code")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              dir="ltr"
              disabled={!canEdit}
              value={economicCode}
              onChange={(event) => setEconomicCode(event.target.value)}
            />
          )}
        </Field>

        <Field label="گروه" error={err("group_id")}>
          {(props) => (
            <select
              {...props}
              className={inputClass}
              disabled={!canEdit}
              value={groupId}
              onChange={(event) => setGroupId(Number(event.target.value))}
            >
              {groups.map((group) => (
                <option key={group.id} value={group.id}>
                  {group.name}
                </option>
              ))}
            </select>
          )}
        </Field>

        <Field label="درصد اعتبار" error={creditError ?? err("credit_rate_percent")}>
          {(props) => (
            <input
              {...props}
              className={inputClass}
              disabled={!canEdit}
              inputMode="decimal"
              value={creditPercent}
              onChange={(event) => setCreditPercent(event.target.value)}
            />
          )}
        </Field>

        <Field label="وضعیت">
          {() => (
            <label className="flex h-10 items-center gap-2 text-sm">
              <input
                type="checkbox"
                disabled={!canEdit}
                checked={isActive}
                onChange={(event) => setIsActive(event.target.checked)}
              />
              فعال
            </label>
          )}
        </Field>

        <Field label="یادداشت داخلی" error={err("note")} className="sm:col-span-2">
          {(props) => (
            <textarea
              {...props}
              className={inputClass + " min-h-20"}
              disabled={!canEdit}
              value={note}
              onChange={(event) => setNote(event.target.value)}
            />
          )}
        </Field>
      </div>

      {canEdit && (
        <div className="flex justify-end">
          <Button
            loading={update.isPending}
            onClick={() => {
              setTried(true);
              if (creditInvalid) return;
              // غیرفعال‌کردن نشست‌های مشتری را می‌بندد؛ تأیید می‌خواهد.
              if (customer.is_active && !isActive) {
                setConfirmOpen(true);
                return;
              }
              save();
            }}
          >
            ذخیره
          </Button>
        </div>
      )}

      <ConfirmDialog
        open={confirmOpen}
        title="غیرفعال‌کردن مشتری"
        description="مشتری از همه دستگاه‌ها خارج می‌شود و تا فعال‌شدن دوباره نمی‌تواند وارد شود یا خرید کند."
        confirmLabel="غیرفعال شود"
        loading={update.isPending}
        error={update.error}
        onConfirm={save}
        onClose={() => setConfirmOpen(false)}
      />
    </div>
  );
}

/* ─── رمز عبور ────────────────────────────────────────────────────────── */

function generatePassword(): string {
  const alphabet = "abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789";
  const bytes = new Uint32Array(12);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (n) => alphabet[n % alphabet.length]).join("");
}

function PasswordTab({
  customer,
  customerId,
}: {
  customer: CustomerDetail;
  customerId: number;
}) {
  const setPassword = useSetCustomerPassword();
  const [password, setPasswordValue] = useState("");
  const [confirmation, setConfirmation] = useState("");
  const [show, setShow] = useState(false);
  const [done, setDone] = useState(false);

  const mismatch = confirmation !== "" && confirmation !== password;

  return (
    <div className="max-w-md space-y-4">
      <p className="text-ink-muted text-sm">
        {customer.has_password
          ? "این مشتری رمز عبور دارد؛ رمز جدید جایگزین رمز قبلی می‌شود."
          : "این مشتری فقط با کد پیامکی وارد می‌شود. با تعیین رمز، با موبایل و رمز هم می‌تواند وارد شود."}{" "}
        پس از ثبت، مشتری از همه دستگاه‌ها خارج می‌شود.
      </p>

      {done && <Alert tone="success">رمز عبور ثبت شد.</Alert>}

      <Field
        label="رمز عبور جدید"
        hint="حداقل ۸ کاراکتر"
        error={fieldError(setPassword.error, "password")}
      >
        {(props) => (
          <input
            {...props}
            className={inputClass}
            dir="ltr"
            type={show ? "text" : "password"}
            autoComplete="new-password"
            value={password}
            onChange={(event) => {
              setPasswordValue(event.target.value);
              setDone(false);
            }}
          />
        )}
      </Field>

      <Field
        label="تکرار رمز عبور"
        error={mismatch ? "تکرار رمز یکسان نیست." : undefined}
      >
        {(props) => (
          <input
            {...props}
            className={inputClass}
            dir="ltr"
            type={show ? "text" : "password"}
            autoComplete="new-password"
            value={confirmation}
            onChange={(event) => {
              setConfirmation(event.target.value);
              setDone(false);
            }}
          />
        )}
      </Field>

      {setPassword.isError && fieldError(setPassword.error, "password") === undefined && (
        <Alert tone="error">{errorMessage(setPassword.error)}</Alert>
      )}

      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" size="sm" onClick={() => setShow((value) => !value)}>
          {show ? "پنهان‌کردن" : "نمایش رمز"}
        </Button>
        <Button
          variant="secondary"
          size="sm"
          onClick={() => {
            const generated = generatePassword();
            setPasswordValue(generated);
            setConfirmation(generated);
            setShow(true);
            setDone(false);
          }}
        >
          تولید رمز تصادفی
        </Button>
        <Button
          loading={setPassword.isPending}
          disabled={password.length < 8 || mismatch || confirmation === ""}
          onClick={() =>
            setPassword.mutate(
              { id: customerId, password, confirmation },
              {
                onSuccess: () => {
                  setDone(true);
                  setPasswordValue("");
                  setConfirmation("");
                },
              },
            )
          }
        >
          ثبت رمز
        </Button>
      </div>
    </div>
  );
}

/* ─── سفارش‌ها ────────────────────────────────────────────────────────── */

function OrdersTab({
  customer,
  orders,
}: {
  customer: CustomerDetail;
  orders: {
    id: number;
    number: string;
    stage_label: string;
    total_rial: number;
    placed_at: string | null;
  }[];
}) {
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Info label="تعداد سفارش" value={formatNumber(customer.orders_count)} />
        <Info label="مجموع خرید" value=<Money rial={customer.total_purchase_rial} /> />
        <Info label="مانده بدهی" value=<Money rial={customer.outstanding_rial} /> />
        <Info
          label="آخرین سفارش"
          value={customer.last_order_at ? formatJalaliShort(customer.last_order_at) : "—"}
        />
      </div>

      {orders.length === 0 ? (
        <p className="text-ink-muted text-sm">هنوز سفارشی ثبت نکرده.</p>
      ) : (
        <ul className="divide-line divide-y text-sm">
          {orders.map((order) => (
            <li
              key={order.id}
              className="grid grid-cols-4 items-center gap-2 py-2 text-center"
            >
              <Link
                href={`/admin/orders?q=${encodeURIComponent(order.number)}`}
                className="text-brand hover:underline"
                dir="ltr"
                data-numeric
              >
                {order.number}
              </Link>
              <span className="text-ink-muted text-xs" data-numeric>
                {order.placed_at !== null ? formatJalaliDate(order.placed_at) : "—"}
              </span>
              <span data-numeric>
                <Money rial={order.total_rial} />
              </span>
              <span>
                <Badge>{order.stage_label}</Badge>
              </span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

/* ─── اعتبار ──────────────────────────────────────────────────────────── */

function CreditTab({
  customerId,
  customer,
}: {
  customerId: number;
  customer: CustomerDetail;
}) {
  const ledger = useCreditLedger(customerId);

  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-3">
        <Info label="مانده اعتبار" value=<Money rial={customer.credit_balance_rial} /> />
        <Info
          label="قابل استفاده"
          value={ledger.data ? <Money rial={ledger.data.balance.available_rial} /> : "—"}
        />
        <Info
          label="در انتظار فعال‌شدن"
          value={ledger.data ? <Money rial={ledger.data.balance.pending_rial} /> : "—"}
        />
      </div>

      {ledger.isError ? (
        <Alert tone="error">{errorMessage(ledger.error)}</Alert>
      ) : ledger.isLoading ? (
        <LoadingBlock />
      ) : (ledger.data?.entries ?? []).length === 0 ? (
        <p className="text-ink-muted text-sm">هنوز اعتباری کسب نکرده.</p>
      ) : (
        <div className="plain-surface overflow-x-auto rounded-xl">
          <table className="w-full text-sm">
            <thead className="bg-page-tint text-ink-muted text-xs">
              <tr>
                {["منبع", "مبلغ", "وضعیت", "فاکتور", "انقضا"].map((label) => (
                  <th key={label} className="px-3 py-2 text-center font-medium">
                    {label}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-line divide-y text-center">
              {(ledger.data?.entries ?? []).map((entry) => (
                <tr key={entry.id}>
                  <td className="px-3 py-2">{entry.source_label}</td>
                  <td
                    className={cn(
                      "px-3 py-2 font-medium",
                      entry.amount_rial < 0 && "text-red-600",
                    )}
                    data-numeric
                  >
                    <Money rial={entry.amount_rial} />
                  </td>
                  <td className="px-3 py-2">
                    <Badge
                      tone={
                        entry.status === "available"
                          ? "brand"
                          : entry.status === "expired" || entry.status === "reversed"
                            ? "danger"
                            : "neutral"
                      }
                    >
                      {entry.status_label}
                    </Badge>
                  </td>
                  <td className="text-ink-muted px-3 py-2 text-xs" dir="ltr">
                    {entry.order_number ?? "—"}
                  </td>
                  <td className="text-ink-muted px-3 py-2 text-xs" data-numeric>
                    {entry.expires_at === null
                      ? "—"
                      : formatJalaliShort(entry.expires_at)}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

/* ─── آدرس‌ها ─────────────────────────────────────────────────────────── */

function AddressesTab({ customer }: { customer: CustomerDetail }) {
  if (customer.addresses.length === 0) {
    return <p className="text-ink-muted text-sm">آدرسی ثبت نکرده است.</p>;
  }

  return (
    <ul className="space-y-2 text-sm">
      {customer.addresses.map((address) => (
        <li key={address.id} className="plain-surface rounded-xl p-3">
          <p className="font-medium">
            {address.province}، {address.city}
            {address.is_default && (
              <Badge tone="brand" className="ms-2">
                پیش‌فرض
              </Badge>
            )}
          </p>
          <p className="text-ink-muted mt-1">{address.address}</p>
        </li>
      ))}
    </ul>
  );
}

/* ─── فعالیت ──────────────────────────────────────────────────────────── */

function ActivityTab({
  items,
}: {
  items: {
    id: number;
    event: string | null;
    description: string;
    causer_name: string | null;
    created_at: string | null;
  }[];
}) {
  if (items.length === 0) {
    return <p className="text-ink-muted text-sm">فعالیتی ثبت نشده است.</p>;
  }

  return (
    <ul className="divide-line divide-y text-sm">
      {items.map((item) => (
        <li
          key={item.id}
          className="grid grid-cols-3 items-center gap-2 py-2 text-center"
        >
          <span>{EVENT_LABELS[item.event ?? ""] ?? item.event ?? item.description}</span>
          <span className="text-ink-muted text-xs">{item.causer_name ?? "سیستم"}</span>
          <span className="text-ink-muted text-xs" data-numeric>
            {item.created_at !== null ? formatJalaliDateTime(item.created_at) : "—"}
          </span>
        </li>
      ))}
    </ul>
  );
}

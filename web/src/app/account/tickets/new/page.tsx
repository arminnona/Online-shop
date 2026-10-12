"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { Field, inputClass } from "@/components/ui/field";
import { useAccountOrders } from "@/lib/api/account";
import { errorMessage, fieldError } from "@/lib/api/errors";
import { useOpenTicket } from "@/lib/api/tickets";
import { cn } from "@/lib/cn";
import { formatJalaliShort, toPersianDigits } from "@/lib/format";

/** سقف حجم عکس؛ همان ۵ مگابایتِ سرور. */
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

export default function NewTicketPage() {
  return (
    <Suspense fallback={null}>
      <NewTicketForm />
    </Suspense>
  );
}

/**
 * تیکت تازه: موضوع، متن، سفارش مرتبط (اختیاری) و یک عکس (اختیاری).
 *
 * `?order=` از صفحه سفارش می‌آید و سفارش را پیش‌انتخاب می‌کند.
 * عکس برای فیش یا کالای آسیب‌دیده است؛ بیش از یکی لازم نیست.
 */
function NewTicketForm() {
  const router = useRouter();
  const search = useSearchParams();
  const orders = useAccountOrders(1);
  const open = useOpenTicket();

  const [subject, setSubject] = useState("");
  const [body, setBody] = useState("");
  const [orderId, setOrderId] = useState(search.get("order") ?? "");
  const [image, setImage] = useState<File | null>(null);
  const [imageError, setImageError] = useState<string | null>(null);

  function pick(file: File | undefined) {
    setImageError(null);

    if (file === undefined) {
      setImage(null);
      return;
    }

    if (!file.type.startsWith("image/")) {
      setImageError("فقط عکس می‌شود فرستاد.");
      return;
    }

    if (file.size > MAX_IMAGE_BYTES) {
      setImageError("حجم عکس نباید از ۵ مگابایت بیشتر باشد.");
      return;
    }

    setImage(file);
  }

  function submit() {
    open.mutate(
      {
        subject: subject.trim(),
        body: body.trim(),
        order_id: orderId === "" ? undefined : Number(orderId),
        image: image ?? undefined,
      },
      { onSuccess: (ticket) => router.push(`/account/tickets/${ticket.id}`) },
    );
  }

  const ready = subject.trim().length >= 3 && body.trim().length >= 2;

  return (
    <form
      className="glass-card space-y-4 rounded-4xl p-5"
      onSubmit={(event) => {
        event.preventDefault();
        submit();
      }}
    >
      <Field label="موضوع" required error={fieldError(open.error, "subject")}>
        {(props) => (
          <input
            {...props}
            className={inputClass}
            value={subject}
            maxLength={150}
            placeholder="مثلاً: کالا آسیب‌دیده رسید"
            onChange={(event) => setSubject(event.target.value)}
          />
        )}
      </Field>

      <Field
        label="درباره کدام سفارش؟"
        hint="اختیاری — اگر موضوع به یک سفارش مربوط است انتخاب کنید."
        error={fieldError(open.error, "order_id")}
      >
        {(props) => (
          <select
            {...props}
            className={inputClass}
            value={orderId}
            onChange={(event) => setOrderId(event.target.value)}
          >
            <option value="">بدون سفارش</option>
            {(orders.data?.rows ?? []).map((order) => (
              <option key={order.id} value={order.id}>
                {toPersianDigits(order.number)} — {formatJalaliShort(order.placed_at)}
              </option>
            ))}
          </select>
        )}
      </Field>

      <Field label="پیام" required error={fieldError(open.error, "body")}>
        {(props) => (
          <textarea
            {...props}
            className={cn(inputClass, "min-h-32 resize-y leading-7")}
            value={body}
            maxLength={4000}
            onChange={(event) => setBody(event.target.value)}
          />
        )}
      </Field>

      <Field
        label="عکس"
        hint="اختیاری — فیش پرداخت یا عکس کالا؛ حداکثر یک عکس، تا ۵ مگابایت."
        error={imageError ?? fieldError(open.error, "image")}
      >
        {(props) => (
          <input
            {...props}
            type="file"
            accept="image/jpeg,image/png,image/webp"
            className={cn(
              inputClass,
              "file:bg-brand-tint file:text-brand file:me-3 file:rounded-lg file:border-0 file:px-3 file:py-1",
            )}
            onChange={(event) => pick(event.target.files?.[0])}
          />
        )}
      </Field>

      {open.isError && <Alert tone="error">{errorMessage(open.error)}</Alert>}

      <div className="flex flex-wrap items-center gap-3">
        <Button type="submit" loading={open.isPending} disabled={!ready}>
          ارسال تیکت
        </Button>

        <Link href="/account/tickets" className="text-ink-muted text-sm hover:underline">
          انصراف
        </Link>
      </div>
    </form>
  );
}

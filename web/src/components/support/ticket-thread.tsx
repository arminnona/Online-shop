"use client";

import { useEffect, useRef, useState } from "react";

import { Alert } from "@/components/ui/alert";
import { Button } from "@/components/ui/button";
import { inputClass } from "@/components/ui/field";
import { errorMessage } from "@/lib/api/errors";
import { ticketAttachmentSrc, type TicketMessage } from "@/lib/api/tickets";
import { cn } from "@/lib/cn";
import { formatJalaliDateTime } from "@/lib/format";

/** سقف حجم عکس؛ همان ۵ مگابایتِ سرور. */
const MAX_IMAGE_BYTES = 5 * 1024 * 1024;

/**
 * گفت‌وگوی یک تیکت و فرم پاسخ — مشترک بین پنل مشتری و پنل ادمین.
 *
 * `viewer` تعیین می‌کند کدام طرف «من» است: پیام خودِ بیننده کنار
 * راست و برند، پیام طرف مقابل کنار چپ و خنثی. در پنل ادمین، پیامی که
 * از بات تلگرام آمده برچسب می‌خورد.
 *
 * **بیش از یک عکس نیست** (سرور هم یکی می‌پذیرد): فیش یا عکس کالای خراب.
 */
export function TicketThread({
  messages,
  viewer,
  closed,
  onSend,
  sending,
  error,
  closedNote,
}: {
  messages: TicketMessage[];
  viewer: "customer" | "staff";
  closed: boolean;
  onSend: (input: { body: string; image?: File }) => Promise<unknown>;
  sending: boolean;
  error?: unknown;
  /** متن بالای فرم وقتی تیکت بسته است. */
  closedNote?: string;
}) {
  const [body, setBody] = useState("");
  const [image, setImage] = useState<File | null>(null);
  const [imageError, setImageError] = useState<string | null>(null);
  const fileInput = useRef<HTMLInputElement>(null);
  const bottom = useRef<HTMLDivElement>(null);

  // پیام تازه که می‌آید، ته گفت‌وگو دیده شود.
  useEffect(() => {
    bottom.current?.scrollIntoView({ block: "nearest" });
  }, [messages.length]);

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

  async function submit() {
    if (body.trim() === "") return;

    try {
      await onSend({ body: body.trim(), image: image ?? undefined });
      setBody("");
      setImage(null);

      if (fileInput.current) fileInput.current.value = "";
    } catch {
      // خطا از `error` نشان داده می‌شود؛ متن نوشته‌شده بماند تا از دست نرود.
    }
  }

  return (
    <div className="space-y-4">
      <ol className="space-y-3" aria-label="گفت‌وگو">
        {messages.map((message) => {
          const mine = message.author === viewer;

          return (
            <li
              key={message.id}
              className={cn("flex", mine ? "justify-start" : "justify-end")}
            >
              <div
                className={cn(
                  "max-w-[85%] space-y-1.5 rounded-3xl px-4 py-3 text-sm leading-7 sm:max-w-[75%]",
                  mine ? "bg-brand-tint" : "bg-page-tint",
                )}
              >
                <div className="text-ink-muted flex flex-wrap items-center gap-x-2 text-xs">
                  <span className="text-ink font-medium">
                    {message.author === "customer"
                      ? "مشتری"
                      : (message.author_name ?? "پشتیبانی")}
                  </span>
                  <span data-numeric>
                    {message.created_at !== null
                      ? formatJalaliDateTime(message.created_at)
                      : ""}
                  </span>
                  {viewer === "staff" && message.via === "telegram" && (
                    <span>(از تلگرام)</span>
                  )}
                </div>

                <p className="whitespace-pre-line">{message.body}</p>

                {message.attachment_url !== null && (
                  <a
                    href={ticketAttachmentSrc(message.attachment_url)}
                    target="_blank"
                    rel="noreferrer"
                    className="block w-fit"
                  >
                    {/* eslint-disable-next-line @next/next/no-img-element -- آدرس احراز‌شده؛ بهینه‌ساز Next کوکی را نمی‌فرستد */}
                    <img
                      src={ticketAttachmentSrc(
                        message.attachment_thumb_url ?? message.attachment_url,
                      )}
                      alt="عکس پیوست"
                      className="border-line max-h-56 rounded-2xl border object-cover"
                      loading="lazy"
                    />
                  </a>
                )}
              </div>
            </li>
          );
        })}
        <div ref={bottom} />
      </ol>

      {closed ? (
        <Alert tone="info">{closedNote ?? "این تیکت بسته است."}</Alert>
      ) : (
        <form
          className="glass-card space-y-3 rounded-3xl p-4"
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          <textarea
            className={cn(inputClass, "min-h-24 resize-y leading-7")}
            placeholder={
              viewer === "customer" ? "پیام خود را بنویسید…" : "پاسخ را بنویسید…"
            }
            value={body}
            maxLength={4000}
            onChange={(event) => setBody(event.target.value)}
            aria-label="متن پیام"
          />

          <div className="flex flex-wrap items-center gap-3">
            <input
              ref={fileInput}
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="sr-only"
              id="ticket-image"
              onChange={(event) => pick(event.target.files?.[0])}
            />

            <label
              htmlFor="ticket-image"
              className="border-line bg-surface hover:bg-page-tint inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl border px-4 text-sm transition"
            >
              📎 {image === null ? "افزودن عکس" : "تغییر عکس"}
            </label>

            {image !== null && (
              <span className="text-ink-muted flex items-center gap-2 text-xs">
                <span className="max-w-40 truncate" dir="ltr">
                  {image.name}
                </span>
                <button
                  type="button"
                  className="text-red-700 underline"
                  onClick={() => {
                    setImage(null);

                    if (fileInput.current) fileInput.current.value = "";
                  }}
                >
                  حذف
                </button>
              </span>
            )}

            <Button
              type="submit"
              className="ms-auto"
              loading={sending}
              disabled={body.trim() === ""}
            >
              ارسال
            </Button>
          </div>

          {imageError !== null && <p className="text-xs text-red-700">{imageError}</p>}
          {error !== undefined && error !== null && (
            <Alert tone="error">{errorMessage(error)}</Alert>
          )}
        </form>
      )}
    </div>
  );
}

/**
 * تیکت پشتیبانی — پنل مشتری و پنل ادمین.
 *
 * هر دو یک شکل پاسخ دارند (`TicketPresenter` در سرور)؛ فقط مسیر فرق
 * می‌کند. عکس ضمیمه با آدرس احراز‌شده می‌آید (`attachment_url`) و همان
 * کوکی نشست آن را باز می‌کند، پس یک `<img src>` ساده کافی است.
 *
 * @see api/app/Http/Controllers/Api/V1/Account/TicketController.php
 * @see api/app/Http/Controllers/Api/V1/Admin/TicketController.php
 */

import { useMutation, useQuery, useQueryClient } from "@tanstack/react-query";

import { api, apiUrl, type ApiMeta } from "@/lib/api/client";

export type TicketStatus = "awaiting_staff" | "awaiting_customer" | "closed";

export interface TicketRow {
  id: number;
  subject: string;
  status: TicketStatus;
  status_label: string;
  /** از دید بیننده: مشتری «پاسخ تازه»، ادمین «پیام تازه». */
  unread: boolean;
  order_id: number | null;
  order_number: string | null;
  /** فقط در پنل ادمین. */
  customer_name: string | null;
  last_message_at: string | null;
  created_at: string | null;
}

export interface TicketMessage {
  id: number;
  author: "customer" | "staff";
  /** نام کارمند فقط برای ادمین؛ مشتری «پشتیبانی» می‌بیند. */
  author_name: string | null;
  body: string;
  /** پنل ادمین: `telegram` یعنی از بات پاسخ داده شده. */
  via: "site" | "telegram";
  attachment_url: string | null;
  attachment_thumb_url: string | null;
  created_at: string | null;
}

export interface TicketDetail extends TicketRow {
  messages: TicketMessage[];
}

/** آدرس کامل ضمیمه، برای `<img>` و لینک بازکردن. */
export function ticketAttachmentSrc(url: string): string {
  return apiUrl(url.replace(/^\/api\/v1/, ""));
}

/* ─── مشتری ──────────────────────────────────────────────────────── */

const accountKey = ["account", "tickets"] as const;

export function useAccountTickets(page = 1) {
  return useQuery({
    queryKey: [...accountKey, "list", page],
    // پاسخ تازه پشتیبانی بدون بارگذاری دوباره دیده شود.
    refetchInterval: 60_000,
    queryFn: async () => {
      const result = await api.get<TicketRow[]>("/account/tickets", { query: { page } });

      return { rows: result.data, meta: result.meta ?? ({} as ApiMeta) };
    },
  });
}

export function useAccountTicket(id: number) {
  const queryClient = useQueryClient();

  return useQuery({
    queryKey: [...accountKey, "one", id],
    refetchInterval: 20_000,
    queryFn: async () => {
      const ticket = (await api.get<{ ticket: TicketDetail }>(`/account/tickets/${id}`))
        .data.ticket;

      // باز کردن تیکت، «پاسخ تازه» را خوانده می‌کند؛ فهرست باید بداند.
      void queryClient.invalidateQueries({ queryKey: [...accountKey, "list"] });

      return ticket;
    },
  });
}

export interface OpenTicketInput {
  subject: string;
  body: string;
  order_id?: number;
  image?: File;
}

function formData(input: Record<string, string | number | File | undefined>): FormData {
  const body = new FormData();

  for (const [key, value] of Object.entries(input)) {
    if (value === undefined || value === "") continue;
    body.append(key, typeof value === "number" ? String(value) : value);
  }

  return body;
}

export function useOpenTicket() {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: OpenTicketInput) =>
      (
        await api.post<{ ticket: { id: number } }>(
          "/account/tickets",
          formData({ ...input }),
        )
      ).data.ticket,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: accountKey });
    },
  });
}

export function useReplyTicket(id: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { body: string; image?: File }) =>
      (await api.post(`/account/tickets/${id}/messages`, formData({ ...input }))).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: accountKey });
    },
  });
}

export function useCloseTicket(id: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => (await api.post(`/account/tickets/${id}/close`)).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: accountKey });
    },
  });
}

/* ─── ادمین ──────────────────────────────────────────────────────── */

const adminKey = ["admin", "tickets"] as const;

export interface AdminTicketsMeta extends ApiMeta {
  statuses?: { value: TicketStatus; label: string }[];
  awaiting_staff_count?: number;
}

export function useAdminTickets(status: TicketStatus | "all", search: string, page = 1) {
  return useQuery({
    queryKey: [...adminKey, "list", status, search, page],
    refetchInterval: 30_000,
    queryFn: async () => {
      const result = await api.get<TicketRow[]>("/admin/tickets", {
        query: { status, search, page },
      });

      return { rows: result.data, meta: (result.meta ?? {}) as AdminTicketsMeta };
    },
  });
}

export interface TicketSummary {
  /** تیکت‌هایی که پیام خوانده‌نشده دارند. */
  unread: number;
  /** تیکت‌های منتظر پاسخ ما، خوانده یا نخوانده. */
  awaiting_staff: number;
}

/** شمارنده ایکون بالای پنل؛ سبک و هر ۲۰ ثانیه تازه می‌شود. */
export function useAdminTicketSummary() {
  return useQuery({
    queryKey: [...adminKey, "summary"],
    refetchInterval: 20_000,
    refetchIntervalInBackground: true,
    queryFn: async () => (await api.get<TicketSummary>("/admin/tickets/summary")).data,
  });
}

export function useAdminTicket(id: number | null) {
  const queryClient = useQueryClient();

  return useQuery({
    queryKey: [...adminKey, "one", id],
    enabled: id !== null,
    refetchInterval: 20_000,
    queryFn: async () => {
      const ticket = (await api.get<{ ticket: TicketDetail }>(`/admin/tickets/${id}`))
        .data.ticket;

      void queryClient.invalidateQueries({ queryKey: [...adminKey, "list"] });

      return ticket;
    },
  });
}

export function useAdminReplyTicket(id: number) {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async (input: { body: string; image?: File }) =>
      (await api.post(`/admin/tickets/${id}/messages`, formData({ ...input }))).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: adminKey });
    },
  });
}

export function useAdminTicketAction(id: number, action: "close" | "reopen") {
  const queryClient = useQueryClient();

  return useMutation({
    mutationFn: async () => (await api.post(`/admin/tickets/${id}/${action}`)).data,

    onSuccess: () => {
      void queryClient.invalidateQueries({ queryKey: adminKey });
    },
  });
}

import type { Metadata } from "next";

import { api } from "@/lib/api/client";
import { errorMessage } from "@/lib/api/errors";
import { formatJalaliDateTime } from "@/lib/format";

export const metadata: Metadata = {
  title: "وضعیت سرویس",
};

// این صفحه باید همیشه وضعیت لحظه‌ای را نشان دهد، پس کش نمی‌شود.
export const dynamic = "force-dynamic";

/**
 * پاسخ بی‌نام فقط `status` دارد؛ جزئیات (نسخه، محیط، تک‌تک سرویس‌ها) را API
 * فقط به کارمند واردشده می‌دهد، و رندر سمت سرور کوکی کاربر را نمی‌فرستد.
 */
interface HealthData {
  status: "ok" | "degraded";
  app?: string;
  environment?: string;
  version?: string;
  time?: string;
  checks?: Record<string, { ok: boolean; latency_ms: number; error?: string }>;
}

const CHECK_LABELS: Record<string, string> = {
  database: "دیتابیس (PostgreSQL)",
  redis: "کش و صف (Redis)",
};

export default async function HealthPage() {
  let health: HealthData | null = null;
  let failure: string | null = null;

  try {
    const result = await api.get<HealthData>("/health", { cache: "no-store" });
    health = result.data;
  } catch (error) {
    failure = errorMessage(error);
  }

  return (
    <main className="mx-auto flex w-full max-w-2xl flex-1 flex-col justify-center px-4 py-16">
      <div className="glass rounded-3xl p-6 shadow-lg sm:p-10">
        <h1 className="text-brand text-2xl font-bold">وضعیت سرویس</h1>

        {failure !== null ? (
          <p className="mt-4 rounded-2xl bg-red-50 p-4 text-sm leading-7 text-red-800 dark:bg-red-950/40 dark:text-red-200">
            بک‌اند در دسترس نیست: {failure}
          </p>
        ) : health === null ? null : (
          <>
            <p
              className={
                health.status === "ok"
                  ? "mt-4 text-sm font-medium text-emerald-700 dark:text-emerald-300"
                  : "mt-4 text-sm font-medium text-red-700 dark:text-red-300"
              }
            >
              {health.status === "ok"
                ? "همه سرویس‌ها سالم‌اند."
                : "یکی از سرویس‌ها مشکل دارد."}
            </p>

            {health.app !== undefined && (
              <p className="text-ink-muted mt-2 text-sm">
                {health.app} — نسخه {health.version} — محیط {health.environment}
              </p>
            )}

            {health.checks !== undefined && (
              <dl className="divide-line mt-6 divide-y">
                {Object.entries(health.checks).map(([name, check]) => (
                  <div
                    key={name}
                    className="flex items-center justify-between gap-4 py-3"
                  >
                    <dt className="text-sm">{CHECK_LABELS[name] ?? name}</dt>
                    <dd className="flex items-center gap-3 text-sm">
                      <span data-numeric className="text-ink-muted">
                        {check.latency_ms} ms
                      </span>
                      <span
                        className={
                          check.ok
                            ? "rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-medium text-emerald-800 dark:bg-emerald-950/50 dark:text-emerald-200"
                            : "rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800 dark:bg-red-950/50 dark:text-red-200"
                        }
                      >
                        {check.ok ? "سالم" : "خطا"}
                      </span>
                    </dd>
                  </div>
                ))}
              </dl>
            )}

            {health.time !== undefined && (
              <p className="border-line text-ink-muted mt-6 border-t pt-4 text-xs">
                آخرین بررسی: {formatJalaliDateTime(health.time)}
              </p>
            )}
          </>
        )}
      </div>
    </main>
  );
}

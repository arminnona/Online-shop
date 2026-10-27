import type { NextRequest } from "next/server";
import puppeteer from "puppeteer-core";

/**
 * PDF «لیست کالا»: **چاپِ خودِ صفحه** با Chromium سرور، نه یک قالب جدا.
 *
 * Chromium صفحهٔ `/print/price-list` را با همان فیلترها و **کوکی خود مشتری** باز
 * می‌کند (پس قیمت گروه خودش را می‌بیند)، تا نشانهٔ `data-print-ready` صبر می‌کند و
 * از آن PDF می‌گیرد. چون جدول همان کامپوننت صفحه است، PDF دقیقاً همان شکل است.
 *
 * Chromium صفحه را از **همان آدرسی که مشتری دارد** باز می‌کند تا کوکی و
 * Sanctum درست کار کنند، ولی اتصال با `--host-resolver-rules` به Caddy داخل
 * شبکهٔ داکر می‌رود؛ پس هیچ درخواستی به بیرون نمی‌رود و میزبان دیگری هم در
 * دسترس نیست. آدرس Caddy با `PRINT_PROXY_HOST` عوض می‌شود.
 */
export const dynamic = "force-dynamic";

const CHROMIUM = process.env.CHROMIUM_PATH ?? "/usr/bin/chromium-browser";
const PROXY_HOST = process.env.PRINT_PROXY_HOST ?? "caddy";

export async function GET(request: NextRequest): Promise<Response> {
  const host =
    request.headers.get("x-forwarded-host") ?? request.headers.get("host") ?? "localhost";
  const proto = request.headers.get("x-forwarded-proto") ?? "http";
  const origin = `${proto}://${host}`;
  const { hostname, port } = new URL(origin);
  const internalPort = proto === "https" ? 443 : 80;
  const target = `${origin}/print/price-list?${request.nextUrl.searchParams.toString()}`;

  const browser = await puppeteer.launch({
    executablePath: CHROMIUM,
    args: [
      "--no-sandbox",
      "--disable-dev-shm-usage",
      `--host-resolver-rules=MAP ${hostname}${port ? `:${port}` : ""} ${PROXY_HOST}:${internalPort}`,
    ],
  });

  try {
    const page = await browser.newPage();

    const cookies = request.cookies
      .getAll()
      .map(({ name, value }) => ({ name, value, domain: hostname, path: "/" }));
    if (cookies.length > 0) await browser.setCookie(...cookies);

    await page.goto(target, { waitUntil: "networkidle0", timeout: 30_000 });
    await page.waitForSelector("[data-print-ready]", { timeout: 30_000 });
    // عکس‌های lazy پیش از چاپ.
    await page.evaluate(async () => {
      const images = Array.from(document.images);
      images.forEach((image) => (image.loading = "eager"));
      await Promise.all(
        images.map((image) =>
          image.complete
            ? null
            : new Promise((done) => {
                image.addEventListener("load", done, { once: true });
                image.addEventListener("error", done, { once: true });
              }),
        ),
      );
    });

    const pdf = await page.pdf({
      format: "A4",
      printBackground: true,
      margin: { top: "10mm", bottom: "12mm", left: "8mm", right: "8mm" },
    });

    const today = new Date().toISOString().slice(0, 10).replaceAll("-", "");

    return new Response(Buffer.from(pdf), {
      headers: {
        "Content-Type": "application/pdf",
        "Content-Disposition": `inline; filename="price-list-${today}.pdf"`,
        "Cache-Control": "no-store",
      },
    });
  } finally {
    await browser.close();
  }
}

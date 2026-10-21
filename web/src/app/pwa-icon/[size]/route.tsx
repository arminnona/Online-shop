import { ImageResponse } from "next/og";

import { shade, shopColor } from "@/lib/shop-color";

/**
 * نماد PWA: صلیب پزشکی سفید روی زمینهٔ رنگ تم فروشگاه (از تنظیمات).
 *
 * عمداً بدون نوشته است: ImageResponse برای حروف فارسی قلم و شکل‌دهی راست‌به‌چپ
 * نمی‌فهمد، و نماد هندسی همه‌جا درست درمی‌آید. `size` فقط ۱۸۰ (آیفون)، ۱۹۲ یا ۵۱۲.
 * حاشیهٔ امن (۲۰٪) برای نمادهای «maskable» که لبه‌هایشان بریده می‌شود.
 */
const ALLOWED = new Set([180, 192, 512]);

export async function GET(
  _request: Request,
  { params }: { params: Promise<{ size: string }> },
): Promise<Response> {
  const size = Number((await params).size);

  if (!ALLOWED.has(size)) {
    return new Response("not found", { status: 404 });
  }

  const color = await shopColor();
  const arm = Math.round(size * 0.16);
  const length = Math.round(size * 0.46);

  return new ImageResponse(
    <div
      style={{
        width: "100%",
        height: "100%",
        display: "flex",
        alignItems: "center",
        justifyContent: "center",
        background: `linear-gradient(135deg, ${shade(color, 0.22)} 0%, ${color} 55%, ${shade(color, -0.25)} 100%)`,
      }}
    >
      <div
        style={{ position: "relative", display: "flex", width: length, height: length }}
      >
        <div
          style={{
            position: "absolute",
            left: (length - arm) / 2,
            top: 0,
            width: arm,
            height: length,
            borderRadius: arm / 3,
            background: "#ffffff",
          }}
        />
        <div
          style={{
            position: "absolute",
            top: (length - arm) / 2,
            left: 0,
            width: length,
            height: arm,
            borderRadius: arm / 3,
            background: "#ffffff",
          }}
        />
      </div>
    </div>,
    {
      width: size,
      height: size,
      // پیش‌فرض ImageResponse کش یک‌ساله است؛ رنگ تم ممکن است عوض شود.
      headers: { "Cache-Control": "public, max-age=3600" },
    },
  );
}

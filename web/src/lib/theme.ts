/**
 * مولد پالت تم: از یک رنگ پایه همه توکن‌های لازم را می‌سازد.
 *
 * خروجی یک نقشهٔ `نام متغیر CSS → مقدار` است. هر توکنی که به حالت
 * روشن/تاریک بستگی دارد دو متغیر می‌گیرد (`--at-x` و `--at-x-d`) و
 * `globals.css` با `var(--at-x, پیش‌فرض)` یکی را برمی‌دارد. وقتی رنگی
 * تنظیم نشده باشد هیچ متغیری نوشته نمی‌شود و ظاهر همان پیش‌فرض است.
 */

export const DEFAULT_ADMIN_COLOR = "#2f7f93";
export const DEFAULT_SHOP_COLOR = "#0b1f3a";

export const THEME_CACHE_KEY = "theme.cache.v1";
export const HEX_RE = /^#[0-9A-Fa-f]{6}$/;

export type ThemeVars = Record<string, string>;

export interface Preset {
  name: string;
  color: string;
}

export const ADMIN_PRESETS: Preset[] = [
  { name: "رنگ پیش‌فرض", color: "#44656f" },
  { name: "فیروزه‌ای", color: "#2f7f93" },
  { name: "آبی نفتی", color: "#2c5f8a" },
  { name: "سبز جنگلی", color: "#2f7d5b" },
  { name: "بنفش انگوری", color: "#7a4a8f" },
];

export const SHOP_PRESETS: Preset[] = [
  { name: "سرمه‌ای (پیش‌فرض)", color: "#0b1f3a" },
  { name: "زمردی", color: "#0f766e" },
  { name: "نارنجی خاکی", color: "#b4532a" },
  { name: "آبی سلطنتی", color: "#1d4ed8" },
];

/* ─── رنگ ─────────────────────────────────────────────────────────── */

function clamp(v: number, lo: number, hi: number): number {
  return Math.min(hi, Math.max(lo, v));
}

export function hexToHsl(hex: string): [number, number, number] {
  const n = parseInt(hex.slice(1), 16);
  const r = ((n >> 16) & 255) / 255;
  const g = ((n >> 8) & 255) / 255;
  const b = (n & 255) / 255;
  const max = Math.max(r, g, b);
  const min = Math.min(r, g, b);
  const l = (max + min) / 2;
  const d = max - min;
  if (d === 0) return [0, 0, l];
  const s = d / (1 - Math.abs(2 * l - 1));
  let h: number;
  if (max === r) h = ((g - b) / d) % 6;
  else if (max === g) h = (b - r) / d + 2;
  else h = (r - g) / d + 4;
  return [(h * 60 + 360) % 360, s, l];
}

export function hslToHex(h: number, s: number, l: number): string {
  const hh = ((h % 360) + 360) % 360;
  const ss = clamp(s, 0, 1);
  const ll = clamp(l, 0, 1);
  const c = (1 - Math.abs(2 * ll - 1)) * ss;
  const x = c * (1 - Math.abs(((hh / 60) % 2) - 1));
  const m = ll - c / 2;
  const [r, g, b] =
    hh < 60
      ? [c, x, 0]
      : hh < 120
        ? [x, c, 0]
        : hh < 180
          ? [0, c, x]
          : hh < 240
            ? [0, x, c]
            : hh < 300
              ? [x, 0, c]
              : [c, 0, x];
  const to = (v: number) =>
    Math.round((v + m) * 255)
      .toString(16)
      .padStart(2, "0");
  return `#${to(r)}${to(g)}${to(b)}`;
}

export function luminance(hex: string): number {
  const n = parseInt(hex.slice(1), 16);
  const ch = [(n >> 16) & 255, (n >> 8) & 255, n & 255].map((v) => {
    const c = v / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
}

export function contrast(a: string, b: string): number {
  const [hi, lo] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (hi + 0.05) / (lo + 0.05);
}

/** آمیزهٔ دو رنگ در sRGB؛ `weight` سهم رنگ اول است (۰ تا ۱). */
export function mixHex(a: string, b: string, weight: number): string {
  const na = parseInt(a.slice(1), 16);
  const nb = parseInt(b.slice(1), 16);
  const channel = (shift: number) => {
    const value = ((na >> shift) & 255) * weight + ((nb >> shift) & 255) * (1 - weight);
    return Math.round(value).toString(16).padStart(2, "0");
  };
  return `#${channel(16)}${channel(8)}${channel(0)}`;
}

/** همان رنگ با شفافیت؛ `#rrggbbaa`. */
function withAlpha(hex: string, alpha: number): string {
  return `${hex}${Math.round(alpha * 255)
    .toString(16)
    .padStart(2, "0")}`;
}

/** سفید یا مشکیِ تیره، هرکدام که روی رنگ خواناتر است. */
export function onColor(hex: string): string {
  return contrast(hex, "#ffffff") >= contrast(hex, "#10242b") ? "#ffffff" : "#10242b";
}

/** رنگ را تیره می‌کند تا متن سفید رویش حداقل ۴٫۵ کنتراست داشته باشد. */
export function darkenForWhite(hex: string): string {
  const [h, s, l0] = hexToHsl(hex);
  let l = l0;
  let out = hex;
  while (contrast(out, "#ffffff") < 4.5 && l > 0.08) {
    l -= 0.02;
    out = hslToHex(h, s, l);
  }
  return out;
}

export function normalizeHex(value: string | null | undefined): string | null {
  if (typeof value !== "string") return null;
  const v = value.trim();
  return HEX_RE.test(v) ? v.toLowerCase() : null;
}

/* ─── پالت ادمین ──────────────────────────────────────────────────── */

export function adminPalette(base: string): ThemeVars {
  const [h, s0, l0] = hexToHsl(base);
  // خاکستری هم باید کمی رنگ بگیرد، نه پوستهٔ مرده.
  const s = clamp(s0, 0.3, 0.7);
  const accent = hslToHex(h, s, clamp(l0, 0.4, 0.55));

  return {
    "--at-from": hslToHex(h, clamp(s * 1.15, 0.3, 0.75), 0.33),
    "--at-shell": hslToHex(h, clamp(s * 1.05, 0.3, 0.7), 0.21),
    "--at-to": hslToHex(h, clamp(s * 1.05, 0.3, 0.7), 0.13),
    "--at-rail": hslToHex(h, clamp(s, 0.3, 0.65), 0.19),
    "--at-from-d": hslToHex(h, s * 0.9, 0.16),
    "--at-shell-d": hslToHex(h, s * 0.9, 0.1),
    "--at-to-d": hslToHex(h, s * 0.9, 0.06),
    "--at-rail-d": hslToHex(h, s * 0.9, 0.12),

    "--at-canvas": hslToHex(h, 0.3, 0.975),
    "--at-canvas-2": hslToHex(h, 0.3, 0.925),
    // زمینه‌ی کارت‌ها: تقریباً سفید با ته‌رنگ بسیار کم از رنگ تم (در هر رنگی).
    "--at-card": hslToHex(h, 0.28, 0.985),
    "--at-line": hslToHex(h, 0.25, 0.88),
    "--at-ink": hslToHex(h, 0.4, 0.15),
    "--at-ink-muted": hslToHex(h, 0.2, 0.45),
    "--at-canvas-d": hslToHex(h, 0.35, 0.13),
    "--at-canvas-2-d": hslToHex(h, 0.35, 0.18),
    "--at-line-d": hslToHex(h, 0.3, 0.23),
    "--at-ink-d": hslToHex(h, 0.2, 0.92),
    "--at-ink-muted-d": hslToHex(h, 0.2, 0.65),

    "--at-teal": accent,
    "--at-bright": hslToHex(h, clamp(s + 0.1, 0.4, 0.85), 0.62),
    "--at-hero-mid": hslToHex(h, clamp(s * 0.6, 0.25, 0.5), 0.56),
    "--at-hero-ink": onColor(accent),
    "--at-btn-from": darkenForWhite(hslToHex(h, clamp(s + 0.05, 0.4, 0.75), 0.4)),
    "--at-btn-to": darkenForWhite(hslToHex(h + 14, clamp(s, 0.4, 0.7), 0.3)),
  };
}

/* ─── پالت فروشگاه ────────────────────────────────────────────────── */

export function shopPalette(base: string): ThemeVars {
  const [h, s] = hexToHsl(base);
  // متن سفید روی `bg-brand` در همه‌جا هست، پس خود برند باید تیره بماند.
  const brand = darkenForWhite(base);
  const bl = hexToHsl(brand)[2];

  const soft = hslToHex(h, clamp(s, 0.25, 0.85), clamp(bl + 0.14, 0.3, 0.5));
  const deep = hslToHex(h, clamp(s, 0.2, 0.8), clamp(bl * 0.55, 0.06, 0.2));

  return {
    "--st-brand": brand,
    "--st-soft": soft,
    // تیره‌تر از برند، برای گرادیان پابرگ و نوار بالای هدر.
    "--st-deep": deep,
    // متن روی برند (خود برند را تیره نگه می‌داریم، پس معمولاً سفید).
    "--st-on": onColor(brand),

    /*
     | رنگ‌های مشتق‌شده، از پیش حساب‌شده.
     |
     | `globals.css` همین‌ها را با `color-mix` هم می‌سازد، ولی Safari 16
     | (آیفون‌هایی که به iOS 17 نمی‌رسند، مثل آیفون X) `color-mix`ی را که
     | داخل یک متغیر CSS به متغیر دیگری اشاره کند، نمی‌فهمد و کل
     | پس‌زمینه را دور می‌اندازد — هدر و دکمه‌های برندی سفید می‌شدند.
     | هگز ساده همه‌جا کار می‌کند؛ `color-mix` فقط پشتوانه است.
     */
    "--st-tint": mixHex(brand, "#ffffff", 0.07),
    "--st-tint-2": mixHex(brand, "#ffffff", 0.14),
    "--st-line": mixHex(brand, "#d7deec", 0.16),
    "--st-ring": withAlpha(brand, 0.32),
    "--st-glow": withAlpha(brand, 0.45),
    "--st-wash-glow": withAlpha(soft, 0.45),
    "--st-wash-end": mixHex(brand, deep, 0.88),
  };
}

/* ─── اعمال ───────────────────────────────────────────────────────── */

export interface ThemeCache {
  shop: ThemeVars;
  admin: ThemeVars;
}

export function buildThemeCache(shop: string | null, admin: string | null): ThemeCache {
  const sh = normalizeHex(shop);
  const ad = normalizeHex(admin);
  return {
    // فروشگاه **همیشه** پالت می‌گیرد، حتی با رنگ پیش‌فرض: رنگ‌های
    // مشتق‌شدهٔ هگز (بالا) جایگزین `color-mix` روی Safari 16 هستند.
    shop: shopPalette(sh ?? DEFAULT_SHOP_COLOR),
    admin: ad !== null && ad !== DEFAULT_ADMIN_COLOR ? adminPalette(ad) : {},
  };
}

/** همهٔ کلیدهای ممکن، برای پاک‌سازی متغیرهای کهنه. */
const ALL_KEYS = [
  ...Object.keys(shopPalette("#336699")),
  ...Object.keys(adminPalette("#336699")),
];

/** متغیرها را روی <html> می‌نویسد و آنچه دیگر لازم نیست پاک می‌شود. */
export function applyTheme(cache: ThemeCache, includeAdmin: boolean): void {
  const root = document.documentElement;
  // پنل ادمین پالت خودش را دارد و رنگ فروشگاه واردش نمی‌شود (و برعکس).
  const wanted: ThemeVars = includeAdmin ? cache.admin : cache.shop;

  for (const key of ALL_KEYS) {
    if (key in wanted) root.style.setProperty(key, wanted[key]);
    else root.style.removeProperty(key);
  }
}

export function readThemeCache(): ThemeCache | null {
  try {
    const raw = localStorage.getItem(THEME_CACHE_KEY);
    return raw === null ? null : (JSON.parse(raw) as ThemeCache);
  } catch {
    return null;
  }
}

export function writeThemeCache(cache: ThemeCache): void {
  try {
    localStorage.setItem(THEME_CACHE_KEY, JSON.stringify(cache));
  } catch {
    // حالت خصوصی یا حافظهٔ بسته: فقط کش از دست می‌رود.
  }
}

/**
 * فروشگاه همیشه روشن است و حالت تاریکِ سیستم را دنبال نمی‌کند.
 *
 * پالت تاریک فروشگاه یک سرمه‌ای ثابت است که از رنگ برند نمی‌آید؛ روی
 * گوشی‌ای که حالت تاریک دارد (آیفون، شب‌ها خودکار)، رنگ تمی که ادمین
 * انتخاب کرده عملاً از صفحه می‌رفت و مشتری سایت دیگری می‌دید. پنل ادمین
 * همچنان از سیستم پیروی می‌کند.
 */
export function applyColorScheme(inAdmin: boolean): void {
  const root = document.documentElement;

  if (inAdmin) delete root.dataset.theme;
  else root.dataset.theme = "light";
}

/** اسکریپت ضدپرش: کش را بدون ریاضی روی <html> می‌نویسد. */
export const THEME_BOOT_SCRIPT =
  '(function(){try{var r=document.documentElement,a=location.pathname.indexOf("/admin")===0;if(!a)r.setAttribute("data-theme","light");var c=JSON.parse(localStorage.getItem("' +
  THEME_CACHE_KEY +
  '")||"null");if(!c)return;var o=(a?c.admin:c.shop)||{},k;for(k in o)r.style.setProperty(k,o[k]);}catch(e){}})();';

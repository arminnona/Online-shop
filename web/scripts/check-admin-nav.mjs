/**
 * نگهبان منوی پنل ادمین.
 *
 * منو یک پرچم دستی `ready` دارد که تعیین می‌کند یک بخش لینک بشود یا
 * «به‌زودی» خاکستری بماند. این پرچم با ساخته شدن صفحه خودکار عوض
 * نمی‌شود، و همین یک بار باعث شد «قیمت‌ها و سقف‌ها» و «تنظیمات» که
 * کامل ساخته شده بودند، در منو غیرفعال بمانند و از دسترس بیرون.
 *
 * این اسکریپت همان را می‌سنجد و در دو جهت:
 *
 *   ۱. صفحه‌ای که در `src/app/admin/` وجود دارد ولی در منو `ready`
 *      نیست — کاری که ساخته شده و کسی نمی‌تواند به آن برسد.
 *   ۲. قلمی که در منو `ready` است ولی صفحه‌ای ندارد — لینکی که به
 *      ۴۰۴ می‌رود.
 *
 * عمداً متن فایل را می‌خواند و آن را import نمی‌کند: منو یک کامپوننت
 * React با وابستگی به Next است و بالا آوردنش در یک اسکریپت ساده،
 * نصف فریم‌ورک را لازم دارد.
 */

import { readdirSync, readFileSync, statSync } from "node:fs";
import { join } from "node:path";

const SHELL = "src/components/admin/admin-shell.tsx";
const PAGES = "src/app/admin";

const source = readFileSync(SHELL, "utf8");

/*
 | هر قلم منو یک بلوک `{ ... }` است که با `href:` شروع می‌شود. به‌جای
 | تحلیل نحوی، از خود `href` تا `href` بعدی را یک قلم می‌گیریم و
 | می‌بینیم `ready: true` در آن بازه هست یا نه.
 */
const items = [];
const hrefPattern = /href:\s*"(\/admin\/[^"]+)"/g;
const marks = [...source.matchAll(hrefPattern)];

for (let index = 0; index < marks.length; index += 1) {
  const from = marks[index].index ?? 0;
  const to =
    index + 1 < marks.length ? (marks[index + 1].index ?? source.length) : source.length;

  items.push({
    href: marks[index][1],
    ready: /ready:\s*true/.test(source.slice(from, to)),
  });
}

const built = new Set(
  readdirSync(PAGES)
    .filter((name) => {
      const path = join(PAGES, name);
      if (!statSync(path).isDirectory()) return false;

      return readdirSync(path).some((file) => file.startsWith("page."));
    })
    .map((name) => `/admin/${name}`),
);

const problems = [];

for (const item of items) {
  if (built.has(item.href) && !item.ready) {
    problems.push(`${item.href} — صفحه ساخته شده ولی در منو «به‌زودی» است.`);
  }

  if (!built.has(item.href) && item.ready) {
    problems.push(`${item.href} — در منو فعال است ولی صفحه‌ای ندارد.`);
  }
}

if (problems.length > 0) {
  console.error("منوی پنل ادمین با صفحه‌های موجود نمی‌خواند:\n");
  for (const problem of problems) console.error(`  • ${problem}`);
  console.error(`\nپرچم ready را در ${SHELL} درست کنید.`);
  process.exit(1);
}

console.log(`منوی ادمین با ${built.size} صفحه ساخته‌شده جور است.`);

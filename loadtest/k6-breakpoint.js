// تست نقطهٔ شکست: کاربر همزمان را بی‌وقفه بالا می‌برد تا سایت کند شود.
//
//   .\loadtest\breakpoint.ps1            (سقف پیش‌فرض ۵۰۰۰ کاربر در ۱۵ دقیقه)
//
// **قاعدهٔ توقف:** هر کاربر مجازی که ۱۰ درخواست پشت‌سرهم کندتر از ۱ ثانیه
// بگیرد (یا خطا/۴۲۹/تایم‌اوت)، تست را متوقف می‌کند و شمارهٔ کاربرهای فعال همان
// لحظه چاپ می‌شود. k6 حافظهٔ مشترک بین VUها ندارد، پس «پشت‌سرهم» برای هر
// کاربر جداگانه سنجیده می‌شود؛ در سایت اشباع‌شده همه‌ی کاربرها کند می‌شوند و
// این شرط ظرف چند ثانیه برقرار می‌شود.
//
// **سخت‌گیرانه‌تر از k6-shop.js:**
//   • هر کاربر ~۱.۵ درخواست در ثانیه (قبلاً ~۰.۷؛ بیشتر از ۲ سقف نرخ را می‌شکند)
//   • ۴۵٪ کاربرها مشتری واردشده‌اند: صفحهٔ محصول برایشان کش نمی‌شود
//     و داشبورد، سفارش‌ها، علاقه‌مندی و صفحهٔ پرداخت را هم می‌زنند
//   • آدرس‌ها دم‌دراز: همهٔ محصول‌ها، صفحه‌بندی و مرتب‌سازی تصادفی
//   • ۳۰٪ جستجوها عبارت یکتا دارند (کش را دور می‌زنند)
//   • سبد خرید با ثبت و ویرایش و حذف
//
// ورود مشتری: ۱۵۰۰ مشتریِ LoadTestSeeder (موبایل 0935xxxxxxx، رمز password).
import http from 'k6/http';
import { check, sleep } from 'k6';
import { Counter } from 'k6/metrics';
import exec from 'k6/execution';
import { SharedArray } from 'k6/data';

const API_ROOT = (__ENV.API_URL || 'http://api:8080').replace(/\/$/, '');
const API = API_ROOT + '/api/v1/shop';
const WEB = (__ENV.WEB_URL || 'http://caddy:80').replace(/\/$/, '');
const ORIGIN = __ENV.ORIGIN || 'http://localhost:18280'; // باید در SANCTUM_STATEFUL_DOMAINS باشد
const MAX_VUS = Number(__ENV.MAX_VUS || 5000);
const RAMP = __ENV.RAMP || '15m';
const SLOW_MS = Number(__ENV.SLOW_MS || 1000);
const STREAK = Number(__ENV.STREAK || 10);
const BUCKET = 250;
const CUSTOMERS = Number(__ENV.CUSTOMERS || 1500);

const slowRequests = new Counter('slow_requests');
const failedRequests = new Counter('failed_requests');
const loginFailed = new Counter('login_failed');

const buckets = [];
for (let b = 0; b <= MAX_VUS; b += BUCKET) buckets.push(b);

export const options = {
  scenarios: {
    ramp: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: [{ duration: RAMP, target: MAX_VUS }],
      gracefulRampDown: '0s',
      gracefulStop: '5s',
    },
  },
  // آستانهٔ خالی فقط برای ساختن زیرمتریک هر بازهٔ کاربر است (جدول پایانی).
  thresholds: Object.fromEntries(
    buckets.flatMap((b) => [
      [`http_req_duration{bucket:${b}}`, ['max>=0']],
      [`http_reqs{bucket:${b}}`, ['count>=0']],
    ]),
  ),
  summaryTrendStats: ['med', 'p(95)', 'p(99)', 'max'],
  noConnectionReuse: false,
};

// ─── اندازه‌گیری و قاعدهٔ توقف ─────────────────────────────────────────
let streak = 0; // هر VU متغیرهای ماژول خودش را دارد
let loggedIn = false;
let isCustomer = false;
let vuInit = false;

function bucketTag() {
  return String(Math.floor(exec.instance.vusActive / BUCKET) * BUCKET);
}

function ip() {
  const id = exec.vu.idInTest;
  return `10.${(id >> 16) & 255}.${(id >> 8) & 255}.${id & 255}`;
}

function xsrf() {
  const c = http.cookieJar().cookiesForURL(API_ROOT + '/')['XSRF-TOKEN'];
  return c && c.length ? decodeURIComponent(c[0]) : '';
}

function headers(extra) {
  const h = { Accept: 'application/json', 'Content-Type': 'application/json', 'X-Forwarded-For': ip() };
  if (isCustomer) {
    h.Origin = ORIGIN;
    h.Referer = ORIGIN + '/';
    const t = xsrf();
    if (t) h['X-XSRF-TOKEN'] = t;
  }
  return Object.assign(h, extra || {});
}

function judge(res, name) {
  const ms = res.timings.duration;
  const bad = res.status === 0 || res.status >= 500 || res.status === 429;
  if (bad) failedRequests.add(1);
  if (ms > SLOW_MS || bad) {
    slowRequests.add(1);
    streak++;
    if (streak >= STREAK) {
      const msg =
        `\n██ توقف: ${STREAK} درخواست پشت‌سرهم کندتر از ${SLOW_MS}ms (یا خطا). ` +
        `کاربر فعال: ${exec.instance.vusActive} | زمان از شروع: ${Math.round(exec.instance.currentTestRunDuration / 1000)}s | ` +
        `آخرین: ${name} ${res.status} ${Math.round(ms)}ms ██\n`;
      console.error(msg);
      exec.test.abort(`breakpoint at ${exec.instance.vusActive} VUs`);
    }
  } else {
    streak = 0;
  }
}

function pace() {
  // هر کاربر ~۱.۵ درخواست در ثانیه (آدم واقعی کمتر است). بیشتر از ۲ در ثانیه سقف
  // ۱۲۰ در دقیقهٔ کاتالوگ را می‌شکند و ۴۲۹ می‌گیرد؛ آن سنجش کندی نیست.
  sleep(0.4 + Math.random() * 0.5);
}

function get(name, url, base) {
  const res = http.get(url, {
    headers: base === 'web' ? { 'X-Forwarded-For': ip() } : headers(),
    tags: { name, bucket: bucketTag() },
    timeout: '10s',
  });
  judge(res, name);
  pace();
  return res;
}

function send(method, name, url, body) {
  const res = http.request(method, url, body === undefined ? null : JSON.stringify(body), {
    headers: headers(),
    tags: { name, bucket: bucketTag() },
    timeout: '10s',
  });
  judge(res, name);
  pace();
  return res;
}

// ─── داده‌ی مشترک بین همهٔ VUها (catalog-snapshot.mjs) ──────────────────
// هر عنصر جدا ذخیره می‌شود؛ خواندن یک محصول فقط همان یکی را باز می‌کند.
const PRODUCTS = new SharedArray('products', () => JSON.parse(open('/scripts/results/catalog.json')).products);
const CATS = new SharedArray('cats', () => JSON.parse(open('/scripts/results/catalog.json')).cats);
const PACKAGES = new SharedArray('packages', () => JSON.parse(open('/scripts/results/catalog.json')).packages);

const pick = (a) => a[Math.floor(Math.random() * a.length)];
const SORTS = ['newest', 'name', 'price_asc', 'price_desc'];
const TERMS = ['ویلچر', 'ماسک', 'فشار', 'بانداژ', 'اکسیژن', 'تخت', 'دستکش', 'سرنگ', 'ترمومتر', 'گاز', 'عصا', 'زانو'];
const LETTERS = 'ابپتثجچحخدذرزسشصضطظعغفقکگلمنوهی';
const rnd = (n) => Array.from({ length: n }, () => LETTERS[Math.floor(Math.random() * LETTERS.length)]).join('');

// هر VU مشتریِ مخصوص خودش را دارد؛ دو VU با یک حساب یک سطل محدودیت نرخ را شریک می‌شدند.
function customerNumber() {
  const id = exec.vu.idInTest;
  return Math.floor(id / 100) * 45 + (id % 100) + 1;
}

function login() {
  // مشتری شمارهٔ (id mod N)+1 ؛ شمارهٔ موبایل از LoadTestSeeder
  const n = customerNumber();
  const base = { Origin: ORIGIN, Referer: ORIGIN + '/', Accept: 'application/json', 'X-Forwarded-For': ip() };
  const t0 = http.get(`${API_ROOT}/sanctum/csrf-cookie`, { headers: base, tags: { name: 'csrf', bucket: bucketTag() } });
  judge(t0, 'csrf');
  const res = http.post(
    `${API}/auth/login`,
    JSON.stringify({ identifier: `0935${String(n).padStart(7, '0')}`, password: 'password' }),
    {
      headers: { ...base, 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf() },
      tags: { name: 'login', bucket: bucketTag() },
      timeout: '15s',
    },
  );
  judge(res, 'login');
  loggedIn = res.status === 200;
  if (!loggedIn) {
    loginFailed.add(1);
    if (__ENV.DEBUG) console.log(`login ${n} → ${res.status} ${String(res.body).slice(0, 150)}`);
    isCustomer = false; // ورود نشد: به‌عنوان مهمان ادامه بده
  }
}

// ─── رفتار کاربر ────────────────────────────────────────────────────────
export default function (d) {
  if (!vuInit) {
    vuInit = true;
    isCustomer = exec.vu.idInTest % 100 < 45 && customerNumber() <= CUSTOMERS;
    if (isCustomer) login();
  }

  const r = Math.random();
  if (isCustomer) {
    if (r < 0.3) productPage(d);
    else if (r < 0.5) categoryPage(d);
    else if (r < 0.7) accountPages();
    else if (r < 0.8) searchFlow();
    else if (r < 0.95) cartFlow(d, true);
    else webPage(d);
  } else {
    if (r < 0.45) {
      categoryPage(d);
      productPage(d);
    } else if (r < 0.7) searchFlow();
    else if (r < 0.9) cartFlow(d, false);
    else webPage(d);
  }

  sleep(0.05);
}

function productPage(d) {
  const p = pick(PRODUCTS);
  const slug = encodeURIComponent(p.slug);
  const res = get('product', `${API}/products/${slug}`);
  check(res, { 'product 200/404': (x) => x.status === 200 || x.status === 404 });
  if (Math.random() < 0.4) get('product.reviews', `${API}/products/${slug}/reviews`);
  if (PACKAGES.length && Math.random() < 0.2) get('package', `${API}/packages/${encodeURIComponent(pick(PACKAGES).slug)}`);
}

function categoryPage(d) {
  const slug = encodeURIComponent(pick(CATS));
  get('home', `${API}/home`);
  get('category', `${API}/categories/${slug}?sort=${pick(SORTS)}&page=${1 + Math.floor(Math.random() * 3)}`);
}

function searchFlow() {
  // ۳۰٪ عبارت یکتا: هر بار از دیتابیس می‌آید
  const term = Math.random() < 0.3 ? rnd(3) : pick(TERMS);
  const t = encodeURIComponent(term);
  get('suggest', `${API}/search/suggest?q=${t}`);
  get('search', `${API}/search?q=${t}`);
}

function cartFlow(d, customer) {
  const p = pick(PRODUCTS);
  const add = send('POST', 'cart.add', `${API}/cart/items`, {
    item_type: 'product',
    item_id: p.id,
    qty: 1 + Math.floor(Math.random() * 3),
  });
  if (add.status !== 201) return; // ۴۲۲: ناموجود، رفتار درست
  const show = get('cart.show', `${API}/cart`);
  const line = show.status === 200 ? show.json('data.cart.lines.0') : null;
  if (line) send('PUT', 'cart.update', `${API}/cart/items/${line.id}`, { qty: 2 });
  if (customer) get('checkout.show', `${API}/checkout`);
  send('DELETE', 'cart.clear', `${API}/cart`);
}

function accountPages() {
  get('account.dashboard', `${API_ROOT}/api/v1/account/dashboard`);
  get('account.orders', `${API_ROOT}/api/v1/account/orders`);
  get('account.wishlist', `${API_ROOT}/api/v1/account/wishlist`);
  if (Math.random() < 0.5) get('account.loyalty', `${API_ROOT}/api/v1/account/loyalty`);
}

function webPage(d) {
  const pages = ['/', '/categories', `/categories/${encodeURIComponent(pick(CATS))}`];
  const path = pick(pages);
  get(`web ${path.split('/')[1] || 'home'}`, `${WEB}${path}`, 'web');
}

// ─── گزارش پایانی ───────────────────────────────────────────────────────
export function handleSummary(data) {
  const rows = [];
  for (const b of buckets) {
    const m = data.metrics[`http_req_duration{bucket:${b}}`];
    const c = data.metrics[`http_reqs{bucket:${b}}`];
    if (!m || !m.values || !c || !c.values.count) continue;
    const v = m.values;
    rows.push(
      `${String(b).padStart(5)}–${String(b + BUCKET - 1).padEnd(5)}  ` +
        `${String(c.values.count).padStart(8)}  med ${String(Math.round(v.med)).padStart(5)}ms  ` +
        `p95 ${String(Math.round(v['p(95)'])).padStart(5)}ms  p99 ${String(Math.round(v['p(99)'])).padStart(5)}ms  max ${String(Math.round(v.max)).padStart(6)}ms`,
    );
  }
  const slow = data.metrics.slow_requests ? data.metrics.slow_requests.values.count : 0;
  const failed = data.metrics.failed_requests ? data.metrics.failed_requests.values.count : 0;
  const lf = data.metrics.login_failed ? data.metrics.login_failed.values.count : 0;
  const total = data.metrics.http_reqs ? data.metrics.http_reqs.values.count : 0;
  const text =
    `\n═══ زمان پاسخ به تفکیک تعداد کاربر فعال (همهٔ درخواست‌ها) ═══\n` +
    `  کاربر            درخواست  ...\n${rows.join('\n')}\n` +
    `\nکل درخواست: ${total} | کندتر از ${SLOW_MS}ms: ${slow} | خطا/۴۲۹/تایم‌اوت: ${failed} | ورود ناموفق: ${lf}\n`;
  return { stdout: text, '/scripts/results/breakpoint-last.json': JSON.stringify(data, null, 2) };
}

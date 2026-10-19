// تست بار فروشگاه با k6.
//
//   اجرا (بدون نصب k6، با داکر):   .\loadtest\run.ps1 load
//   پروفایل‌ها: smoke | load | stress | spike | soak
//
// دو هدف جدا:
//   API  مستقیم روی پورت 18100 — لاراول، بدون Caddy و Next.
//   WEB  از راه Caddy روی 18180 — صفحه‌های SSR نکست که خودشان API را صدا می‌زنند.
//
// محدودیت نرخ لاراول روی IP است (throttle:120,1). اگر همه کاربران مجازی با یک IP
// بیایند، بعد از چند ثانیه همه 429 می‌گیرند و ظرفیت واقعی سنجیده نمی‌شود. برای API
// مستقیم هر VU یک X-Forwarded-For مخصوص خودش می‌فرستد (پراکسی‌های 172.16/12 مورد
// اعتمادند)، یعنی مثل کاربرانی از IPهای مختلف. با SPOOF_IP=0 خاموش می‌شود.
import http from 'k6/http';
import { check, group, sleep } from 'k6';
import { Counter, Rate, Trend } from 'k6/metrics';
import exec from 'k6/execution';

// پیش‌فرض: استک جدای تست بار (loadtest/stack.env)، نه استک dev.
const API = (__ENV.API_URL || 'http://host.docker.internal:18200').replace(/\/$/, '') + '/api/v1/shop';
const WEB = (__ENV.WEB_URL || 'http://host.docker.internal:18280').replace(/\/$/, '');
const SPOOF = (__ENV.SPOOF_IP || '1') === '1';
const PROFILE = __ENV.PROFILE || 'load';
const PEAK = Number(__ENV.PEAK_VUS || 0); // اگر داده شود، سقف پروفایل را عوض می‌کند

const rateLimited = new Counter('rate_limited_429');
const serverErrors = new Counter('server_errors_5xx');
const bizFail = new Rate('business_check_failed');
const apiTrend = new Trend('api_duration', true);
const webTrend = new Trend('web_duration', true);

const peak = (d) => (PEAK > 0 ? PEAK : d);

const PROFILES = {
  smoke: [{ duration: '20s', target: 2 }],
  load: [
    { duration: '1m', target: peak(50) },
    { duration: '3m', target: peak(50) },
    { duration: '30s', target: 0 },
  ],
  // پله‌پله بالا می‌رود تا نقطهٔ شکستن پیدا شود: هر پله ۱ دقیقه.
  stress: [
    { duration: '1m', target: Math.round(peak(1000) * 0.1) },
    { duration: '1m', target: Math.round(peak(1000) * 0.25) },
    { duration: '1m', target: Math.round(peak(1000) * 0.5) },
    { duration: '1m', target: Math.round(peak(1000) * 0.75) },
    { duration: '2m', target: peak(1000) },
    { duration: '30s', target: 0 },
  ],
  spike: [
    { duration: '30s', target: 10 },
    { duration: '10s', target: peak(300) },
    { duration: '1m', target: peak(300) },
    { duration: '10s', target: 10 },
    { duration: '1m', target: 10 },
  ],
  soak: [
    { duration: '2m', target: peak(40) },
    { duration: '30m', target: peak(40) },
    { duration: '1m', target: 0 },
  ],
};

export const options = {
  scenarios: {
    shoppers: {
      executor: 'ramping-vus',
      startVUs: 0,
      stages: PROFILES[PROFILE] || PROFILES.load,
      gracefulRampDown: '15s',
    },
  },
  // در stress/spike عمداً سخت‌گیری نمی‌کنیم؛ گزارش، نقطهٔ شکستن را نشان می‌دهد.
  thresholds:
    PROFILE === 'smoke' || PROFILE === 'load' || PROFILE === 'soak'
      ? {
          http_req_failed: ['rate<0.01'],
          api_duration: ['p(95)<800', 'p(99)<2000'],
          web_duration: ['p(95)<2000'],
          server_errors_5xx: ['count<5'],
          business_check_failed: ['rate<0.01'],
        }
      : {},
  summaryTrendStats: ['avg', 'min', 'med', 'p(90)', 'p(95)', 'p(99)', 'max'],
};

// ─── کمکی‌ها ────────────────────────────────────────────────────────────
function ip() {
  // یکتا برای هر VU: 10.a.b.c
  const id = exec.vu.idInTest;
  return `10.${(id >> 16) & 255}.${(id >> 8) & 255}.${id & 255}`;
}

function hdrs(extra) {
  const h = { Accept: 'application/json', 'Content-Type': 'application/json' };
  if (SPOOF) h['X-Forwarded-For'] = ip();
  return Object.assign(h, extra || {});
}

function track(res, trend) {
  trend.add(res.timings.duration);
  if (res.status === 429) rateLimited.add(1);
  if (res.status >= 500) serverErrors.add(1);
}

function api(name, path) {
  const res = http.get(`${API}${path}`, { headers: hdrs(), tags: { name } });
  track(res, apiTrend);
  return res;
}

function ok(res, label, test) {
  const passed = check(res, {
    [`${label}: 200`]: (r) => r.status === 200,
    [`${label}: valid body`]: (r) => {
      try {
        return test ? !!test(r.json()) : true;
      } catch (_) {
        return false;
      }
    },
  });
  bizFail.add(!passed);
  return passed;
}

// ─── آماده‌سازی: اسلاگ‌ها از خود دیتابیس خوانده می‌شوند ─────────────────
export function setup() {
  const get = (p) => http.get(`${API}${p}`, { headers: { Accept: 'application/json' } });
  const home = get('/home').json('data');
  const cats = get('/categories').json('data.categories') || [];
  const products = [];
  const packages = [];
  const addProduct = (p) => {
    if (p.type === 'product' && !products.find((x) => x.id === p.id)) products.push({ id: p.id, slug: p.slug });
  };
  (home.newest || []).forEach(addProduct);
  (home.packages || []).forEach((p) => packages.push({ id: p.id, slug: p.slug }));
  for (const c of cats) {
    const r = get(`/categories/${encodeURIComponent(c.slug)}`);
    if (r.status === 200) (r.json('data.items') || []).forEach(addProduct);
  }
  (get('/festival').json('data.items') || []).forEach(addProduct);
  if (!products.length) throw new Error('هیچ محصولی در دیتابیس نیست؛ اول seed کنید.');
  console.log(`setup: ${cats.length} دسته، ${products.length} محصول، ${packages.length} پکیج`);
  return { cats: cats.map((c) => c.slug), products, packages };
}

const pick = (a) => a[Math.floor(Math.random() * a.length)];
const TERMS = ['ن', 'ف', 'ا', 'ویلچر', 'ماسک', 'فشار', 'bed', 'بانداژ', 'اکسیژن', 'zzzz-no-result'];

// ─── رفتار یک کاربر ─────────────────────────────────────────────────────
// وزن‌ها تقریباً رفتار واقعی‌اند: بیشتر مرور، کمتر سبد.
export default function (data) {
  const r = Math.random();
  if (r < 0.55) browse(data);
  else if (r < 0.8) searchFlow();
  else if (r < 0.95) cartFlow(data);
  else webPages(data);
  sleep(1 + Math.random() * 2); // مکث کاربر
}

function browse(d) {
  group('browse', () => {
    ok(api('home', '/home'), 'home', (b) => b.data && Array.isArray(b.data.categories));
    sleep(0.5 + Math.random());
    api('brand', '/brand');
    api('festival', '/festival');
    ok(api('categories', '/categories'), 'categories', (b) => Array.isArray(b.data.categories));
    sleep(0.5 + Math.random());
    const cat = pick(d.cats);
    ok(api('category', `/categories/${encodeURIComponent(cat)}`), 'category', (b) => b.data.category);
    sleep(0.5 + Math.random());
    const p = pick(d.products);
    ok(api('product', `/products/${encodeURIComponent(p.slug)}`), 'product', (b) => b.data);
    api('product.reviews', `/products/${encodeURIComponent(p.slug)}/reviews`);
    if (d.packages.length) {
      api('package', `/packages/${encodeURIComponent(pick(d.packages).slug)}`);
    }
  });
}

function searchFlow() {
  group('search', () => {
    const t = encodeURIComponent(pick(TERMS));
    ok(api('suggest', `/search/suggest?q=${t}`), 'suggest');
    sleep(0.3);
    ok(api('search', `/search?q=${t}`), 'search');
  });
}

function cartFlow(d) {
  group('cart', () => {
    // سبد مهمان با کوکی cart_token؛ jar هر VU جداست و خودکار نگه می‌دارد.
    const p = pick(d.products);
    const add = http.post(
      `${API}/cart/items`,
      JSON.stringify({ item_type: 'product', item_id: p.id, qty: 1 + Math.floor(Math.random() * 3) }),
      { headers: hdrs(), tags: { name: 'cart.add' } },
    );
    track(add, apiTrend);
    // 201 ساخته شد، 422 یعنی ناموجود/غیرقابل‌فروش؛ هر دو رفتار درست‌اند.
    const good = check(add, { 'cart add: 201/422': (r) => r.status === 201 || r.status === 422 });
    bizFail.add(!good);
    if (add.status !== 201) return;
    sleep(0.5);
    const show = http.get(`${API}/cart`, { headers: hdrs(), tags: { name: 'cart.show' } });
    track(show, apiTrend);
    ok(show, 'cart show', (b) => b.data.cart.lines.length > 0);
    const line = show.json('data.cart.lines.0');
    if (line) {
      const up = http.put(`${API}/cart/items/${line.id}`, JSON.stringify({ qty: 2 }), {
        headers: hdrs(),
        tags: { name: 'cart.update' },
      });
      track(up, apiTrend);
      check(up, { 'cart update: 200': (r) => r.status === 200 });
    }
    // سبد را پاک می‌کنیم تا دیتابیس با سبدهای مرده پر نشود
    const clr = http.del(`${API}/cart`, null, { headers: hdrs(), tags: { name: 'cart.clear' } });
    track(clr, apiTrend);
  });
}

function webPages(d) {
  // صفحه‌های واقعی Next از راه Caddy. این مسیر IP را عوض نمی‌کند (Caddy
  // هدر را بازنویسی می‌کند)، پس 429 اینجا یعنی مشکل واقعی SSR است.
  group('web', () => {
    const pages = ['/', '/categories', `/categories/${encodeURIComponent(pick(d.cats))}`];
    const path = pick(pages);
    const res = http.get(`${WEB}${path}`, { tags: { name: `web ${path.split('/')[1] || 'home'}` } });
    webTrend.add(res.timings.duration);
    if (res.status === 429) rateLimited.add(1);
    if (res.status >= 500) serverErrors.add(1);
    const good = check(res, {
      'web: 200': (r) => r.status === 200,
      'web: html': (r) => (r.headers['Content-Type'] || '').includes('text/html'),
      'web: no error page': (r) => !/Application error|Internal Server Error|This page couldn/i.test(r.body || ''),
    });
    bizFail.add(!good);
  });
}

// بررسی‌های امنیتی سبک (نفوذ پذیری پایه) روی API و وب. فقط درخواست خواندنی/بی‌ضرر.
//   node loadtest/security-probe.mjs [apiBase] [webBase]
// فقط روی سیستم خودتان اجرا کنید.
const API = (process.argv[2] || 'http://127.0.0.1:18100').replace(/\/$/, '') + '/api/v1';
const WEB = (process.argv[3] || 'http://127.0.0.1:18180').replace(/\/$/, '');

const results = [];
const rec = (level, name, detail = '') => {
  results.push({ level, name, detail });
  const icon = { PASS: '✓', FAIL: '✗', WARN: '!' }[level];
  console.log(`${icon} [${level}] ${name}${detail ? ' — ' + detail : ''}`);
};
const j = { Accept: 'application/json', 'Content-Type': 'application/json' };
const req = async (url, o = {}) => {
  try {
    return await fetch(url, { redirect: 'manual', ...o, headers: { ...j, ...(o.headers || {}) } });
  } catch (e) {
    return { status: 0, headers: new Headers(), text: async () => String(e) };
  }
};

// ۱. مسیرهای محافظت‌شده بدون توکن
const protectedGet = [
  '/account/dashboard', '/account/orders', '/account/profile', '/account/cheques', '/account/credit',
  '/checkout'.replace('/checkout', '/shop/checkout'),
  '/admin/users', '/admin/orders', '/admin/products', '/admin/customers', '/admin/settings',
  '/admin/reports', '/admin/activity-logs', '/admin/roles', '/admin/payments',
];
for (const p of protectedGet) {
  const r = await req(API + p);
  r.status === 401 || r.status === 403
    ? rec('PASS', `بدون توکن بسته است: GET ${p}`, String(r.status))
    : r.status === 404
      ? rec('WARN', `مسیر پیدا نشد (نام عوض شده؟): GET ${p}`, '404')
      : rec('FAIL', `بدون احراز هویت پاسخ داد: GET ${p}`, String(r.status));
}

// ۲. تزریق در جستجو و پارامترها
const payloads = ["' OR '1'='1", "1; DROP TABLE users;--", '<script>alert(1)</script>', '%00', '../../../etc/passwd', '${7*7}', '{{7*7}}'];
for (const p of payloads) {
  const r = await req(`${API}/shop/search?q=${encodeURIComponent(p)}`);
  const body = r.status ? await r.text() : '';
  const leak = /SQLSTATE|syntax error|Stack trace|vendor\/laravel|\.php on line/i.test(body);
  const reflectedRaw = body.includes('<script>alert(1)</script>');
  if (r.status >= 500 || leak) rec('FAIL', `خطای سرور/نشت جزئیات با ورودی: ${p}`, `${r.status}`);
  else if (reflectedRaw && (r.headers.get('content-type') || '').includes('html'))
    rec('FAIL', 'XSS بازتابی در جستجو', p);
  else rec('PASS', `جستجو با ورودی مخرب امن است: ${p}`, String(r.status));
}
{
  const r = await req(`${API}/shop/search?q[]=a&q[]=b`);
  r.status < 500 ? rec('PASS', 'q آرایه‌ای خطای ۵۰۰ نمی‌دهد', String(r.status)) : rec('FAIL', 'q آرایه‌ای ۵۰۰ داد', String(r.status));
}
{
  const r = await req(`${API}/shop/search?q=${'a'.repeat(5000)}`);
  r.status === 422 ? rec('PASS', 'طول جستجو محدود است', '422') : rec('FAIL', 'طول جستجو محدود نیست', String(r.status));
}
for (const bad of ['-1', '0', '99999999999999999999', 'abc', '1e9']) {
  for (const k of ['page', 'per_page']) {
    const r = await req(`${API}/shop/categories/navar?${k}=${bad}`);
    r.status >= 500 ? rec('FAIL', `${k}=${bad} باعث ۵۰۰ شد`, String(r.status)) : rec('PASS', `${k}=${bad}`, String(r.status));
  }
}
{
  const r = await req(`${API}/shop/categories/navar?per_page=100000`);
  const b = r.status === 200 ? await r.json() : null;
  b && b.meta.per_page > 100
    ? rec('FAIL', 'per_page سقف ندارد (بار سنگین با یک درخواست)', String(b.meta.per_page))
    : rec('PASS', 'per_page سقف دارد', b ? String(b.meta.per_page) : String(r.status));
}

// ۳. سبد خرید با ورودی نامعتبر
for (const [name, body] of [
  ['qty منفی', { item_type: 'product', item_id: 2, qty: -5 }],
  ['qty بسیار بزرگ', { item_type: 'product', item_id: 2, qty: 999999999 }],
  ['item_id رشته', { item_type: 'product', item_id: 'x', qty: 1 }],
  ['item_type نامعتبر', { item_type: 'user', item_id: 1, qty: 1 }],
  ['JSON خالی', {}],
]) {
  const r = await req(`${API}/shop/cart/items`, { method: 'POST', body: JSON.stringify(body) });
  r.status >= 500 ? rec('FAIL', `سبد: ${name} → ۵۰۰`, String(r.status)) : rec('PASS', `سبد: ${name} رد شد`, String(r.status));
}
{
  const r = await req(`${API}/shop/cart/items`, { method: 'POST', body: '{"broken' });
  r.status >= 500 ? rec('FAIL', 'JSON خراب → ۵۰۰', String(r.status)) : rec('PASS', 'JSON خراب رد شد', String(r.status));
}

// ۴. محدودیت نرخ OTP/ورود (بدون ارسال واقعی: شمارهٔ نامعتبر، فقط وجود ۴۲۹ را می‌سنجیم)
{
  let got429 = false;
  for (let i = 0; i < 40 && !got429; i++) {
    const r = await req(`${API}/shop/auth/login`, {
      method: 'POST',
      body: JSON.stringify({ mobile: '09000000000', password: 'wrong-' + i }),
    });
    if (r.status === 429) got429 = true;
  }
  got429 ? rec('PASS', 'ورود پس از چند تلاش ناموفق ۴۲۹ می‌دهد (brute-force بسته است)') : rec('FAIL', 'ورود محدودیت نرخ ندارد');
}
{
  let got429 = false;
  for (let i = 0; i < 40 && !got429; i++) {
    const r = await req(`${API}/shop/auth/otp/request`, { method: 'POST', body: JSON.stringify({ mobile: '09000000000' }) });
    if (r.status === 429) got429 = true;
  }
  got429 ? rec('PASS', 'درخواست OTP محدودیت نرخ دارد') : rec('FAIL', 'درخواست OTP محدودیت نرخ ندارد (هزینهٔ پیامک)');
}

// ۵. جعل X-Forwarded-For برای دور زدن محدودیت نرخ — از راه Caddy (ورود عمومی)
{
  let blockedAfterSpoof = 0;
  let total = 0;
  for (let i = 0; i < 60; i++) {
    const r = await fetch(`${WEB}/api/v1/shop/auth/login`, {
      method: 'POST',
      headers: { ...j, 'X-Forwarded-For': `203.0.113.${i + 1}`, 'X-Real-IP': `203.0.113.${i + 1}` },
      body: JSON.stringify({ mobile: '09000000001', password: 'x' + i }),
    }).catch(() => null);
    if (!r) continue;
    total++;
    if (r.status === 429) blockedAfterSpoof++;
  }
  blockedAfterSpoof > 0
    ? rec('PASS', 'جعل X-Forwarded-For از راه Caddy محدودیت نرخ را دور نمی‌زند', `${blockedAfterSpoof}/${total} بسته شد`)
    : rec('FAIL', 'با جعل X-Forwarded-For محدودیت نرخ دور زده می‌شود', `0/${total} بسته شد`);
}

// ۶. هدرهای امنیتی و نشت اطلاعات
{
  const r = await req(WEB + '/');
  const h = r.headers;
  for (const k of ['content-security-policy', 'x-content-type-options', 'x-frame-options', 'referrer-policy'])
    h.get(k) ? rec('PASS', `هدر ${k} هست`) : rec('FAIL', `هدر ${k} نیست`);
  h.get('x-powered-by') ? rec('WARN', 'هدر X-Powered-By نسخه را لو می‌دهد', h.get('x-powered-by')) : rec('PASS', 'X-Powered-By نیست');
  h.get('strict-transport-security') && WEB.startsWith('http://')
    ? rec('WARN', 'HSTS روی HTTP ساده (در لوکال بی‌اثر است)')
    : null;
}
{
  const r = await req(API + '/health');
  const acao = r.headers.get('access-control-allow-origin');
  acao === '*'
    ? rec('WARN', 'CORS روی API باز است (Access-Control-Allow-Origin: *)', 'با کوکی Sanctum خطرناک نیست ولی بهتر است محدود شود')
    : rec('PASS', 'CORS محدود است', acao || 'بدون هدر');
}
for (const p of ['/.env', '/.git/config', '/storage/logs/laravel.log', '/telescope', '/horizon', '/_ignition/health-check', '/phpinfo.php', '/vendor/composer/installed.json']) {
  for (const base of [API.replace('/api/v1', ''), WEB]) {
    const r = await req(base + p);
    const t = r.status === 200 ? (await r.text()).slice(0, 300) : '';
    r.status === 200 && !/<html/i.test(t)
      ? rec('FAIL', `فایل/مسیر حساس در دسترس است: ${base}${p}`, '200')
      : rec('PASS', `بسته است: ${base}${p}`, String(r.status));
  }
}
{
  const r = await req(`${API}/shop/nope-${Date.now()}`);
  const t = await r.text();
  /APP_KEY|DB_PASSWORD|Stack trace|vendor\\|vendor\//.test(t)
    ? rec('FAIL', 'APP_DEBUG روشن است و خطا جزئیات می‌دهد')
    : rec('PASS', 'خطای ۴۰۴ جزئیاتی لو نمی‌دهد');
}
{
  const r = await req(`${API}/shop/cart`, { method: 'GET' });
  const sc = r.headers.get('set-cookie') || '';
  /cart_token/.test(sc) && !/httponly/i.test(sc) ? rec('FAIL', 'کوکی سبد HttpOnly نیست') : rec('PASS', 'کوکی سبد HttpOnly است یا ست نشده');
}

// ۷. IDOR ساده: شناسهٔ سبد/سفارش دیگران بدون ورود
for (const p of ['/account/orders/1', '/account/orders/1/invoice', '/account/tickets/1']) {
  const r = await req(API + p);
  r.status === 401 ? rec('PASS', `IDOR: ${p} بدون ورود ۴۰۱`) : rec('FAIL', `IDOR: ${p} پاسخ غیرمنتظره`, String(r.status));
}

const fail = results.filter((x) => x.level === 'FAIL').length;
const warn = results.filter((x) => x.level === 'WARN').length;
console.log(`\nنتیجه: ${results.length - fail - warn} موفق، ${warn} هشدار، ${fail} شکست`);
process.exit(fail ? 1 : 0);

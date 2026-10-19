// فهرست محصول/دسته/پکیج را از API می‌خواند و در results/catalog.json می‌نویسد.
// k6 آن را با SharedArray بین همهٔ کاربرهای مجازی به اشتراک می‌گذارد؛ اگر هر VU
// نسخهٔ خودش را نگه می‌داشت، با چند هزار VU حافظهٔ k6 پیش از سایت تمام می‌شد.
//   node loadtest/catalog-snapshot.mjs [apiBase]
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const base = (process.argv[2] || 'http://127.0.0.1:18200').replace(/\/$/, '') + '/api/v1/shop';
let n = 0;
const get = async (p) =>
  (await fetch(base + p, { headers: { Accept: 'application/json', 'X-Forwarded-For': `10.252.${(n >> 8) & 255}.${n++ & 255}` } })).json();

const cats = (await get('/categories')).data.categories;
const products = new Map();
const packages = new Map();
for (const c of cats) {
  for (let page = 1; page <= 100; page++) {
    const r = await get(`/categories/${encodeURIComponent(c.slug)}?page=${page}`);
    for (const it of r.data?.items ?? []) {
      (it.type === 'package' ? packages : products).set(it.id, { id: it.id, slug: it.slug });
    }
    if (page >= (r.meta?.last_page ?? 1)) break;
  }
}
for (const p of (await get('/home')).data.packages ?? []) packages.set(p.id, { id: p.id, slug: p.slug });

const out = join(dirname(fileURLToPath(import.meta.url)), 'results', 'catalog.json');
mkdirSync(dirname(out), { recursive: true });
writeFileSync(out, JSON.stringify({ cats: cats.map((c) => c.slug), products: [...products.values()], packages: [...packages.values()] }));
console.log(`catalog.json: ${cats.length} دسته، ${products.size} محصول، ${packages.size} پکیج`);

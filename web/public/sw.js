/*
 | سرویس‌ورکر فروشگاه — عمداً کوچک.
 |
 | • فایل‌های ثابت ساخت (`/_next/static`) با «اول کش»: نامشان هش دارد و
 |   عوض نمی‌شوند، پس اپ نصب‌شده سریع باز می‌شود.
 | • صفحه‌ها «اول شبکه»: قیمت‌ها به گروه مشتری و جشنواره بستگی دارند و نسخهٔ
 |   کهنه نباید دیده شود. فقط اگر شبکه نبود، صفحهٔ «/offline» می‌آید.
 | • API، تصاویر کالا و هر چیز دیگر اصلاً از اینجا رد نمی‌شود.
 |
 | با عوض شدن VERSION، کش قبلی پاک می‌شود.
 */
const VERSION = "v1";
const STATIC = `medshop-static-${VERSION}`;
const PAGES = `medshop-pages-${VERSION}`;
const OFFLINE = "/offline";
const MAX_STATIC = 200;

self.addEventListener("install", (event) => {
  event.waitUntil(
    (async () => {
      const cache = await caches.open(PAGES);
      const response = await fetch(OFFLINE, { cache: "reload" });
      await cache.put(OFFLINE, response.clone());

      // استایل و قلم همان صفحه هم، وگرنه صفحهٔ آفلاین بی‌ظاهر می‌آمد.
      const html = await response.text();
      const assets = [
        ...new Set(
          [...html.matchAll(/\/_next\/static\/[^"'\s)]+\.(?:css|woff2)/g)].map(
            (match) => match[0],
          ),
        ),
      ];
      await (await caches.open(STATIC)).addAll(assets).catch(() => {});
      await self.skipWaiting();
    })(),
  );
});

self.addEventListener("activate", (event) => {
  event.waitUntil(
    (async () => {
      const keep = new Set([STATIC, PAGES]);
      for (const key of await caches.keys()) {
        if (key.startsWith("medshop-") && !keep.has(key)) await caches.delete(key);
      }
      await self.clients.claim();
    })(),
  );
});

self.addEventListener("fetch", (event) => {
  const { request } = event;
  if (request.method !== "GET") return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;

  if (request.mode === "navigate") {
    event.respondWith(fetch(request).catch(() => caches.match(OFFLINE)));
    return;
  }

  if (url.pathname.startsWith("/_next/static/")) {
    event.respondWith(cacheFirst(request));
  }
});

async function cacheFirst(request) {
  const cache = await caches.open(STATIC);
  const hit = await cache.match(request);
  if (hit) return hit;

  const response = await fetch(request);
  if (response.ok) {
    await cache.put(request, response.clone());
    trim(cache);
  }
  return response;
}

/** کش ثابت با هر استقرار بزرگ‌تر می‌شود (هش‌های تازه)؛ قدیمی‌ترها می‌روند. */
async function trim(cache) {
  const keys = await cache.keys();
  for (const key of keys.slice(0, Math.max(0, keys.length - MAX_STATIC))) {
    await cache.delete(key);
  }
}

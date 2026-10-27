# ══════════════════════════════════════════════════════════════════════
#  Next.js با خروجی standalone.
#
#  مرحله‌ها:
#    deps   نصب وابستگی‌ها (لایه‌ای که کمتر عوض می‌شود)
#    dev    اجرا با hot reload؛ کد از هاست mount می‌شود
#    build  ساخت خروجی production
#    prod   فقط خروجی standalone، بدون node_modules کامل
# ══════════════════════════════════════════════════════════════════════

# نسخه نود **با شماره وصله** پین شده، نه `22-alpine`.
#
# برچسب شناور `22-alpine` روی ۲۲٫۲۳٫۳ رفت و `next build` با همین نسخه
# Next و React شکست: مرحله prerender با خطای
# «Cannot read properties of null (reading 'useContext')» می‌خورد، حتی
# برای یک پروژه خالی با فقط layout و page. روی ۲۲٫۲۱ همان پروژه و همان
# lockfile بدون خطا ساخته می‌شود.
#
# یعنی یک `docker build` بدون هیچ تغییری در کد، می‌توانست خروجی
# production را از کار بیندازد. برای بالا بردن نسخه، همین عدد عوض شود و
# build آزمایش شود.
ARG NODE_VERSION=22.21-alpine

# ─── deps ─────────────────────────────────────────────────────────────
FROM node:${NODE_VERSION} AS deps

# آدرس mirror داخلی از .env؛ خالی یعنی منبع اصلی.
ARG NPM_REGISTRY=""

WORKDIR /app

COPY package.json package-lock.json ./
RUN if [ -n "$NPM_REGISTRY" ]; then npm config set registry "$NPM_REGISTRY"; fi \
    && npm ci

# ─── dev ──────────────────────────────────────────────────────────────
FROM node:${NODE_VERSION} AS dev

ENV NODE_ENV=development \
    NEXT_TELEMETRY_DISABLED=1 \
    PORT=3000 \
    HOSTNAME=0.0.0.0

WORKDIR /app

COPY --from=deps /app/node_modules ./node_modules
COPY . .

EXPOSE 3000
CMD ["npm", "run", "dev"]

# ─── build ────────────────────────────────────────────────────────────
FROM node:${NODE_VERSION} AS build

ARG NEXT_PUBLIC_API_URL="/api/v1"

ENV NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1 \
    NEXT_PUBLIC_API_URL=${NEXT_PUBLIC_API_URL}

WORKDIR /app

COPY --from=deps /app/node_modules ./node_modules
COPY . .

RUN npm run build

# ─── prod ─────────────────────────────────────────────────────────────
FROM node:${NODE_VERSION} AS prod

ENV NODE_ENV=production \
    NEXT_TELEMETRY_DISABLED=1 \
    PORT=3000 \
    HOSTNAME=0.0.0.0

WORKDIR /app

# Chromium برای PDF «لیست کالا»: همان صفحهٔ سایت چاپ می‌شود
# (`app/(shop)/price-list/pdf/route.ts`)، پس PDF دقیقاً شکل جدول سایت است.
RUN apk add --no-cache chromium
ENV CHROMIUM_PATH=/usr/bin/chromium-browser

# خروجی standalone خودش node_modules لازم را همراه دارد.
COPY --from=build --chown=node:node /app/.next/standalone ./
COPY --from=build --chown=node:node /app/.next/static ./.next/static
COPY --from=build --chown=node:node /app/public ./public

USER node

EXPOSE 3000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD node -e "fetch('http://127.0.0.1:3000/').then(r => process.exit(r.ok ? 0 : 1)).catch(() => process.exit(1))"

CMD ["node", "server.js"]

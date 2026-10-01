# ══════════════════════════════════════════════════════════════════════
#  Laravel روی FrankenPHP: یک کانتینر به‌جای php-fpm + nginx.
#  ARCHITECTURE بخش ۸ هر دو را مجاز دانسته؛ این ساده‌تر و سبک‌تر است.
#
#  مرحله‌ها:
#    base    افزونه‌ها، تنظیمات PHP و entrypoint مشترک
#    dev     با وابستگی‌های dev؛ کد از هاست mount می‌شود
#    vendor  فقط برای گرفتن vendor بدون بسته‌های dev
#    prod    کد و vendor داخل ایمیج، با autoload بهینه
# ══════════════════════════════════════════════════════════════════════

# ─── base ─────────────────────────────────────────────────────────────
FROM dunglas/frankenphp:1-php8.4-alpine AS base

# FrankenPHP روی 8080 گوش می‌دهد، نه 80: پس کانتینر لازم نیست root باشد.
ENV SERVER_NAME=":8080" \
    COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_NO_INTERACTION=1

WORKDIR /app

# `gd` برای mPDF لازم است (فاکتور PDF راست‌به‌چپ) و در `require` خودش
# آمده، پس بدون آن حتی نصب هم نمی‌شود.
RUN apk add --no-cache \
        git \
        icu-data-full \
        postgresql-client \
        tzdata \
    && install-php-extensions \
        bcmath \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        redis \
        zip \
    && rm -rf /var/cache/apk/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/php.ini /usr/local/etc/php/conf.d/99-shop.ini
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 8080
ENTRYPOINT ["/usr/local/bin/entrypoint"]
CMD ["frankenphp", "php-server", "--listen", ":8080", "--root", "public/"]

# ─── dev ──────────────────────────────────────────────────────────────
FROM base AS dev

ENV APP_ENV=local

# در حالت dev کد از روی هاست mount می‌شود، پس کدی COPY نمی‌کنیم.
# اینجا فقط vendor ساخته می‌شود تا volume «api_vendor» پر شود.
COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    composer install --no-scripts --prefer-dist

# ─── vendor ───────────────────────────────────────────────────────────
FROM base AS vendor

COPY composer.json composer.lock ./
RUN --mount=type=cache,target=/tmp/composer-cache \
    COMPOSER_CACHE_DIR=/tmp/composer-cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist

# ─── prod ─────────────────────────────────────────────────────────────
FROM base AS prod

ENV APP_ENV=production

COPY --from=vendor /app/vendor ./vendor
COPY . .

RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi \
    && mkdir -p storage/framework/cache/data \
                storage/framework/sessions \
                storage/framework/views \
                storage/logs \
                storage/app/private/exports \
                public/files \
                bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache public/files

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1:8080/api/v1/health") === false ? 1 : 0);'

USER www-data

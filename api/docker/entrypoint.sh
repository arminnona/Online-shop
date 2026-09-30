#!/bin/sh
# ══════════════════════════════════════════════════════════════════════
#  آماده‌سازی کانتینر api / worker / scheduler پیش از اجرای دستور اصلی.
#
#  کارها:
#    ۱. ساخت پوشه‌های storage روی volumeهای تازه
#    ۲. صبر تا بالا آمدن postgres و redis
#    ۳. اجرای migration فقط در سرویسی که RUN_MIGRATIONS=true دارد
#    ۴. کش کانفیگ و مسیرها در حالت production
# ══════════════════════════════════════════════════════════════════════
set -eu

log() { echo "[entrypoint] $*"; }

# ─── ۱. پوشه‌های لازم ─────────────────────────────────────────────────
mkdir -p \
	storage/framework/cache/data \
	storage/framework/sessions \
	storage/framework/views \
	storage/framework/testing/cache \
	storage/logs \
	storage/app/private/exports \
	public/files \
	bootstrap/cache

# کانفیگ از متغیرهای محیطی کانتینر می‌آید، نه از فایل. ولی phpdotenv
# نبودن .env را هشدار می‌دهد، پس یک فایل خالی می‌گذاریم.
if [ ! -f .env ]; then
	{
		echo '# این فایل عمداً خالی است.'
		echo '# کانفیگ از متغیرهای محیطی کانتینر می‌آید:'
		echo '# .env ریشه پروژه + docker-compose.yml'
	} > .env 2>/dev/null || true
fi

# volumeهای تازه به نام root ساخته می‌شوند؛ اگر root هستیم مالک را درست کن.
if [ "$(id -u)" = "0" ]; then
	chown -R www-data:www-data storage bootstrap/cache public/files 2>/dev/null || true
fi

# ─── ۲. صبر برای وابستگی‌ها ───────────────────────────────────────────
wait_for() {
	name="$1"; shift
	tries=60
	while [ "$tries" -gt 0 ]; do
		if "$@" >/dev/null 2>&1; then
			log "$name آماده است"
			return 0
		fi
		tries=$((tries - 1))
		sleep 1
	done
	log "خطا: $name بالا نیامد"
	return 1
}

if [ -n "${DB_HOST:-}" ]; then
	wait_for "postgres" pg_isready -h "$DB_HOST" -p "${DB_PORT:-5432}" -U "${DB_USERNAME:-medshop}"
fi

if [ -n "${REDIS_HOST:-}" ]; then
	wait_for "redis" php -r '
		$fp = @fsockopen(getenv("REDIS_HOST"), (int) (getenv("REDIS_PORT") ?: 6379), $e, $s, 2);
		exit($fp ? 0 : 1);
	'
fi

# ─── ۳. migration ─────────────────────────────────────────────────────
# فقط یک سرویس باید migration بزند، وگرنه worker و scheduler هم‌زمان
# همان جدول‌ها را می‌سازند.
if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
	log "اجرای migration"
	php artisan migrate --force --no-interaction
fi

# ─── ۴. کش در حالت production ─────────────────────────────────────────
if [ "${APP_ENV:-production}" = "production" ]; then
	log "ساخت کش کانفیگ، مسیرها و رویدادها"
	php artisan config:cache --no-interaction
	php artisan route:cache --no-interaction
	php artisan event:cache --no-interaction
	# کد داخل ایمیج ثابت است، پس بررسی تغییر فایل لازم نیست.
	echo 'opcache.validate_timestamps=0' > /usr/local/etc/php/conf.d/99-opcache-prod.ini 2>/dev/null || true
else
	php artisan config:clear --no-interaction || true
	php artisan route:clear --no-interaction || true
fi

log "اجرای: $*"
exec "$@"

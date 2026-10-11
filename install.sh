#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  نصب اولیه روی سرور.
#  دامنه، ایمیل و رمز مدیر را می‌پرسد، .env را می‌سازد، سرویس‌ها را بالا
#  می‌آورد و داده اولیه را می‌سازد.
#
#  اجرا:  ./install.sh
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")"

# shellcheck source=deploy/lib.sh
. deploy/lib.sh

require_docker

if [ -f .env ]; then
	chmod 600 .env 2>/dev/null || true
	warn "فایل .env از قبل وجود دارد."
	if ! confirm "می‌خواهید با همان ادامه دهم؟"; then
		die "برای نصب تازه، اول .env را جابجا یا حذف کنید."
	fi
else
	step "ساخت فایل تنظیمات"

	# فایل شامل رمزهاست؛ فقط مالک بخواند.
	umask 077
	cp .env.example .env
	chmod 600 .env

	domain="$(ask 'دامنه سایت (مثلاً shop.example.ir)' 'localhost')"
	set_env APP_DOMAIN "$domain"

	if [ "$domain" = "localhost" ]; then
		# در لوکال گواهی نمی‌گیریم و پورت‌های بالا را نگه می‌داریم
		set_env CADDY_SITE_ADDRESS "http://localhost"
		set_env APP_URL "http://localhost:$(get_env CADDY_HTTP_PORT)"
		# مرورگر هدر Origin را با پورت می‌فرستد؛ بدون پورت ورود می‌شکند.
		set_env SANCTUM_STATEFUL_DOMAINS "localhost:$(get_env CADDY_HTTP_PORT),localhost"
	else
		set_env CADDY_SITE_ADDRESS "$domain"
		set_env APP_URL "https://$domain"
		set_env SANCTUM_STATEFUL_DOMAINS "$domain"
		# روی سرور واقعی باید پورت‌های استاندارد باز باشند
		if confirm "پورت‌های ۸۰ و ۴۴۳ را برای این سایت استفاده کنم؟"; then
			set_env CADDY_HTTP_PORT 80
			set_env CADDY_HTTPS_PORT 443
		fi
	fi

	email="$(ask 'ایمیل برای گواهی SSL' 'admin@'"${domain#*.}")"
	set_env ACME_EMAIL "$email"

	project="$(ask 'نام پروژه داکر (پیشوند نام کانتینرها)' 'medshop')"
	set_env COMPOSE_PROJECT_NAME "$project"

	step "ساخت رمزهای تصادفی"
	set_env POSTGRES_PASSWORD "$(random_secret 32)"
	set_env REDIS_PASSWORD "$(random_secret 32)"

	set_env APP_ENV production
	set_env APP_DEBUG false
	set_env NODE_ENV production
	set_env LOG_LEVEL warning

	info "فایل .env ساخته شد."
fi

step "ساخت کلید برنامه"
if [ -z "$(get_env APP_KEY)" ]; then
	set_env APP_KEY "base64:$(random_base64_32)"
	info "APP_KEY ساخته شد."
else
	info "APP_KEY از قبل وجود دارد."
fi

step "ساخت ایمیج‌ها (چند دقیقه طول می‌کشد)"
compose_prod build

step "بالا آوردن سرویس‌ها"
compose_prod up -d

step "انتظار برای آماده شدن API"
wait_for_api

step "ساخت داده اولیه"
# نقش‌ها، دسترسی‌ها، گروه عمومی، واحدها و تنظیمات پیش‌فرض
compose_prod exec -T api php artisan db:seed --force --no-interaction

step "ساخت حساب مدیر"
admin_mobile="$(ask 'شماره موبایل مدیر' '')"
while [ -z "$admin_mobile" ]; do
	admin_mobile="$(ask 'شماره موبایل مدیر (اجباری)' '')"
done
admin_password="$(ask_secret 'رمز مدیر')"

# رمز از stdin می‌رود، نه آرگومان فرایند (با ps دیده نمی‌شود).
printf '%s\n' "$admin_password" | compose_prod exec -T \
	-e ADMIN_MOBILE="$admin_mobile" \
	api sh -c 'ADMIN_PASSWORD="$(cat)" && export ADMIN_PASSWORD && exec php artisan shop:create-admin --no-interaction'
unset admin_password

step "پایان"
url="$(get_env APP_URL)"
info "نصب تمام شد."
info "سایت:      $url"
info "پنل ادمین: $url/admin"
info "پشتیبان:   ./backup.sh"

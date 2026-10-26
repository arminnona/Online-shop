#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  به‌روزرسانی روی سرور.
#  کد جدید را می‌گیرد، build و migration را اجرا می‌کند و سرویس‌ها را
#  بدون از دست رفتن داده دوباره راه می‌اندازد.
#
#  اجرا:  ./update.sh
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")"

# shellcheck source=deploy/lib.sh
. deploy/lib.sh

require_docker
[ -f .env ] || die "فایل .env وجود ندارد. اول ./install.sh را اجرا کنید."

step "پشتیبان پیش از به‌روزرسانی"
# اگر به‌روزرسانی خراب شد، راه بازگشت داشته باشیم.
./backup.sh --quiet

step "گرفتن کد جدید"
if [ -d .git ]; then
	branch="$(git rev-parse --abbrev-ref HEAD)"
	before="$(git rev-parse --short HEAD)"
	git pull --ff-only origin "$branch"
	after="$(git rev-parse --short HEAD)"
	if [ "$before" = "$after" ]; then
		info "کد تغییری نداشت ($after)."
	else
		info "کد از $before به $after رسید."
	fi
else
	warn "این پوشه مخزن گیت نیست؛ مرحله گرفتن کد رد شد."
fi

step "بررسی تنظیمات تازه"
# کلیدی که در .env.example آمده ولی در .env نیست، با مقدار پیش‌فرض اضافه
# می‌شود تا سرویس با متغیر گمشده بالا نیاید.
added=0
while IFS= read -r line; do
	case "$line" in
		''|\#*) continue ;;
	esac
	key="${line%%=*}"
	# مقدار پیش‌فرض نمونه برای کلیدهای امنیتی (حالت، دیباگ، رمز و کلید) به
	# .env سرور نمی‌رود: APP_DEBUG=true یا رمز نمونه روی production خطرناک
	# است. ادمین باید خودش مقدارشان را بگذارد.
	case "$key" in
		APP_ENV|APP_DEBUG|APP_KEY|*PASSWORD*|*SECRET*|*_KEY|*TOKEN*)
			if ! grep -qE "^$key=" .env; then
				warn "کلید امنیتی تازه در .env.example هست ولی در .env نیست و خودکار اضافه نشد: $key"
			fi
			continue
			;;
	esac
	if ! grep -qE "^$key=" .env; then
		printf '%s\n' "$line" >> .env
		warn "کلید تازه به .env اضافه شد: $key"
		added=$((added + 1))
	fi
done < .env.example
[ "$added" -eq 0 ] && info "تنظیمات کامل است."

step "ساخت ایمیج‌ها"
compose_prod build

step "راه‌اندازی دوباره سرویس‌ها"
# volumeها دست نمی‌خورند، پس داده و فایل‌های آپلودی سر جای خود می‌مانند.
compose_prod up -d --remove-orphans

step "انتظار برای آماده شدن API"
wait_for_api

step "اجرای migration"
# migration اصلی را entrypoint کانتینر api پیش از سرویس دادن می‌زند، و worker و
# scheduler و بات تا سالم شدن api صبر می‌کنند (docker-compose.yml). اینجا فقط
# دوباره زده می‌شود تا خروجی‌اش دیده شود؛ کاری نمانده باشد، «Nothing to migrate».
compose_prod exec -T api php artisan migrate --force --no-interaction

step "پاک کردن ایمیج‌های بی‌استفاده"
docker image prune -f >/dev/null 2>&1 || true

step "پایان"
info "به‌روزرسانی تمام شد."
info "سایت: $(get_env APP_URL)"

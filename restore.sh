#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  برگرداندن پشتیبان.
#
#  اجرا:  ./restore.sh backups/db-2026-09-30-1200.sql.gz
#         ./restore.sh backups/db-...sql.gz backups/files-...tar.gz
#
#  هشدار: داده فعلی دیتابیس پاک می‌شود. اسکریپت قبل از این کار تأیید
#  می‌گیرد و یک پشتیبان ایمنی می‌سازد.
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")"

# shellcheck source=deploy/lib.sh
. deploy/lib.sh

db_file="${1:-}"
files_file="${2:-}"

[ -n "$db_file" ] || die "کاربرد: ./restore.sh <فایل-پشتیبان-دیتابیس> [فایل-پشتیبان-آپلودها]"
[ -f "$db_file" ] || die "فایل پیدا نشد: $db_file"

require_docker
[ -f .env ] || die "فایل .env وجود ندارد."

db_user="$(get_env POSTGRES_USER)"
db_name="$(get_env POSTGRES_DB)"

warn "این کار همه داده فعلی دیتابیس «$db_name» را پاک می‌کند."
confirm "مطمئنید؟" || die "لغو شد."

step "پشتیبان ایمنی از وضعیت فعلی"
./backup.sh --quiet
info "اگر چیزی اشتباه شد، از پشتیبان تازه در backups/ برگردانید."

step "خواباندن سرویس‌هایی که به دیتابیس می‌نویسند"
# دیتابیس و web بالا می‌مانند؛ فقط نویسنده‌ها خاموش می‌شوند.
compose_prod stop api worker scheduler >/dev/null

step "ساخت دوباره دیتابیس"
compose_prod exec -T postgres psql -U "$db_user" -d postgres -v ON_ERROR_STOP=1 <<-SQL
	SELECT pg_terminate_backend(pid) FROM pg_stat_activity
	WHERE datname = '$db_name' AND pid <> pg_backend_pid();
	DROP DATABASE IF EXISTS "$db_name";
	CREATE DATABASE "$db_name" OWNER "$db_user";
SQL

step "برگرداندن دیتابیس"
gunzip -c "$db_file" | compose_prod exec -T postgres psql -U "$db_user" -d "$db_name" -q
info "دیتابیس برگشت."

if [ -n "$files_file" ]; then
	[ -f "$files_file" ] || die "فایل پیدا نشد: $files_file"
	step "برگرداندن فایل‌های آپلودی"
	compose_prod start api >/dev/null
	wait_for_api
	# چیدمان آرشیو از اولین مسیرش شناخته می‌شود:
	#   storage/app/… و public/files/…  چیدمان فعلی (هر دو پشتیبان)
	#   app/…                           backup.sh قدیمی، فقط storage/app
	#   storage/…                       پشتیبان شبانه قدیمی، محتوای storage/app
	first="$(tar -tzf "$files_file" 2>/dev/null | head -n 1 || true)"
	first="${first#./}"
	case "$first" in
		storage/app/*|storage/app|public/files/*|public/files) target='-C /app' ;;
		app/*|app) target='-C /app/storage' ;;
		storage/*|storage) target='-C /app/storage/app --strip-components=1' ;;
		*) die "چیدمان آرشیو فایل‌ها شناخته نشد: $first" ;;
	esac
	# مسیر داخل sh -c می‌آید تا Git Bash روی ویندوز آن را دست‌کاری نکند.
	gunzip -c "$files_file" | compose_prod exec -T api sh -c "tar -xzf - $target"
	info "فایل‌های آپلودی برگشتند."
fi

step "بالا آوردن سرویس‌ها"
compose_prod up -d

step "انتظار برای آماده شدن API"
wait_for_api

step "اجرای migrationهای باقی‌مانده"
# اگر پشتیبان قدیمی‌تر از کد فعلی باشد، ساختار باید به‌روز شود.
compose_prod exec -T api php artisan migrate --force --no-interaction

info "برگرداندن پشتیبان تمام شد."

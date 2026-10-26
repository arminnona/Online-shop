#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  پشتیبان فوری: دیتابیس + فایل‌های آپلودی.
#  خروجی در پوشه backups/ ساخته می‌شود.
#
#  اجرا:  ./backup.sh            (با پیام)
#         ./backup.sh --quiet    (بی‌صدا، برای استفاده در update.sh)
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

# پشتیبان‌ها داده مشتری و مالی دارند؛ فقط مالک بخواند.
umask 077

cd "$(dirname "$0")"

# shellcheck source=deploy/lib.sh
. deploy/lib.sh

quiet=false
[ "${1:-}" = "--quiet" ] && quiet=true

require_docker
[ -f .env ] || die "فایل .env وجود ندارد."

stamp="$(date +%Y-%m-%d-%H%M%S)"
mkdir -p backups

db_user="$(get_env POSTGRES_USER)"
db_name="$(get_env POSTGRES_DB)"

$quiet || step "پشتیبان دیتابیس"
# خروجی مستقیم gzip می‌شود؛ فایل ناقص با پسوند .part می‌ماند تا کامل شود.
compose_prod exec -T postgres \
	pg_dump --format=plain --no-owner --no-privileges -U "$db_user" "$db_name" \
	| gzip -9 > "backups/db-$stamp.sql.gz.part"
mv "backups/db-$stamp.sql.gz.part" "backups/db-$stamp.sql.gz"
$quiet || info "backups/db-$stamp.sql.gz ($(du -h "backups/db-$stamp.sql.gz" | cut -f1))"

$quiet || step "پشتیبان فایل‌های آپلودی"
# دو volume، یک آرشیو با مسیرهای نسبت به /app:
#   storage/app   فیش، تصویر چک و ضمیمه تیکت (دیسک private)
#   public/files  تصویر کالا، دسته، برند، بنر، لوگو و مهر (دیسک media)
# پشتیبان شبانه (deploy/backup-loop.sh) همین چیدمان را می‌سازد و
# restore.sh هر دو را، و آرشیوهای قدیمی‌تر را هم، برمی‌گرداند.
# مسیر داخل sh -c می‌آید تا Git Bash روی ویندوز آن را به مسیر ویندوزی
# تبدیل نکند.
if compose_prod exec -T api sh -c 'tar -czf - -C /app storage/app public/files' 	>"backups/files-$stamp.tar.gz.part" 2>/dev/null; then
	mv "backups/files-$stamp.tar.gz.part" "backups/files-$stamp.tar.gz"
	$quiet || info "backups/files-$stamp.tar.gz ($(du -h "backups/files-$stamp.tar.gz" | cut -f1))"
else
	rm -f "backups/files-$stamp.tar.gz.part"
	warn "آرشیو فایل‌های آپلودی ساخته نشد."
fi

$quiet || step "پاک کردن پشتیبان‌های قدیمی"
keep="$(get_env BACKUP_KEEP_DAYS)"
keep="${keep:-14}"
removed="$(find backups -maxdepth 1 -type f -name '*.gz' -mtime "+$keep" -print -delete | wc -l | tr -d ' ')"
$quiet || info "$removed فایل قدیمی‌تر از $keep روز پاک شد."

$quiet || info "پشتیبان تمام شد: $stamp"

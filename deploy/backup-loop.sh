#!/bin/sh
# ══════════════════════════════════════════════════════════════════════
#  حلقه پشتیبان شبانه داخل کانتینر backup.
#  هر دقیقه ساعت را با BACKUP_SCHEDULE مقایسه می‌کند (قالب cron ساده:
#  دقیقه ساعت روز ماه روزهفته — با * یا عدد).
#  خروجی: backups/medshop-YYYY-MM-DD-HHMM.sql.gz و آرشیو فایل‌های آپلودی.
#  پشتیبان‌های قدیمی‌تر از BACKUP_KEEP_DAYS روز پاک می‌شوند.
# ══════════════════════════════════════════════════════════════════════
set -eu

SCHEDULE="${BACKUP_SCHEDULE:-0 3 * * *}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"

field_matches() {
	# $1 = الگو، $2 = مقدار فعلی
	[ "$1" = "*" ] && return 0
	[ "$(printf '%s' "$1" | sed 's/^0*//;s/^$/0/')" = "$(printf '%s' "$2" | sed 's/^0*//;s/^$/0/')" ]
}

run_backup() {
	stamp="$(date +%Y-%m-%d-%H%M)"
	mkdir -p /backups
	echo "[backup] شروع پشتیبان $stamp"

	pg_dump --format=plain --no-owner --no-privileges \
		| gzip -9 > "/backups/db-$stamp.sql.gz.part"
	mv "/backups/db-$stamp.sql.gz.part" "/backups/db-$stamp.sql.gz"

	# همان چیدمان backup.sh: storage/app (فیش و چک) و public/files (تصاویر).
	if [ -d /data/storage/app ]; then
		tar -czf "/backups/files-$stamp.tar.gz.part" -C /data storage/app public/files
		mv "/backups/files-$stamp.tar.gz.part" "/backups/files-$stamp.tar.gz"
	fi

	find /backups -maxdepth 1 -type f -name '*.gz' -mtime "+$KEEP_DAYS" -delete
	echo "[backup] پایان پشتیبان $stamp"
}

# اگر اسکریپت با آرگومان once صدا زده شود، یک‌بار اجرا و خروج
if [ "${1:-}" = "once" ]; then
	run_backup
	exit 0
fi

echo "[backup] زمان‌بندی: $SCHEDULE — نگهداری: $KEEP_DAYS روز"
last_run=""
while true; do
	set -- $SCHEDULE
	now_min="$(date +%M)"; now_hour="$(date +%H)"
	now_dom="$(date +%d)"; now_mon="$(date +%m)"; now_dow="$(date +%w)"
	now_key="$(date +%Y%m%d%H%M)"

	if [ "$now_key" != "$last_run" ] \
		&& field_matches "$1" "$now_min" \
		&& field_matches "$2" "$now_hour" \
		&& field_matches "$3" "$now_dom" \
		&& field_matches "$4" "$now_mon" \
		&& field_matches "$5" "$now_dow"; then
		last_run="$now_key"
		run_backup || echo "[backup] خطا در پشتیبان‌گیری" >&2
	fi
	sleep 30
done

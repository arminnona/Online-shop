# ══════════════════════════════════════════════════════════════════════
#  توابع مشترک اسکریپت‌های install / update / backup / restore / bundle.
#  با `. deploy/lib.sh` بارگذاری می‌شود، خودش اجرا نمی‌شود.
# ══════════════════════════════════════════════════════════════════════

# shellcheck shell=bash

if [ -t 1 ]; then
	C_RESET=$'\033[0m'; C_BOLD=$'\033[1m'
	C_BLUE=$'\033[34m'; C_GREEN=$'\033[32m'
	C_YELLOW=$'\033[33m'; C_RED=$'\033[31m'
else
	C_RESET=''; C_BOLD=''; C_BLUE=''; C_GREEN=''; C_YELLOW=''; C_RED=''
fi

step() { printf '\n%s%s▸ %s%s\n' "$C_BOLD" "$C_BLUE" "$1" "$C_RESET"; }
info() { printf '%s  ✓%s %s\n' "$C_GREEN" "$C_RESET" "$1"; }
warn() { printf '%s  ⚠%s %s\n' "$C_YELLOW" "$C_RESET" "$1" >&2; }
die() { printf '%s  ✗ %s%s\n' "$C_RED" "$1" "$C_RESET" >&2; exit 1; }

# ─── docker ───────────────────────────────────────────────────────────

require_docker() {
	command -v docker >/dev/null 2>&1 || die "داکر نصب نیست."
	docker compose version >/dev/null 2>&1 || die "پلاگین docker compose نصب نیست."
	docker info >/dev/null 2>&1 || die "سرویس داکر اجرا نیست یا دسترسی ندارید."
}

compose_prod() { docker compose -f docker-compose.yml "$@"; }
compose_dev() { docker compose -f docker-compose.yml -f docker-compose.dev.yml "$@"; }

# آیا این دستور artisan وجود دارد؟ برای مرحله‌هایی که در فازهای بعد می‌آیند.
artisan_command_exists() {
	compose_prod exec -T api php artisan list --raw 2>/dev/null \
		| grep -qE "^$1(\s|\$)"
}

wait_for_api() {
	tries="${1:-60}"
	while [ "$tries" -gt 0 ]; do
		if compose_prod exec -T api php artisan inspire >/dev/null 2>&1; then
			info "API آماده است."
			return 0
		fi
		tries=$((tries - 1))
		sleep 2
	done
	die "API بالا نیامد. لاگ را ببینید: docker compose logs api"
}

# ─── کار با .env ──────────────────────────────────────────────────────

# مقدار یک کلید را از .env می‌خواند (خالی اگر نبود).
get_env() {
	[ -f .env ] || return 0
	sed -n "s/^$1=//p" .env | head -n 1
}

# مقدار یک کلید را در .env می‌گذارد؛ اگر کلید نبود، به آخر اضافه می‌کند.
set_env() {
	key="$1"; value="$2"
	[ -f .env ] || die "فایل .env وجود ندارد."

	# مقدار در sed تفسیر نشود
	escaped="$(printf '%s' "$value" | sed -e 's/[&|\]/\&/g')"

	if grep -qE "^$key=" .env; then
		sed -i.bak -E "s|^$key=.*|$key=$escaped|" .env && rm -f .env.bak
	else
		printf '%s=%s\n' "$key" "$value" >> .env
	fi
}

# ─── پرسش از کاربر ────────────────────────────────────────────────────

# ask "سؤال" "پیش‌فرض"
ask() {
	prompt="$1"; default="${2:-}"
	if [ -n "$default" ]; then
		printf '  %s [%s]: ' "$prompt" "$default" >&2
	else
		printf '  %s: ' "$prompt" >&2
	fi
	read -r answer || answer=''
	printf '%s' "${answer:-$default}"
}

ask_secret() {
	printf '  %s: ' "$1" >&2
	stty -echo 2>/dev/null || true
	read -r answer || answer=''
	stty echo 2>/dev/null || true
	printf '\n' >&2
	printf '%s' "$answer"
}

confirm() {
	printf '  %s [y/N]: ' "$1" >&2
	read -r answer || answer=''
	case "$answer" in
		[yY] | [yY][eE][sS]) return 0 ;;
		*) return 1 ;;
	esac
}

# ─── رمز تصادفی ───────────────────────────────────────────────────────

# رشته تصادفی امن با طول دلخواه، فقط حروف و رقم (تا در .env و URL امن باشد).
random_secret() {
	length="${1:-32}"
	LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c "$length"
}

# ۳۲ بایت تصادفی به base64، برای APP_KEY لاراول.
random_base64_32() {
	if command -v openssl >/dev/null 2>&1; then
		openssl rand -base64 32
	else
		head -c 32 /dev/urandom | base64
	fi
}

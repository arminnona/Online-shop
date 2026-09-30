#!/usr/bin/env bash
# ══════════════════════════════════════════════════════════════════════
#  بسته نصب آفلاین.
#  ایمیج‌ها را با `docker save` به یک فایل تبدیل می‌کند تا روی سروری که
#  به اینترنت خارج دسترسی ندارد با `docker load` بارگذاری شوند.
#
#  اجرا (روی ماشینی که اینترنت دارد):
#      ./bundle.sh
#  خروجی: bundle/medshop-<تاریخ>.tar.gz
#
#  روی سرور:
#      tar -xzf medshop-<تاریخ>.tar.gz && cd medshop-<تاریخ> && ./load.sh
# ══════════════════════════════════════════════════════════════════════
set -euo pipefail

cd "$(dirname "$0")"

# shellcheck source=deploy/lib.sh
. deploy/lib.sh

require_docker
[ -f .env ] || die "فایل .env وجود ندارد. اول ./install.sh یا make init را اجرا کنید."

stamp="$(date +%Y-%m-%d)"
name="medshop-$stamp"
out="bundle/$name"

project="$(get_env COMPOSE_PROJECT_NAME)"
project="${project:-medshop}"

step "ساخت ایمیج‌های production"
compose_prod build

step "گرفتن فهرست ایمیج‌ها"
# ایمیج‌های خود پروژه + ایمیج‌های پایه‌ای که compose می‌کشد
images="$(compose_prod config --images | sort -u)"
printf '%s\n' "$images" | sed 's/^/    /'

step "کشیدن ایمیج‌های پایه"
printf '%s\n' "$images" | while IFS= read -r image; do
	case "$image" in
		"$project"-*) continue ;;  # محلی ساخته شده، کشیدن ندارد
	esac
	docker pull "$image" >/dev/null && info "$image"
done

step "ذخیره ایمیج‌ها در فایل"
mkdir -p "$out"
# shellcheck disable=SC2086
docker save $images | gzip -6 > "$out/images.tar.gz"
info "$out/images.tar.gz ($(du -h "$out/images.tar.gz" | cut -f1))"

step "کپی فایل‌های لازم"
cp docker-compose.yml .env.example install.sh update.sh backup.sh restore.sh "$out/"
mkdir -p "$out/deploy"
cp -r deploy/. "$out/deploy/"
cp -r docs "$out/docs"

cat > "$out/load.sh" <<'LOADER'
#!/usr/bin/env bash
# ایمیج‌های بسته را روی این سرور بارگذاری می‌کند.
set -euo pipefail
cd "$(dirname "$0")"
echo "▸ بارگذاری ایمیج‌ها (چند دقیقه طول می‌کشد)"
gunzip -c images.tar.gz | docker load
echo "  ✓ ایمیج‌ها بارگذاری شدند."
echo "▸ حالا اجرا کنید: ./install.sh"
LOADER
chmod +x "$out/load.sh" "$out"/*.sh

step "بستن بسته"
tar -czf "bundle/$name.tar.gz" -C bundle "$name"
rm -rf "$out"

info "بسته آماده است: bundle/$name.tar.gz ($(du -h "bundle/$name.tar.gz" | cut -f1))"
info "روی سرور: tar -xzf $name.tar.gz && cd $name && ./load.sh && ./install.sh"

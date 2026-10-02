# ══════════════════════════════════════════════════════════════════════
#  دستورهای روزمره توسعه. روی ویندوز اگر make ندارید از dev.ps1 استفاده
#  کنید:  .\dev.ps1 up
# ══════════════════════════════════════════════════════════════════════
.DEFAULT_GOAL := help
SHELL := /bin/sh

DC      := docker compose -f docker-compose.yml -f docker-compose.dev.yml
DC_PROD := docker compose -f docker-compose.yml

.PHONY: help init up down restart logs ps build sh-api sh-web psql redis-cli \
        key migrate fresh seed test lint fix prod-up prod-down backup

help: ## نمایش همین راهنما
	@grep -hE '^[a-zA-Z_-]+:.*?## .*$$' $(MAKEFILE_LIST) \
		| awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-12s\033[0m %s\n", $$1, $$2}'

init: ## ساخت .env از .env.example (اگر نبود)
	@test -f .env || (cp .env.example .env && echo "‎.env ساخته شد. مقدارها را بازبینی کنید.")

up: init ## بالا آوردن همه سرویس‌ها در حالت dev
	$(DC) up -d --build
	@echo ""
	@echo "فروشگاه:  http://localhost:$$(grep -E '^CADDY_HTTP_PORT=' .env | cut -d= -f2)"
	@echo "‏API:       http://localhost:$$(grep -E '^API_PORT=' .env | cut -d= -f2)/api/v1/health"

down: ## خواباندن سرویس‌ها (داده‌ها می‌مانند)
	$(DC) down

restart: ## راه‌اندازی دوباره سرویس‌ها
	$(DC) restart

logs: ## دیدن لاگ زنده (make logs s=api برای یک سرویس)
	$(DC) logs -f $(s)

ps: ## وضعیت سرویس‌ها
	$(DC) ps

build: ## build دوباره ایمیج‌ها
	$(DC) build --no-cache

sh-api: ## ورود به کانتینر api
	$(DC) exec api sh

sh-web: ## ورود به کانتینر web
	$(DC) exec web sh

psql: ## اتصال به دیتابیس
	$(DC) exec postgres psql -U $$(grep -E '^POSTGRES_USER=' .env | cut -d= -f2) -d $$(grep -E '^POSTGRES_DB=' .env | cut -d= -f2)

redis-cli: ## اتصال به Redis
	$(DC) exec redis redis-cli

key: ## ساخت APP_KEY و نوشتن در .env
	$(DC) run --rm --no-deps api php artisan key:generate --show

migrate: ## اجرای migrationها
	$(DC) exec api php artisan migrate

fresh: ## پاک کردن و ساخت دوباره دیتابیس همراه داده نمونه
	$(DC) exec api php artisan migrate:fresh --seed

seed: ## ساخت داده نمونه
	$(DC) exec api php artisan db:seed

# تا وقتی پنل پیامک واقعی وصل نشده، SMS_DRIVER=log است و متن پیام در لاگ
# نوشته می‌شود. کد در دیتابیس هش شده نگه داشته می‌شود و از آنجا خواندنی
# نیست، پس لاگ تنها جایی است که کد خام دیده می‌شود.
otp: ## نمایش آخرین کد ورود پیامکی از لاگ (فقط در حالت SMS_DRIVER=log)
	@$(DC) exec -T api sh -c "grep -A3 '\[sms\]' storage/logs/laravel.log | tail -4"

test: ## تست بک‌اند و فرانت
	$(DC) exec api php artisan test
	$(DC) exec web npm run typecheck
	$(DC) exec web npm run lint

lint: ## بررسی سبک کد
	$(DC) exec api ./vendor/bin/pint --test
	$(DC) exec api ./vendor/bin/phpstan analyse --no-progress
	$(DC) exec web npm run lint

fix: ## اصلاح خودکار سبک کد
	$(DC) exec api ./vendor/bin/pint
	$(DC) exec web npm run lint -- --fix

prod-up: ## بالا آوردن در حالت production
	$(DC_PROD) up -d --build

prod-down: ## خواباندن حالت production
	$(DC_PROD) down

backup: ## پشتیبان فوری
	./backup.sh

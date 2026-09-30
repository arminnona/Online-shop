#!/bin/sh
# دیتابیس جداگانه تست. فقط بار اول که volume خالی است اجرا می‌شود.
# تست‌ها با RefreshDatabase این دیتابیس را پاک و از نو می‌سازند، پس
# نباید همان دیتابیس اصلی باشد.
set -eu

psql --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" <<-SQL
	SELECT 'CREATE DATABASE ${POSTGRES_DB}_test OWNER ${POSTGRES_USER}'
	WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '${POSTGRES_DB}_test')\gexec
SQL

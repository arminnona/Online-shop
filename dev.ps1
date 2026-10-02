# ══════════════════════════════════════════════════════════════════════
#  جایگزین make برای ویندوز.  مثال:  .\dev.ps1 up     .\dev.ps1 logs api
#
#  این فایل باید با BOM ذخیره شود. Windows PowerShell 5.1 فایل UTF-8 بدون
#  BOM را با کدپیج ANSI می‌خواند و آن وقت همه متن فارسی خراب می‌شود و
#  جایی که نباید، رشته‌ها بسته نمی‌شوند و کل اسکریپت parse نمی‌شود.
# ══════════════════════════════════════════════════════════════════════
param(
	[Parameter(Position = 0)][string]$Task = 'help',
	[Parameter(Position = 1, ValueFromRemainingArguments = $true)][string[]]$Rest
)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot

$dc     = @('compose', '-f', 'docker-compose.yml', '-f', 'docker-compose.dev.yml')
$dcProd = @('compose', '-f', 'docker-compose.yml')

function Get-EnvValue([string]$key) {
	if (-not (Test-Path .env)) { return $null }
	$line = Select-String -Path .env -Pattern "^$key=" | Select-Object -First 1
	if ($null -eq $line) { return $null }
	return ($line.Line -split '=', 2)[1].Trim()
}

function Initialize-EnvFile {
	if (-not (Test-Path .env)) {
		Copy-Item .env.example .env
		Write-Host '.env ساخته شد. مقدارها را بازبینی کنید.'
	}
}

switch ($Task) {
	'init'    { Initialize-EnvFile }
	'up' {
		Initialize-EnvFile
		& docker @dc up -d --build
		$http = Get-EnvValue 'CADDY_HTTP_PORT'
		$api  = Get-EnvValue 'API_PORT'
		Write-Host ''
		Write-Host "فروشگاه:  http://localhost:$http"
		Write-Host "API:       http://localhost:$api/api/v1/health"
	}
	'down'    { & docker @dc down }
	'restart' { & docker @dc restart }
	'logs'    { & docker @dc logs -f @Rest }
	'ps'      { & docker @dc ps }
	'build'   { & docker @dc build --no-cache }
	'sh-api'  { & docker @dc exec api sh }
	'sh-web'  { & docker @dc exec web sh }
	'psql'    { & docker @dc exec postgres psql -U (Get-EnvValue 'POSTGRES_USER') -d (Get-EnvValue 'POSTGRES_DB') }
	'redis'   { & docker @dc exec redis redis-cli }
	'key'     { & docker @dc run --rm --no-deps api php artisan key:generate --show }
	'migrate' { & docker @dc exec api php artisan migrate }
	'fresh'   { & docker @dc exec api php artisan migrate:fresh --seed }
	'seed'    { & docker @dc exec api php artisan db:seed }
	# تا وقتی پنل پیامک واقعی وصل نشده، SMS_DRIVER=log است و متن پیام در
	# لاگ نوشته می‌شود. کد در دیتابیس هش شده است و از آنجا خواندنی نیست،
	# پس لاگ تنها جایی است که کد خام دیده می‌شود.
	'otp' {
		$block = & docker @dc exec -T api sh -c "grep -A3 '\[sms\]' storage/logs/laravel.log | tail -4"
		if ([string]::IsNullOrWhiteSpace(($block -join ''))) {
			Write-Host 'هنوز پیامکی فرستاده نشده.'
		} else {
			$block | ForEach-Object { Write-Host $_ }
		}
	}
	'test' {
		& docker @dc exec api php artisan test
		& docker @dc exec web npm run typecheck
		& docker @dc exec web npm run lint
	}
	'lint' {
		& docker @dc exec api ./vendor/bin/pint --test
		& docker @dc exec api ./vendor/bin/phpstan analyse --no-progress
		& docker @dc exec web npm run lint
	}
	'fix' {
		& docker @dc exec api ./vendor/bin/pint
		& docker @dc exec web npm run lint -- --fix
	}
	'prod-up'   { & docker @dcProd up -d --build }
	'prod-down' { & docker @dcProd down }
	default {
		Write-Host 'دستورها:'
		@(
			'init      ساخت .env از .env.example',
			'up        بالا آوردن سرویس‌ها در حالت dev',
			'down      خواباندن سرویس‌ها',
			'restart   راه‌اندازی دوباره',
			'logs [s]  لاگ زنده',
			'ps        وضعیت سرویس‌ها',
			'build     build دوباره ایمیج‌ها',
			'sh-api    ورود به کانتینر api',
			'sh-web    ورود به کانتینر web',
			'psql      اتصال به دیتابیس',
			'redis     اتصال به Redis',
			'key       ساخت APP_KEY',
			'migrate   اجرای migrationها',
			'fresh     ساخت دوباره دیتابیس با داده نمونه',
			'seed      داده نمونه',
			'otp       آخرین کد ورود پیامکی از لاگ',
			'test      تست بک‌اند و فرانت',
			'lint      بررسی سبک کد',
			'fix       اصلاح خودکار سبک کد',
			'prod-up   بالا آوردن در حالت production',
			'prod-down خواباندن حالت production'
		) | ForEach-Object { Write-Host "  $_" }
	}
}

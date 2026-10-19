# اجرای تست بار با k6 داخل داکر.
#   .\loadtest\run.ps1 smoke
#   .\loadtest\run.ps1 load            (پیش‌فرض ۵۰ کاربر همزمان)
#   .\loadtest\run.ps1 stress 800      (سقف ۸۰۰ کاربر همزمان)
#   .\loadtest\run.ps1 spike 500
param(
	[ValidateSet('smoke', 'load', 'stress', 'spike', 'soak')][string]$Profile = 'load',
	[int]$Peak = 0,
	[string]$ApiUrl = 'http://host.docker.internal:18200',
	[string]$WebUrl = 'http://host.docker.internal:18280',
	[string]$SpoofIp = '1'
)
$ErrorActionPreference = 'Continue'  # k6 روی stderr لاگ می‌نویسد؛ نباید خطا حساب شود
$dir = $PSScriptRoot
New-Item -ItemType Directory -Force (Join-Path $dir 'results') | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
docker run --rm -i `
	-v "${dir}:/scripts" `
	-e PROFILE=$Profile -e PEAK_VUS=$Peak -e API_URL=$ApiUrl -e WEB_URL=$WebUrl -e SPOOF_IP=$SpoofIp `
	grafana/k6:latest run `
	--summary-export "/scripts/results/$Profile-$stamp.json" `
	/scripts/k6-shop.js

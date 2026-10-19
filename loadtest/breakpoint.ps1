# تست نقطهٔ شکست. k6 داخل شبکهٔ داکرِ خود استک اجرا می‌شود (بدون پورت‌فوروارد
# هاست که خودش گلوگاه می‌شد) و مصرف کانتینرها هر ۱۰ ثانیه در results ثبت می‌شود.
#   .\loadtest\breakpoint.ps1                      (سقف ۵۰۰۰ کاربر، ۱۵ دقیقه)
#   .\loadtest\breakpoint.ps1 -MaxVus 3000 -Ramp 10m
param(
	[int]$MaxVus = 5000,
	[string]$Ramp = '15m',
	[string]$Network = 'medshoplt-internal',
	[string]$Memory = '5g'
)
$ErrorActionPreference = 'Continue'
$dir = $PSScriptRoot
New-Item -ItemType Directory -Force (Join-Path $dir 'results') | Out-Null
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$statsFile = Join-Path $dir "results\breakpoint-$stamp-stats.txt"

# فهرست محصولات (برای SharedArray در k6)
node (Join-Path $dir 'catalog-snapshot.mjs')

# نمونه‌بردار مصرف CPU/RAM در پس‌زمینه
$sampler = Start-Job -ArgumentList $statsFile -ScriptBlock {
	param($f)
	while ($true) {
		"--- $(Get-Date -Format 'HH:mm:ss')" | Add-Content $f
		docker stats --no-stream --format '{{.Name}} cpu={{.CPUPerc}} mem={{.MemUsage}}' | Where-Object { $_ -match 'medshoplt|k6' } | Add-Content $f
		Start-Sleep -Seconds 10
	}
}

try {
	docker run --rm -i --name k6-breakpoint --network $Network --memory $Memory --ulimit nofile=1048576:1048576 `
		-v "${dir}:/scripts" `
		-e MAX_VUS=$MaxVus -e RAMP=$Ramp `
		grafana/k6:latest run /scripts/k6-breakpoint.js
}
finally {
	Stop-Job $sampler -ErrorAction SilentlyContinue
	Remove-Job $sampler -Force -ErrorAction SilentlyContinue
	Write-Host "مصرف منابع: $statsFile"
}

<?php

/**
 * واسط تلگرام برای هاست اشتراکی **خارج از ایران**.
 *
 * سرور اصلی (داخل ایران) به api.telegram.org نمی‌رسد؛ پس درخواست را به این
 * فایل می‌فرستد و این فایل همان درخواست را به تلگرام می‌رساند و جواب را برمی‌گرداند.
 *
 * نصب: README.md کنار همین فایل.
 *
 * امنیت:
 *   • بدون کلید درست (هدر X-Relay-Key) هیچ درخواستی رد نمی‌شود.
 *   • مقصد همیشه فقط api.telegram.org است؛ این فایل نمی‌تواند به جای دیگری
 *     درخواست بزند (جلوگیری از SSRF).
 *   • فقط مسیرهای /bot<توکن>/<متد> و /file/bot<توکن>/<فایل> مجازند.
 *   • توکن بات از این هاست رد می‌شود؛ هاست باید مال خودتان باشد.
 */

// ─── تنظیم: این مقدار را عوض کنید ───────────────────────────────────────
// یک رشتهٔ تصادفی بلند (مثلاً خروجی `openssl rand -hex 32`). همین مقدار را در
// .env سرور اصلی به صورت TELEGRAM_RELAY_KEY بگذارید.
$RELAY_KEY = 'CHANGE-ME-to-a-long-random-string';
// ─────────────────────────────────────────────────────────────────────────

const UPSTREAM = 'https://api.telegram.org';
const MAX_BODY_BYTES = 20 * 1024 * 1024; // ۲۰ مگابایت؛ سقف آپلود بات‌ها

function fail(int $code, string $message): void
{
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error_code' => $code, 'description' => $message]);
    exit;
}

if ($RELAY_KEY === 'CHANGE-ME-to-a-long-random-string' || strlen($RELAY_KEY) < 20) {
    fail(500, 'relay key is not configured');
}

$sent = $_SERVER['HTTP_X_RELAY_KEY'] ?? '';
if (! hash_equals($RELAY_KEY, $sent)) {
    fail(403, 'forbidden');
}

// مسیر تلگرام: از ?p= (قانون .htaccess)، یا PATH_INFO، یا REQUEST_URI.
$path = $_GET['p'] ?? ($_SERVER['PATH_INFO'] ?? '');
if ($path === '') {
    $uri = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: '';
    $dir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
    $path = $dir !== '' && strpos($uri, $dir) === 0 ? substr($uri, strlen($dir)) : $uri;
    $path = preg_replace('#^/relay\.php#', '', $path);
}
$path = '/' . ltrim($path, '/');

if (! preg_match('#^/(bot[0-9]+:[A-Za-z0-9_-]+/[A-Za-z]+|file/bot[0-9]+:[A-Za-z0-9_-]+/[A-Za-z0-9_./-]+)$#', $path) || strpos($path, '..') !== false) {
    fail(400, 'bad path');
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (! in_array($method, ['GET', 'POST'], true)) {
    fail(405, 'method not allowed');
}

$body = $method === 'POST' ? file_get_contents('php://input', false, null, 0, MAX_BODY_BYTES + 1) : '';
if ($body !== false && strlen($body) > MAX_BODY_BYTES) {
    fail(413, 'body too large');
}

$headers = [];
if (! empty($_SERVER['CONTENT_TYPE'])) {
    $headers[] = 'Content-Type: ' . $_SERVER['CONTENT_TYPE'];
}

$ch = curl_init(UPSTREAM . $path);
curl_setopt_array($ch, [
    CURLOPT_CUSTOMREQUEST => $method,
    CURLOPT_HTTPHEADER => $headers,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => 10,
    // getUpdates تا ۲۵ ثانیه منتظر می‌ماند؛ کمی بیشتر صبر می‌کنیم.
    CURLOPT_TIMEOUT => 50,
    CURLOPT_FOLLOWLOCATION => false,
]);
if ($method === 'POST') {
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
}

$response = curl_exec($ch);
if ($response === false) {
    $err = curl_error($ch);
    curl_close($ch);
    fail(502, 'upstream unreachable: ' . $err);
}

$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$type = (string) curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);

http_response_code($status > 0 ? $status : 502);
if ($type !== '') {
    header('Content-Type: ' . $type);
}
echo $response;

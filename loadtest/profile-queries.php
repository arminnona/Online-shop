<?php
// شمارش query و زمان هر endpoint، با فراخوانی مستقیم kernel (بدون شبکه).
//   docker cp loadtest/profile-queries.php medshoplt-api:/tmp/p.php; docker exec medshoplt-api php /tmp/p.php
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$cat = DB::table('categories')->where('is_active', true)->whereNotNull('parent_id')->value('slug');
$prod = DB::table('products')->where('status', 'active')->orderByDesc('id')->value('slug');
$pkg = DB::table('packages')->where('status', 'active')->orderByDesc('id')->value('slug');
$paths = [
    '/api/v1/shop/brand', '/api/v1/shop/home', '/api/v1/shop/categories', '/api/v1/shop/festival',
    "/api/v1/shop/categories/$cat", "/api/v1/shop/categories/$cat?sort=price_asc",
    '/api/v1/shop/products/'.rawurlencode($prod), '/api/v1/shop/products/'.rawurlencode($prod).'/reviews',
    '/api/v1/shop/packages/'.rawurlencode($pkg),
    '/api/v1/shop/search?q='.rawurlencode('ویلچر'), '/api/v1/shop/search/suggest?q='.rawurlencode('ماسک'),
    '/api/v1/shop/cheque', '/api/v1/shop/payment-info',
];
$kernel = app(Illuminate\Contracts\Http\Kernel::class);
foreach ($paths as $p) {
    foreach ([1, 2] as $round) {
        DB::flushQueryLog(); DB::enableQueryLog();
        $t = microtime(true);
        $req = Request::create($p, 'GET', [], [], [], ['REMOTE_ADDR' => '10.9.9.'.random_int(1, 250), 'HTTP_ACCEPT' => 'application/json']);
        $res = $kernel->handle($req);
        $ms = (microtime(true) - $t) * 1000;
        $q = DB::getQueryLog();
        $dbms = array_sum(array_column($q, 'time'));
        if ($round === 2) {
            printf("%-4d q  %6.1f ms (db %5.1f)  %d  %s  %dB\n", count($q), $ms, $dbms, $res->getStatusCode(), urldecode(substr($p, 14, 60)), strlen($res->getContent()));
            if (count($q) > 25) { $c = []; foreach ($q as $x) { $k = preg_replace('/\d+|\'[^\']*\'/', '?', $x['query']); $c[$k] = ($c[$k] ?? 0) + 1; } arsort($c); foreach (array_slice($c, 0, 3, true) as $k => $n) echo "      x$n ".substr($k, 0, 130)."\n"; }
        }
    }
}

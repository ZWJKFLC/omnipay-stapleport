<?php
declare(strict_types=1);

use Omnipay\Stapleport\Store;

require getenv('SP_AUTOLOAD') ?: dirname(__DIR__).'/vendor/autoload.php';

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
if ($_SERVER['REQUEST_METHOD'] !== 'GET' ||
    !preg_match('~^/pay/(checkout|status)/([a-f0-9]{48})/$~D', $_SERVER['REQUEST_URI'], $m)) {
    http_response_code(404);
    exit;
}
if ($m[1] === 'checkout') {
    header('Content-Type: text/html; charset=utf-8');
    readfile(__DIR__.'/checkout.html');
    exit;
}
header('Content-Type: application/json');
try {
    $store = new Store((string)getenv('SP_DB'), (string)getenv('SP_TREASURY'), getenv('SP_MODE') !== 'live');
    $path = getenv('SP_ORDER_GUARD');
    $guard = null;
    if ($path !== false && $path !== '') {
        if (!str_starts_with($path, '/') || !is_file($path) || !is_callable($guard = require $path)) {
            throw new RuntimeException('Invalid order guard');
        }
    }
    echo json_encode($store->view($m[2], $guard), JSON_THROW_ON_ERROR);
} catch (Throwable) {
    http_response_code(503);
    echo '{}';
}

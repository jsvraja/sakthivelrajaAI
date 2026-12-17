<?php
// Local dev only: php -S localhost:8099 tests/dev-router.php  (does what .htaccess does on Apache)
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/api/(.*)$#', $path, $m)) {
    $_GET['r'] = $m[1];
    chdir(dirname(__DIR__));
    require dirname(__DIR__) . '/api.php';
    return true;
}
if (preg_match('#^/(lib|vendor|tests|integrations|data)/|config\.php$#', $path)) { http_response_code(403); return true; }
return false;

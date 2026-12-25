<?php
// Local only, from the repository root: php -S localhost:8099 uzhavan/tests/dev-router.php
// Does what uzhavan/.htaccess does on Apache.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/uzhavan/api/([a-z]+)$#', $path, $m)) {
    $_GET['r'] = $m[1];
    require dirname(__DIR__) . '/api.php';
    return true;
}
if (preg_match('#^/uzhavan/((lib|tests)/|.*\.md$)#', $path)) { http_response_code(403); return true; }
return false;

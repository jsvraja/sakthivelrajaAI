<?php
// Local only, from the repository root: php -S localhost:8099 courses/tests/dev-router.php
// Does what courses/.htaccess does on Apache.
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('#^/courses/api/([a-z]+)$#', $path, $m)) {
    $_GET['r'] = $m[1];
    require dirname(__DIR__) . '/api.php';
    return true;
}
if (preg_match('#^/courses/((lib|tests)/|config\.sample\.php|.*\.md$)#', $path)) { http_response_code(403); return true; }
if ($path === '/admin/') { require dirname(__DIR__, 2) . '/admin/index.php'; return true; }
return false;

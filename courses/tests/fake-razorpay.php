<?php
// Stand-in for api.razorpay.com and Resend, used by run.php. Payments are read from FAKE_DIR/<order>.json.
$dir = getenv('FAKE_DIR');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path === '/emails') { // also stands in for Resend
    if (($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer re_good') { http_response_code(401); exit('{"message":"API key is invalid"}'); }
    file_put_contents("$dir/resend.txt", file_get_contents('php://input') . "\n", FILE_APPEND);
    exit('{"id":"test"}');
}
$body = json_decode((string) file_get_contents('php://input'), true);
header('Content-Type: application/json');
if (($_SERVER['PHP_AUTH_PW'] ?? '') !== 'test-key-secret') { http_response_code(401); exit('{"error":{"description":"Authentication failed"}}'); }
if ($path === '/orders') {
    $id = 'order_' . bin2hex(random_bytes(7));
    file_put_contents("$dir/$id.json", '[]');
    exit(json_encode(['id' => $id] + $body));
}
if (preg_match('#^/orders/(\w+)/payments$#', $path, $m)) {
    exit('{"entity":"collection","items":' . file_get_contents("$dir/$m[1].json") . '}');
}
if (preg_match('#^/payments/(\w+)/capture$#', $path, $m)) {
    foreach (glob("$dir/order_*.json") as $f) {
        $items = json_decode(file_get_contents($f), true);
        foreach ($items as &$p) {
            if ($p['id'] !== $m[1]) continue;
            $p['status'] = 'captured';
            file_put_contents($f, json_encode($items));
            exit(json_encode($p));
        }
    }
}
http_response_code(404);
echo '{"error":{"description":"Not found"}}';

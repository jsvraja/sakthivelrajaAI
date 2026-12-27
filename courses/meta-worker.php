<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/lib/MetaBooks.php';
require_once __DIR__.'/lib/Shop.php';
$dir = MetaBooks::dir();
$shop = new Shop(dirname($dir));
$cfg = require dirname($dir).'/meta-config.php';
$token = trim($cfg['token'] ?? '');
if (!$token || !extension_loaded('curl')) { fwrite(STDERR,"Missing Meta token or cURL\n"); exit(1); }
$lock = fopen($dir.'/.worker.lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) exit(1);
MetaBooks::drain($shop, static function(array $event) use ($token): bool {
    $payload = ['data'=>[$event]];
    $ch = curl_init('https://graph.facebook.com/v25.0/2561940687633370/events');
    curl_setopt_array($ch, [
        CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.$token],
        CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($payload,JSON_THROW_ON_ERROR),
        CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>3, CURLOPT_TIMEOUT=>8
    ]);
    $response = curl_exec($ch);
    $status = (int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    $body = is_string($response) ? json_decode($response,true) : null;
    if ($status !== 200 || ($body['events_received'] ?? null) !== 1) {
        error_log('MetaBooks: HTTP '.$status.' code '.(int)($body['error']['code'] ?? 0));
        return false;
    }
    echo "Meta accepted 1 event\n";
    return true;
});

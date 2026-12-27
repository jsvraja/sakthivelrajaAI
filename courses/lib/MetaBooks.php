<?php
declare(strict_types=1);

// Save opt-in context at order creation. Only the worker can dispatch paid orders.
// No API credentials in the web process. One private filesystem shared with CLI.
final class MetaBooks
{
    public static function dir(): string
    {
        $store = getenv('COURSE_STORE') ?: dirname((string) realpath(__DIR__ . '/..'), 2) . '/course-store';
        if (!is_dir($store)) throw new RuntimeException('Missing course store');
        $dir = $store . '/meta-events';
        if (!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) throw new RuntimeException('Queue unavailable');
        return $dir;
    }

    public static function write(string $path, array $row): void
    {
        $json = json_encode($row, JSON_THROW_ON_ERROR);
        $tmp = $path . '.tmp';
        if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) {
            throw new RuntimeException('Queue write failed');
        }
    }

    private static function file(array $order): string
    {
        if (!is_string($order['id'] ?? null) || $order['id'] === '') throw new RuntimeException('No id');
        return self::dir() . '/' . hash('sha256', $order['id']) . '.json';
    }

    public static function remember(array $order, string $book): void
    {
        if (($order['test'] ?? true) !== false) return;
        $ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 512);
        if (!$ua) return;
        $user = ['client_user_agent' => $ua];
        foreach (['fbp','fbc'] as $key) {
            $v = $_COOKIE['_' . $key] ?? '';
            if (is_string($v) && preg_match('/^fb\.\d+\.\d{10,16}\.[a-zA-Z0-9_.-]{1,450}$/D', $v)) $user[$key] = $v;
        }
        if (!isset($user['fbp']) && !isset($user['fbc'])) return;
        if (!preg_match('~^/(?:books|courses)/(?:[a-zA-Z0-9_-]+/)*$~D', $book)) $book = '/books/';
        $file = self::file($order);
        if (!file_exists($file)) self::write($file, [
            'order'=>$order['id'], 'created'=>time(), 'user'=>$user, 'source'=>'https://sakthivelraja.ai'.$book,
            'event_id'=>'book-'.bin2hex(random_bytes(16)),
            'amount'=>(int)$order['amount'], 'sku'=>(string)$order['product']
        ]);
    }

    public static function event(array $row, int $when): array
    {
        return ['event_name'=>'Purchase', 'event_id'=>$row['event_id'], 'event_time'=>$when,
            'action_source'=>'website', 'event_source_url'=>$row['source'], 'user_data'=>$row['user'],
            'custom_data'=>['value'=>$row['amount']/100, 'currency'=>'INR', 'content_type'=>'product',
              'content_ids'=>[$row['sku']], 'num_items'=>1]];
    }

    // One worker per store. Retain no browser identifiers after successful delivery.
    public static function drain(Shop $shop, callable $send): void
    {
        $dir = self::dir();
        foreach (glob($dir.'/*.json') ?: [] as $file) {
            try {

                $now = time();
                $row = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
                if ($now - $row['created'] > 604800) { unlink($file); continue; }
                if (($row['next'] ?? 0) > $now) continue;
                $order = $shop->order($row['order']);
                if (!$order) continue;
                if ($order['test'] !== false || $order['status'] === 'refunded') { unlink($file); continue; }
                if ($order['status'] !== 'paid' || !$order['paid_at'] || !$order['payment_id']) continue;
                if (self::file($order) !== $file || $row['sku'] !== $order['product'] ||
                    $row['amount'] !== $order['amount'] || $row['amount'] < 1) continue;
                $when = strtotime($order['paid_at']);
                if (!$when || $when > $now) continue;
                if ($now - $when >= 86400) { error_log('MetaBooks: delivery expired'); unlink($file); continue; }
                if ($send(self::event($row, $when))) {
                    unlink($file);
                    unset($row);
                    continue;
                }
                $row['attempt'] = 1 + ($row['attempt'] ?? 0);
                $row['next'] = $now + min(3600, 60 * (2 ** min(6,$row['attempt']-1)));
                self::write($file, $row);
                error_log('MetaBooks: retry scheduled');
            } catch (Throwable $e) { error_log('MetaBooks: queue processing error'); }
        }
        foreach (glob($dir.'/*.tmp') ?: [] as $tmp) if (filemtime($tmp) < time()-86400) unlink($tmp);
    }
}

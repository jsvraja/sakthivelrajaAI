<?php
// php courses/tests/admin.php : the admin page over HTTP with made-up orders and readers.
declare(strict_types=1);
require_once __DIR__ . '/../../sem/lib/Http.php';
require_once __DIR__ . '/../lib/Shop.php';

$tmp = sys_get_temp_dir() . '/admin-test-' . getmypid();
$store = "$tmp/store";
mkdir("$store/orders", 0777, true);
$base = 'http://127.0.0.1:' . (getenv('ADMIN_TEST_PORT') ?: '8197');
$failed = 0;
function check(string $what, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n";
    if (!$ok) $failed++;
}
function http(string $path, ?array $post = null, string $cookie = ''): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $cookie ? ["Cookie: book_admin=$cookie"] : []]);
    if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
    $raw = (string) curl_exec($ch);
    $n = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'head' => substr($raw, 0, $n), 'body' => substr($raw, $n)];
}
function password(string $p): void
{
    global $store;
    file_put_contents("$store/config.php", '<?php return ' . var_export(['ADMIN_PASSWORD' => $p], true) . ';');
}
function order(string $id, string $product, string $email, string $status, array $downloads = [], array $more = []): void
{
    global $store;
    file_put_contents("$store/orders/order_$id.json", json_encode($more + ['id' => "order_$id", 'product' => $product, 'amount' => Shop::PRODUCTS[$product]['regular'] * 100,
        'name' => "Name $id", 'email' => $email, 'test' => false, 'status' => $status, 'payment_id' => $status === 'created' ? null : "pay_$id",
        'created_at' => '2026-12-20T20:00:00+00:00', 'paid_at' => $status === 'created' ? null : '2026-12-20T20:01:00+00:00', 'emailed' => true, 'downloads' => $downloads]));
}

// opcache off: the password changes during the test and must be seen at once.
$log = ['file', "$tmp/server.log", 'a'];
$server = proc_open([PHP_BINARY, '-d', 'opcache.enable=0', '-S', substr($base, 7), '-t', dirname(__DIR__, 2), __DIR__ . '/dev-router.php'], [1 => $log, 2 => $log], $p, null, ['COURSE_STORE' => $store, 'TMPDIR' => $tmp] + getenv());
register_shutdown_function(fn() => proc_terminate($server));
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', (int) substr($base, 17)); $i++) usleep(100000);

check('closed without a password in the config', ($r = http('/admin/'))['status'] === 503 && !str_contains($r['body'], '<form'));
password('short');
check('and with one that is too short', http('/admin/', ['password' => 'short'])['status'] === 503);

order('AAAAAA1', 'claude-both', 'Asha@example.com', 'paid', ['claude-ta-1766900000' => 2, 'claude-ta-1766990000' => 1, 'claude-en-1766900000' => 1]);
order('AAAAAA2', 'bundle', 'asha@example.com', 'paid', ['ta-1766900000' => 4]);
order('AAAAAA3', 'job-ta', 'refund@example.com', 'refunded', ['job-ta-1766900000' => 5]);
order('AAAAAA4', 'job-ta', 'test@example.com', 'paid', ['job-ta-1766900000' => 7], ['test' => true]);
order('AAAAAA5', 'job-en', 'left@example.com', 'created', [], ['name' => '<script>alert(1)</script>']);
order('AAAAAA6', 'bundle', 'asha@example.com', 'created'); // tried again and paid
file_put_contents("$store/free-readers.csv", "\xEF\xBB\xBFreceived_ist,name,contact,language,page,source,book,wants_updates\n"
    . "\"2026-12-21 10:00\",மாலா,'+919876543210,ta,/x/,direct,your-own-ai,yes\n"
    . "\"2026-12-22 10:00\",மாலா,9876543210,ta,/x/,direct,sontha-kaniniyil-sontha-ai,yes\n"
    . "\"2026-12-23 10:00\",'=1+1,no@example.com,ta,/x/,direct,your-own-ai,no\n");

$secret = 'a long password 1';
password($secret);
$r = http('/admin/');
check('without a login only the password form is shown', $r['status'] === 200 && str_contains($r['body'], 'type="password"') && !str_contains($r['body'], 'example.com'));
check('it is not indexed or cached', str_contains($r['head'], 'noindex') && str_contains($r['head'], 'no-store'));
check('without a login no list can be downloaded', ($r = http('/admin/?export=buyers'))['status'] === 403 && !str_contains($r['body'], 'example.com'));
check('a wrong password is refused', ($r = http('/admin/', ['password' => 'wrong password 1']))['status'] === 403 && !str_contains($r['head'], 'book_admin='));
$r = http('/admin/', ['password' => $secret]);
preg_match('/book_admin=([^;]+);(.*)/', $r['head'], $m);
$cookie = $m[1] ?? '';
check('the right one logs in with a protected cookie', $r['status'] === 303 && str_contains($m[2], 'secure') && str_contains($m[2], 'HttpOnly') && str_contains($m[2], 'SameSite=Strict'));
[$until, $sig] = explode('.', $cookie) + ['', ''];
check('a cookie with a changed date is refused', !str_contains(http('/admin/', null, ($until + 1) . ".$sig")['body'], 'example.com'));
$past = (string) (time() - 5);
check('an expired one too', !str_contains(http('/admin/', null, "$past." . (new Shop($store))->adminSignature($past))['body'], 'example.com'));

$html = http('/admin/', null, $cookie)['body'];
$text = preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $html)));
$has = fn(string $s) => str_contains($text, $s);
check('totals: one buyer, two orders, no test or refund', $has('Book வாங்கியவர்கள் 1 2 orders') && $has('₹498'));
check('totals: 8 paid downloads', $has('Paid book downloads 8 '));
check('totals: one phone number written two ways is one reader', $has('Free book வாங்கியவர்கள் 2 3 முறை, 1 பேருக்கு'));
check('per book: revisions add up and a bundle counts for both books', $has('Claude Made Simple 2 1 4 Tamil PDF 3 · English PDF 1') && $has('AI Zero to Builder 1 1 4 Tamil PDF 4'));
check('per free book', $has('Your Own AI 2 2') && $has('சொந்தக் கணினியில் சொந்த AI 1 1'));
check('times are in India time', $has('2026-12-21 01:31'));
check('the unpaid list leaves out someone who paid later', $has('பணம் கட்டாமல் விட்டவர்கள் 1 '));
check('a name cannot run as code', !str_contains($html, '<script>alert') && str_contains($html, '&lt;script&gt;alert'));
check('contact links only for readers who want updates', str_contains($html, 'https://wa.me/919876543210') && !str_contains($html, 'mailto:no@example.com') && str_contains($html, 'mailto:Asha@example.com') && $has('no@example.com'));

$csv = function (string $list) use ($cookie) {
    $r = http("/admin/?export=$list", null, $cookie);
    return [$r, array_map(fn($l) => str_getcsv($l, ',', '"', ''), explode("\n", trim(substr($r['body'], 3))))];
};
[$r, $rows] = $csv('readers');
check('Excel: readers, Tamil safe, formulas harmless, phone readable', str_starts_with($r['body'], "\xEF\xBB\xBF") && str_contains($r['head'], 'attachment; filename="readers-') && count($rows) === 4 && $rows[1][1] === "'=1+1" && $rows[2][3] === '91 98765 43210' && $rows[2][1] === 'மாலா');
check('Excel: only those who want updates', count($rows = $csv('updates')[1]) === 3 && array_unique(array_column(array_slice($rows, 1), 5)) === ['yes']);
check('Excel: buyers', count($rows = $csv('buyers')[1]) === 5 && in_array('test', array_column($rows, 6), true));
check('Excel: unpaid', count($csv('unpaid')[1]) === 2);
check('an unknown list goes back to the page', http('/admin/?export=../config', null, $cookie)['status'] === 303);
$give = ['give' => '1', 'product' => 'job-ta', 'name' => 'John', 'email' => 'john@example.com', 'reference' => '$5 TX9'];
check('sending a link by hand needs a login', http('/admin/', $give)['status'] === 403 && !glob("$store/orders/order_hand*"));
check('and the files on the server', http('/admin/', $give, $cookie)['status'] === 409 && !glob("$store/orders/order_hand*"));
@mkdir("$store/files");
file_put_contents("$store/files/job-tamil.pdf", '%PDF-job');
check('and an email', http('/admin/', ['email' => 'x'] + $give, $cookie)['status'] === 422);
$r = http('/admin/', $give, $cookie);
preg_match('/given=(order_hand\w+)/', $r['head'], $m);
$given = (new Shop($store))->order($m[1] ?? 'order_missing');
$body = http('/admin/?given=' . ($m[1] ?? ''), null, $cookie)['body'];
check('a buyer who paid by hand gets a paid order for that book only', $r['status'] === 303 && $given['status'] === 'paid' && $given['amount'] === 0 && $given['payment_id'] === '$5 TX9' && (new Shop($store))->allows($given, 'job-ta') && !(new Shop($store))->allows($given, 'job-en'));
check('and the page shows the link', preg_match('#href="(/courses/api/access[^"]+)"#', $body, $m) === 1 && str_contains($body, 'john@example.com'));
check('logging out clears the cookie', str_contains(http('/admin/', ['logout' => '1'], $cookie)['head'], 'book_admin=deleted'));

password('another password 2');
check('a new password ends open logins', !str_contains(http('/admin/', null, $cookie)['body'], 'example.com'));
for ($i = 0; $i < 10; $i++) $last = http('/admin/', ['password' => 'guess ' . $i]);
check('guessing is stopped, even with the right password after that', $last['status'] === 429 && http('/admin/', ['password' => 'another password 2'])['status'] === 429);
unlink("$store/free-readers.csv");
array_map('unlink', glob("$store/orders/*"));
$until = (string) (time() + 100);
check('opens with no data yet', ($r = http('/admin/', null, "$until." . (new Shop($store))->adminSignature($until)))['status'] === 200 && str_contains($r['body'], 'இன்னும் யாரும் வாங்கவில்லை'));

echo $failed ? "\n$failed FAILED (server log: $tmp/server.log)\n" : "\nAll passed\n";
exit($failed ? 1 : 0);

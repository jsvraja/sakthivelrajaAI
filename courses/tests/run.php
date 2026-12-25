<?php
// php courses/tests/run.php : full purchase flow over HTTP against a stand-in for Razorpay.
// Set COURSE_BASE to test through a real Apache (so .htaccess is included); it must share COURSE_STORE etc.
declare(strict_types=1);
require_once __DIR__ . '/../../sem/lib/Http.php';
require_once __DIR__ . '/../lib/Razorpay.php';
require_once __DIR__ . '/../lib/Shop.php';

$tmp = sys_get_temp_dir() . '/course-test-' . getmypid();
$store = getenv('COURSE_STORE') ?: "$tmp/store";
$fake = getenv('FAKE_DIR') ?: "$tmp/fake";
$mail = getenv('MAIL_FILE') ?: "$tmp/mail.txt";
foreach ([$tmp, $store, "$store/files", $fake] as $d) if (!is_dir($d)) mkdir($d, 0777, true);
$base = getenv('COURSE_BASE') ?: '';
$procs = [];
if ($base === '') {
    file_put_contents("$tmp/sendmail.sh", "#!/bin/sh\ncat >> '$mail'\n");
    chmod("$tmp/sendmail.sh", 0755);
    $env = ['COURSE_STORE' => $store, 'FAKE_DIR' => $fake, 'COURSE_RAZORPAY_URL' => 'http://127.0.0.1:8198', 'COURSE_RESEND_URL' => 'http://127.0.0.1:8198/emails', 'TMPDIR' => $tmp] + getenv();
    $php = [PHP_BINARY, '-d', "sendmail_path=$tmp/sendmail.sh"];
    $log = ['file', "$tmp/server.log", 'a'];
    $procs[] = proc_open([...$php, '-S', '127.0.0.1:8198', __DIR__ . '/fake-razorpay.php'], [1 => $log, 2 => $log], $p1, null, $env);
    $procs[] = proc_open([...$php, '-S', '127.0.0.1:8199', '-t', dirname(__DIR__, 2), __DIR__ . '/dev-router.php'], [1 => $log, 2 => $log], $p2, null, $env);
    $base = 'http://127.0.0.1:8199';
    usleep(600000);
}
register_shutdown_function(function () use ($procs) { foreach ($procs as $p) proc_terminate($p); });

$failed = 0;
function check(string $what, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n";
    if (!$ok) $failed++;
}
function http(string $path, $body = null, array $headers = []): array
{
    global $base;
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '']);
    if ($body !== null) curl_setopt_array($ch, [CURLOPT_POSTFIELDS => is_string($body) ? $body : json_encode($body), CURLOPT_HTTPHEADER => ['Content-Type: application/json', ...$headers]]);
    $raw = (string) curl_exec($ch);
    $n = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $text = substr($raw, $n);
    return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'head' => substr($raw, 0, $n), 'body' => $text, 'json' => json_decode($text, true)];
}
function config(string $key = 'rzp_live_x', array $more = []): void
{
    global $store;
    file_put_contents("$store/config.php", '<?php return ' . var_export(['RAZORPAY_KEY_ID' => $key, 'RAZORPAY_KEY_SECRET' => 'test-key-secret',
        'RAZORPAY_WEBHOOK_SECRET' => 'hook-secret', 'TEST_CODE' => 'letmein'] + $more, true) . ';');
    if (function_exists('opcache_invalidate')) opcache_invalidate("$store/config.php", true);
    sleep(3); // longer than PHP's file cache, so the server sees the new config
}
function buy(string $product, string $email = 'buyer@example.com', array $more = []): array
{
    return http('/courses/api/order', ['product' => $product, 'name' => 'Test Buyer', 'email' => $email] + $more);
}
function payments(string $order, array ...$items): void
{
    global $fake;
    file_put_contents("$fake/$order.json", json_encode($items));
}
function pay(string $order, int $amount, string $status = 'captured', string $currency = 'INR'): array
{
    return ['id' => 'pay_' . substr($order, 6), 'order_id' => $order, 'amount' => $amount, 'currency' => $currency, 'status' => $status];
}
function verify(string $order, ?string $signature = null): array
{
    $pay = 'pay_' . substr($order, 6);
    return http('/courses/api/verify', ['order_id' => $order, 'payment_id' => $pay, 'signature' => $signature ?? hash_hmac('sha256', "$order|$pay", 'test-key-secret')]);
}
function hook(string $order, ?string $signature = null): array
{
    $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['order_id' => $order]]]]);
    return http('/courses/api/webhook', $body, ['X-Razorpay-Signature: ' . ($signature ?? hash_hmac('sha256', $body, 'hook-secret'))]);
}
function mails(string $to): int
{
    global $mail;
    clearstatcache();
    return is_file($mail) ? preg_match_all('/^To: ' . preg_quote($to, '/') . '/m', (string) file_get_contents($mail)) : 0;
}

$root = dirname(__DIR__, 2);
$price = Shop::LAUNCH_OFFER ? 'launch' : 'regular';
foreach (Shop::BOOKS as $url => $title) {
    $want = array_map(fn($p) => (string) $p[$price], array_filter(Shop::PRODUCTS, fn($p) => in_array($p['book'], [$url, null], true)));
    foreach (['', 'ta/'] as $lang) {
        $html = file_get_contents("$root$url{$lang}index.html");
        preg_match_all('/name="product" value="([\w-]+)" data-price="(\d+)"/', $html, $m);
        check("$url$lang shows the prices that are charged", array_combine($m[1], $m[2]) === $want);
        preg_match_all('/"price": (\d+)/', $html, $m);
        check("$url$lang tells Google the same prices", $m[1] === array_values(array_diff_key($want, ['bundle' => 0])));
        preg_match('#href="' . $url . $lang . '" data-from="(\d+)"#', file_get_contents("$root/books/{$lang}index.html"), $m);
        check("/books/$lang lists $title with its lowest price", ($m[1] ?? '') === min($want));
    }
}

$c = http('/courses/api/config');
check('without config the shop is closed', $c['status'] === 200 && $c['json']['open'] === false);
check('without config an order is refused', buy('en')['status'] === 409);

config();
check('without the PDFs the shop stays closed', http('/courses/api/config')['json']['open'] === false);
file_put_contents("$store/files/english.pdf", "%PDF-english\n" . str_repeat('e', 5000));
file_put_contents("$store/files/tamil.pdf", "%PDF-tamil\n" . str_repeat('t', 5000));
check('with keys and PDFs it opens at 149 / 149 / 199', http('/courses/api/config')['json']['offers'] === ['ta' => 149, 'en' => 149, 'both' => 199]);

check('bad email refused', buy('en', 'nope')['status'] === 422);
check('unknown product refused', buy('free')['status'] === 409);
$o = buy('en', more: ['amount' => 1]);
$id = $o['json']['order_id'] ?? '';
check('the server sets the price, not the browser', $o['json']['amount'] === 14900);
check('order response holds no secret and no link', !preg_match('/secret|access|download/', $o['body']));

$bad = http("/courses/api/download?order=$id&key=" . str_repeat('0', 64) . '&file=en');
check('unpaid: guessed link refused', $bad['status'] === 403 && !str_contains($bad['body'], '%PDF'));
$shop = new Shop($store);
$key = $shop->token($shop->order($id));
$link = "/courses/api/download?order=$id&key=$key&file=en";
check('unpaid: even a correctly signed link is refused', http($link)['status'] === 403);
check('forged signature refused', verify($id, str_repeat('a', 64))['status'] === 403);
check('valid signature but no payment at Razorpay: not paid', verify($id)['json'] === ['paid' => false]);
payments($id, pay($id, 14900, 'failed'));
check('failed payment: not paid', verify($id)['json'] === ['paid' => false]);
payments($id, pay($id, 100));
check('too small a payment: not paid', verify($id)['json'] === ['paid' => false]);
payments($id, pay($id, 14900, 'captured', 'USD'));
check('wrong currency: not paid', verify($id)['json'] === ['paid' => false]);
check('still locked after all that', http($link)['status'] === 403);

payments($id, pay($id, 14900, 'authorized'));
$v = verify($id);
check('authorized payment is captured and accepted', ($v['json']['paid'] ?? false) === true);
check('access page opens and lists only the bought edition', ($p = http($v['json']['url']))['status'] === 200 && str_contains($p['body'], 'Download English PDF') && !str_contains($p['body'], 'Tamil PDF'));
$d = http($link);
check('paid: PDF arrives whole', $d['status'] === 200 && $d['body'] === file_get_contents("$store/files/english.pdf"));
check('PDF is an uncached attachment', str_contains($d['head'], 'attachment; filename="AI-Zero-to-Builder-English.pdf"') && str_contains($d['head'], 'no-store'));
check('the other edition stays locked', http(str_replace('file=en', 'file=ta', $link))['status'] === 403);
check('nor does it open another book', http(str_replace('file=en', 'file=claude-en', $link))['status'] === 403);
check('file names cannot be injected', http(str_replace('file=en', 'file=../', $link))['status'] === 403);
check('one mail to the buyer, one to the seller', mails('buyer@example.com') === 1 && mails('hello@sakthivelraja.ai') === 1);
verify($id);
hook($id);
check('repeated confirmations send no second mail', mails('buyer@example.com') === 1);

$id2 = buy('both', 'closed@example.com')['json']['order_id'];
payments($id2, pay($id2, 19900));
check('webhook with a wrong signature refused', hook($id2, 'nope')['status'] === 400 && $shop->order($id2)['status'] === 'created');
check('browser closed: webhook marks it paid and mails the link', hook($id2)['status'] === 200 && $shop->order($id2)['status'] === 'paid' && mails('closed@example.com') === 1);
check('webhook for an unknown order is ignored', hook('order_unknown123')['status'] === 200);
$k2 = $shop->token($shop->order($id2));
check('combo opens both files', http("/courses/api/download?order=$id2&key=$k2&file=en")['status'] === 200 && http("/courses/api/download?order=$id2&key=$k2&file=ta")['status'] === 200);
check('a link for one order does not open another', http("/courses/api/download?order=$id2&key=$key&file=en")['status'] === 403);

http('/courses/api/resend', ['email' => 'CLOSED@example.com']);
check('"Already paid?" mails the link again', mails('closed@example.com') === 2);
check('and says the same for strangers', http('/courses/api/resend', ['email' => 'x@example.com'])['json'] === ['ok' => true] && mails('x@example.com') === 0);
$id3 = buy('ta', 'late@example.com')['json']['order_id'];
payments($id3, pay($id3, 14900));
http('/courses/api/resend', ['email' => 'late@example.com']);
check('"Already paid?" finds a payment every other step missed', mails('late@example.com') === 1);

check('a book without its PDFs is not sold', buy('claude-en')['status'] === 409);
file_put_contents("$store/files/claude-english.pdf", '%PDF-claude-english');
file_put_contents("$store/files/claude-tamil.pdf", '%PDF-claude-tamil');
check('second book goes on sale once its PDFs are there', array_slice(http('/courses/api/config')['json']['offers'], 3) === ['claude-ta' => 149, 'claude-en' => 149, 'claude-both' => 199, 'bundle' => 299]);
$o = buy('claude-both', 'claude@example.com')['json'];
$idc = $o['order_id'];
payments($idc, pay($idc, $o['amount']));
$p = http(verify($idc)['json']['url']);
check('its download page names the right book', $o['amount'] === 19900 && str_contains($p['body'], 'Claude Made Simple') && !str_contains($p['body'], 'AI Zero to Builder'));
$kc = $shop->token($shop->order($idc));
$d = http("/courses/api/download?order=$idc&key=$kc&file=claude-ta");
check('and sends the right file under the right name', $d['body'] === '%PDF-claude-tamil' && str_contains($d['head'], 'filename="Claude-Made-Simple-Tamil.pdf"'));
check('its buyer cannot open the first book', http("/courses/api/download?order=$idc&key=$kc&file=ta")['status'] === 403);
check('its mail names the right book', preg_match('/^To: claude@example\.com\R(?:.+\R)*?Subject: Your download: Claude Made Simple/m', (string) file_get_contents($mail)) === 1);
$o = buy('bundle', 'bundle@example.com')['json'];
$idb = $o['order_id'];
payments($idb, pay($idb, $o['amount']));
$p = http(verify($idb)['json']['url'])['body'];
$kb = $shop->token($shop->order($idb));
$got = array_map(fn($f) => http("/courses/api/download?order=$idb&key=$kb&file=$f")['status'], array_keys(Shop::FILES));
check('the bundle costs 299 and opens all four files', $o['amount'] === 29900 && $got === [200, 200, 200, 200]);
check('its download page tells the books apart', str_contains($p, 'Download AI Zero to Builder Tamil PDF') && str_contains($p, 'Download Claude Made Simple Tamil PDF'));

for ($i = 0; $i < Shop::MAX_DOWNLOADS; $i++) $last = http($link);
check('download limit holds', $last['status'] === 429);
file_put_contents("$store/files/english.pdf", '%PDF-english revised');
touch("$store/files/english.pdf", time() + 60);
sleep(3);
check('a new revision downloads from the old link without paying again', ($d = http($link))['status'] === 200 && $d['body'] === '%PDF-english revised');
check('download page shows when the file was updated', str_contains(http($v['json']['url'])['body'], 'English PDF updated ' . (new DateTime('@' . (time() + 60)))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('j F Y')));

payments($id2, pay($id2, 19900, 'refunded'));
hook($id2);
check('a refund closes the link', http("/courses/api/download?order=$id2&key=$k2&file=en")['status'] === 403);

config('rzp_test_x');
check('test keys: closed to the public', http('/courses/api/config')['json']['open'] === false && buy('en')['status'] === 409);
check('test keys: open with the code', http('/courses/api/config?test=letmein')['json']['test'] === true);
$id4 = buy('en', 'tester@example.com', ['test' => 'letmein'])['json']['order_id'];
payments($id4, pay($id4, 14900));
$url = verify($id4)['json']['url'];
check('test purchase opens during testing', http($url)['status'] === 200);
config();
check('test purchase stops working once live', http($url)['status'] === 403);

config('rzp_live_x', ['RESEND_API_KEY' => 're_good', 'SELLER_EMAIL' => 'owner@example.com']);
$id5 = buy('en', 'resend@example.com')['json']['order_id'];
payments($id5, pay($id5, 14900));
verify($id5);
$sent = array_map(fn($l) => json_decode($l, true), file("$fake/resend.txt", FILE_IGNORE_NEW_LINES));
check('with a Resend key, buyer and seller mails go through Resend', array_merge(...array_column($sent, 'to')) === ['resend@example.com', 'owner@example.com'] && mails('resend@example.com') === 0);
check('Resend mail: domain sender, replies to the seller, working link', str_contains($sent[0]['from'], '<hello@sakthivelraja.ai>') && $sent[0]['reply_to'] === 'owner@example.com' && str_contains($sent[0]['text'], $shop->accessUrl($shop->order($id5))));
config('rzp_live_x', ['RESEND_API_KEY' => 're_bad']);
$id6 = buy('en', 'fallback@example.com')['json']['order_id'];
payments($id6, pay($id6, 14900));
verify($id6);
check('if Resend refuses, the hosting server sends the mail', mails('fallback@example.com') === 1);

// The enquiry form (api/lead.php) shares the mail setup and the private folder.
function lead(array $fields): array
{
    global $base;
    $ch = curl_init("$base/api/lead.php");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_HTTPHEADER => ['Accept: application/json']]);
    $json = json_decode((string) curl_exec($ch), true);
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), $json];
}
$leads = fn() => array_map(fn($l) => str_getcsv($l, ',', '"', ''), file("$store/leads.csv", FILE_IGNORE_NEW_LINES));
check('lead: saved even when Resend refuses the mail', lead(['name' => 'Ravi', 'contact' => '9876543210', 'business' => '=1+1'])[1] === ['ok' => true] && ($r = $leads()[1])[1] === 'Ravi' && $r[3] === "'=1+1" && end($r) === 'server');
check('lead: needs a real phone number or email', lead(['name' => 'Ravi', 'contact' => '123'])[0] === 422 && count($leads()) === 2);
check('lead: bots that fill the hidden field are ignored', lead(['name' => 'Bot', 'contact' => 'b@example.com', 'website' => 'x'])[0] === 200 && count($leads()) === 2);
config('rzp_live_x', ['RESEND_API_KEY' => 're_good', 'SELLER_EMAIL' => 'owner@example.com']);
lead(['name' => "சக்தி\r\nBcc: z@example.com", 'contact' => 'customer@example.com']);
$m = json_decode((string) array_slice(file("$fake/resend.txt"), -1)[0], true);
check('lead: mailed to SELLER_EMAIL through Resend, reply goes to the customer', $m['to'] === ['owner@example.com'] && $m['reply_to'] === 'customer@example.com' && $m['subject'] === 'New lead: சக்தி Bcc: z@example.com' && ($all = $leads()) && end($all)[8] === 'resend');
rename("$store/leads.csv", "$store/kept.csv");
mkdir("$store/leads.csv"); // makes saving fail
check('lead: still accepted when only Resend works', lead(['name' => 'A', 'contact' => 'a@example.com'])[0] === 200);
config('rzp_live_x', ['RESEND_API_KEY' => 're_bad']);
check('lead: visitor is told when neither works', lead(['name' => 'A', 'contact' => 'a@example.com'])[0] === 500);

foreach (['config.sample.php', 'lib/Shop.php', 'tests/run.php', 'README.md'] as $f) check("$f is not served", http("/courses/$f")['status'] === 403);
echo $failed ? "\n$failed FAILED\n" : "\nAll passed\n";
exit($failed ? 1 : 0);

<?php
// php courses/tests/run.php : full purchase flow over HTTP against a stand-in for Razorpay.
// Set COURSE_BASE to test through a real Apache (so .htaccess is included); it must share COURSE_STORE etc.
declare(strict_types=1);
require_once __DIR__ . '/../../sem/lib/Http.php';
require_once __DIR__ . '/../lib/Razorpay.php';
require_once __DIR__ . '/../lib/Shop.php';
require_once __DIR__ . '/../lib/FakeEntry.php';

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
function buy(string $product, string $email = 'buyer@mail.sakthivelraja.ai', array $more = []): array
{
    return http('/courses/api/order', ['product' => $product, 'name' => 'Meena R', 'email' => $email] + $more);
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
/** What Razorpay posts from inside the Instagram and Facebook apps: a form, not JSON. */
function callback(array $form): array
{
    global $base;
    $ch = curl_init("$base/courses/api/callback");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_PROXY => '', CURLOPT_POSTFIELDS => http_build_query($form)]);
    $raw = (string) curl_exec($ch);
    preg_match('/^Location: (\S+)/mi', $raw, $m);
    return ['status' => curl_getinfo($ch, CURLINFO_RESPONSE_CODE), 'to' => $m[1] ?? '', 'body' => $raw];
}
function paidForm(string $order): array
{
    $pay = 'pay_' . substr($order, 6);
    return ['razorpay_order_id' => $order, 'razorpay_payment_id' => $pay, 'razorpay_signature' => hash_hmac('sha256', "$order|$pay", 'test-key-secret')];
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
// A book whose Tamil page has an address of its own: the Tamil list links to that page.
$listed = ['/books/your-own-ai/' => ['ta/' => '/books/sontha-kaniniyil-sontha-ai/']];
foreach (Shop::BOOKS as $url => $title) {
    $own = array_filter(Shop::PRODUCTS, fn($p) => $p['book'] === $url);
    $files = array_merge(...array_values(array_column($own, 'files')));
    $sold = $own + array_filter(Shop::PRODUCTS, fn($p) => $p['book'] === null && array_intersect($p['files'], $files)); // and its bundles
    $want = array_map(fn($p) => (string) $p[$price], $sold);
    foreach (['', 'ta/'] as $lang) {
        $page = is_file("$root$url{$lang}index.html") ? "$url$lang" : $url; // a Tamil-only book has one page
        $html = file_get_contents("$root{$page}index.html");
        preg_match_all('/name="product" value="([\w-]+)" data-price="(\d+)"/', $html, $m);
        check("$page shows the prices that are charged", array_combine($m[1], $m[2]) === $want);
        preg_match('/data-price="(\d+)"[^>]* checked>/', $html, $c);
        preg_match('#<button type="submit" class="btn btn-solid" disabled>(.*?)</button>#', $html, $b);
        check("$page starts with the chosen edition's price on the button", preg_match('/₹(\d+)/u', strip_tags($b[1] ?? ''), $b) === 1 && $b[1] === ($c[1] ?? ''));
        preg_match_all('/"price": ([1-9]\d*)/', $html, $m); // a free edition is listed at 0
        check("$page tells Google the same prices", $m[1] === array_values(array_map(fn($p) => (string) $p[$price], $own)));
        $list = file_get_contents("$root/books/{$lang}index.html");
        preg_match('#href="' . ($listed[$url][$lang] ?? $page) . '"[^>]* data-from="(\d+)"#', $list, $m);
        check("/books/$lang lists $title with its lowest price", ($m[1] ?? '') === min($want));
        foreach ($own as $p) if (isset($p['launch_until'])) {
            $end = date('Y-m-d', strtotime($p['launch_until'] . ' +1 day')) . 'T00:00:00+05:30';
            foreach ([$page => $html, "/books/$lang" => $list, "/$lang" => file_get_contents("$root/{$lang}index.html")] as $where => $h) {
                preg_match_all('/data-until="([^"]*)"/', $h, $m);
                check("$where changes the printed price of $title on the right day", array_unique($m[1]) === [$end] && preg_match("/data-then=\"[^\"]*₹{$p['regular']}\\b/u", $h) === 1);
            }
        }
    }
}
$ist = fn(string $t) => strtotime("$t +05:30");
check('launch price holds to the last minute of 15 January, India time', Shop::price('shop-ta', $ist('2026-12-25 12:00')) === 49 && Shop::price('shop-ta', $ist('2027-01-15 23:59:59')) === 49);
check('and the regular price starts on 16 January', Shop::price('shop-ta', $ist('2027-01-16 00:00')) === 199 && Shop::price('shop-ta', $ist('2027-06-01 00:00')) === 199);
check('the job search book moves from 49 to 149 at the same moment', Shop::price('job-ta', $ist('2027-01-15 23:59:59')) === 49 && Shop::price('job-en', $ist('2027-01-15 23:59:59')) === 49 && Shop::price('job-ta', $ist('2027-01-16 00:00')) === 149 && Shop::price('job-en', $ist('2027-01-16 00:00')) === 149);
check('the video book moves from 49 to 149 at the same moment', Shop::price('video-ta', $ist('2027-01-15 23:59:59')) === 49 && Shop::price('video-en', $ist('2027-01-15 23:59:59')) === 49 && Shop::price('video-ta', $ist('2027-01-16 00:00')) === 149 && Shop::price('video-en', $ist('2027-01-16 00:00')) === 149);
check('the toolkit moves from 1 to 499 at the same moment', Shop::price('toolkit', $ist('2027-01-15 23:59:59')) === 1 && Shop::price('toolkit', $ist('2027-01-16 00:00')) === 499);
check('other books keep their price after that', Shop::price('claude-ta', $ist('2027-01-16 00:00')) === 149 && Shop::price('bundle', $ist('2027-01-16 00:00')) === 299);

foreach (['test', 'Test', 'TEST 1', 'test123', 'testing', 'Test User', 'test sakthi', 'example', 'Example Name', 'Sample', 'demo', 'dummy', 'abc', 'xyz',
    'asdf', 'asdfgh', 'qwerty', 'asdasd', 'aaaa', '12345', '...', 'your name', 'first last', 'டெஸ்ட்', 'சோதனை', 'உங்கள் பெயர்'] as $n) check("fake name: $n", FakeEntry::name($n));
foreach (['A', 'S', 'Vi', 'My', 'Om', 'R. K.', 'Raj', 'Abi', 'Sakthi', 'Meena R', "D'Souza", 'Testa', 'Demi', 'Fakeer', 'Fakhruddin', 'Aadhi', 'SSS', 'Ng', 'Ramesh Test',
    'Kumar ABC Traders', 'Namitha', 'Asha 2', 'Dr. Anbu', 'அ', 'ரா', 'மு. கவின்', 'அபி', 'சக்திவேல் ராஜா', 'செல்வி', 'रवि', '李'] as $n) check("real name: $n", !FakeEntry::name($n));
foreach (['test@test.com', 'test@gmail.com', 'Test123@gmail.com', 'testing@yahoo.com', 'example@gmail.com', 'raja@example.com', 'a@b.com', 'abc@gmail.com', 'abc123@yahoo.com',
    'abcd1234@gmail.com', 'xyz@xyz.com', 'asdf@asdf.com', 'asdfgh@gmail.com', 'raja@gmail.com', 'yourname@gmail.com', 'me@site.test', 'sample@mail.com'] as $m) check("fake email: $m", FakeEntry::email($m));
foreach (['sakthi@gmail.com', 'r.kumar@gmail.com', 'raj@yahoo.com', 'a@zoho.in', 'abc2004@yahoo.com', 'abcstores@gmail.com', 'info@test-lab.in', 'info@abc.co.in', 'admin@textiles.in',
    'sakthi+test@gmail.com', 'testamentraj@gmail.com', 'meena123@gmail.com', 'demetrius@outlook.com', 'user@company.com'] as $m) check("real email: $m", !FakeEntry::email($m));
foreach (['9999999999', '+91 99999 99999', '0000000000', '1234567890', '+91 1234567890', '9876543210', '09876543210', '0123456789', '123456789012'] as $p) check("fake phone: $p", FakeEntry::phone($p));
foreach (['9843012345', '+91 98430 12345', '09843012345', '9999999990', '9898989898', '9000000001', '044 2345 6789', '1123456789', '+1 415 555 2671', '+65 9123 4567 00'] as $p) check("real phone: $p", !FakeEntry::phone($p));

$c = http('/courses/api/config');
check('without config the shop is closed', $c['status'] === 200 && $c['json']['open'] === false);
check('without config an order is refused', buy('en')['status'] === 409);

config();
check('without the PDFs the shop stays closed', http('/courses/api/config')['json']['open'] === false);
file_put_contents("$store/files/english.pdf", "%PDF-english\n" . str_repeat('e', 5000));
file_put_contents("$store/files/tamil.pdf", "%PDF-tamil\n" . str_repeat('t', 5000));
check('with keys and PDFs it opens at 149 / 149 / 199', http('/courses/api/config')['json']['offers'] === ['ta' => 149, 'en' => 149, 'both' => 199]);

check('bad email refused', buy('en', 'nope')['status'] === 422);
$r = http('/courses/api/order', ['product' => 'en', 'name' => 'test', 'email' => 'meena@mail.sakthivelraja.ai']);
check('fake name refused before payment', $r['status'] === 422 && $r['json']['field'] === 'name' && $r['json']['fake'] === true);
$r = buy('en', 'example@gmail.com');
check('fake email refused before payment', $r['status'] === 422 && $r['json']['field'] === 'email' && !glob("$store/orders/*.json"));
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
check('one mail to the buyer, one to the seller', mails('buyer@mail.sakthivelraja.ai') === 1 && mails('hello@sakthivelraja.ai') === 1);

$idi = buy('en', 'insta@mail.sakthivelraja.ai')['json']['order_id'];
$r = callback(['razorpay_signature' => str_repeat('a', 64)] + paidForm($idi));
check('in-app browser: forged signature refused', $r['status'] === 403 && $r['to'] === '' && $shop->order($idi)['status'] === 'created');
$r = callback(paidForm($idi));
check('in-app browser: not paid at Razorpay, so no download link', $r['status'] === 200 && $r['to'] === '' && !str_contains($r['body'], 'key=') && str_contains($r['body'], 'being confirmed'));
payments($idi, pay($idi, 14900));
$r = callback(paidForm($idi));
check('in-app browser: a paid order opens the download page', $r['status'] === 303 && str_starts_with($r['to'], '/courses/api/access?') && str_contains(http($r['to'])['body'], 'Download English PDF'));
$r = callback(['error' => ['code' => 'BAD_REQUEST_ERROR', 'metadata' => json_encode(['order_id' => $idi, 'payment_id' => 'pay_x'])]]);
check('in-app browser: a failed payment leads back to the book', $r['status'] === 200 && str_contains($r['body'], 'href="/courses/ai-zero-to-builder/#buy"') && !str_contains($r['body'], 'key='));
check('in-app browser: callback opened by hand goes to the books page', callback([])['to'] === '/books/' && callback(['error' => 'x', 'razorpay_order_id' => ['a']])['status'] === 200);
verify($id);
hook($id);
check('repeated confirmations send no second mail', mails('buyer@mail.sakthivelraja.ai') === 1);

$id2 = buy('both', 'closed@mail.sakthivelraja.ai')['json']['order_id'];
payments($id2, pay($id2, 19900));
check('webhook with a wrong signature refused', hook($id2, 'nope')['status'] === 400 && $shop->order($id2)['status'] === 'created');
check('browser closed: webhook marks it paid and mails the link', hook($id2)['status'] === 200 && $shop->order($id2)['status'] === 'paid' && mails('closed@mail.sakthivelraja.ai') === 1);
check('webhook for an unknown order is ignored', hook('order_unknown123')['status'] === 200);
$k2 = $shop->token($shop->order($id2));
check('combo opens both files', http("/courses/api/download?order=$id2&key=$k2&file=en")['status'] === 200 && http("/courses/api/download?order=$id2&key=$k2&file=ta")['status'] === 200);
check('a link for one order does not open another', http("/courses/api/download?order=$id2&key=$key&file=en")['status'] === 403);

http('/courses/api/resend', ['email' => 'CLOSED@mail.sakthivelraja.ai']);
check('"Already paid?" mails the link again', mails('closed@mail.sakthivelraja.ai') === 2);
check('and says the same for strangers', http('/courses/api/resend', ['email' => 'x@mail.sakthivelraja.ai'])['json'] === ['ok' => true] && mails('x@mail.sakthivelraja.ai') === 0);
$id3 = buy('ta', 'late@mail.sakthivelraja.ai')['json']['order_id'];
payments($id3, pay($id3, 14900));
http('/courses/api/resend', ['email' => 'late@mail.sakthivelraja.ai']);
check('"Already paid?" finds a payment every other step missed', mails('late@mail.sakthivelraja.ai') === 1);

check('a book without its PDFs is not sold', buy('claude-en')['status'] === 409);
file_put_contents("$store/files/claude-english.pdf", '%PDF-claude-english');
file_put_contents("$store/files/claude-tamil.pdf", '%PDF-claude-tamil');
check('second book goes on sale once its PDFs are there', array_slice(http('/courses/api/config')['json']['offers'], 3) === ['claude-ta' => 149, 'claude-en' => 149, 'claude-both' => 199, 'bundle' => 299]);
$o = buy('claude-both', 'claude@mail.sakthivelraja.ai')['json'];
$idc = $o['order_id'];
payments($idc, pay($idc, $o['amount']));
$p = http(verify($idc)['json']['url']);
check('its download page names the right book', $o['amount'] === 19900 && str_contains($p['body'], 'Claude Made Simple') && !str_contains($p['body'], 'AI Zero to Builder'));
$kc = $shop->token($shop->order($idc));
$d = http("/courses/api/download?order=$idc&key=$kc&file=claude-ta");
check('and sends the right file under the right name', $d['body'] === '%PDF-claude-tamil' && str_contains($d['head'], 'filename="Claude-Made-Simple-Tamil.pdf"'));
check('its buyer cannot open the first book', http("/courses/api/download?order=$idc&key=$kc&file=ta")['status'] === 403);
check('its mail names the right book', preg_match('/^To: claude@mail\.sakthivelraja\.ai\R(?:.+\R)*?Subject: Your download: Claude Made Simple/m', (string) file_get_contents($mail)) === 1);
$o = buy('bundle', 'bundle@mail.sakthivelraja.ai')['json'];
$idb = $o['order_id'];
payments($idb, pay($idb, $o['amount']));
$p = http(verify($idb)['json']['url'])['body'];
$kb = $shop->token($shop->order($idb));
$got = array_map(fn($f) => http("/courses/api/download?order=$idb&key=$kb&file=$f")['status'], [...Shop::PRODUCTS['bundle']['files'], 'shop-ta']);
check('the bundle costs 299 and opens all four files', $o['amount'] === 29900 && $got === [200, 200, 200, 200, 403]);
check('its download page tells the books apart', str_contains($p, 'Download AI Zero to Builder Tamil PDF') && str_contains($p, 'Download Claude Made Simple Tamil PDF'));

file_put_contents("$store/files/shop-tamil.pdf", '%PDF-shop-tamil');
$now = Shop::price('shop-ta');
$o = buy('shop-ta', 'shop@mail.sakthivelraja.ai')['json'];
$ids = $o['order_id'];
payments($ids, pay($ids, $o['amount']));
$p = http(verify($ids)['json']['url'])['body'];
$ks = $shop->token($shop->order($ids));
$d = http("/courses/api/download?order=$ids&key=$ks&file=shop-ta");
check('the shopkeeper book is charged at the price of the day', $o['amount'] === $now * 100 && http('/courses/api/config')['json']['offers']['shop-ta'] === $now);
check('its page has its Tamil title and one download', str_contains($p, 'கடைக்காரர்களுக்கு AI') && substr_count($p, 'file=') === 1);
check('and the right file arrives', $d['body'] === '%PDF-shop-tamil' && str_contains($d['head'], 'filename="Kadaikaararkalukku-AI-Tamil.pdf"'));
check('its mail subject survives in Tamil', (bool) array_filter(preg_split('/^To: /m', (string) file_get_contents($mail)), fn($x) => str_starts_with($x, 'shop@mail.sakthivelraja.ai') && str_contains(iconv_mime_decode_headers("To: $x", ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')['Subject'] ?? '', 'கடைக்காரர்களுக்கு AI')));

file_put_contents("$store/files/localai-tamil.pdf", '%PDF-localai-tamil');
check('the local AI book is not sold without its code files', buy('localai-ta')['status'] === 409);
file_put_contents("$store/files/localai-code.zip", 'PK-code');
$o = buy('localai-ta', 'local@mail.sakthivelraja.ai')['json'];
$ids = $o['order_id'];
payments($ids, pay($ids, $o['amount']));
$p = http(verify($ids)['json']['url'])['body'];
$ks = $shop->token($shop->order($ids));
$z = http("/courses/api/download?order=$ids&key=$ks&file=localai-code");
check('it costs 299 and its page offers the PDF and the code', $o['amount'] === 29900 && str_contains($p, 'Download Tamil PDF') && str_contains($p, 'Download Code files'));
check('the code arrives as a zip', $z['body'] === 'PK-code' && str_contains($z['head'], 'application/zip') && str_contains($z['head'], 'filename="sontha-ai-code.zip"'));
check('English edition and combo wait for the English files', buy('localai-en')['status'] === 409 && buy('localai-both')['status'] === 409);
file_put_contents("$store/files/localai-english.pdf", '%PDF-localai-english');
file_put_contents("$store/files/localai-code-en.zip", 'PK-code-en');
$o = buy('localai-en', 'local-en@mail.sakthivelraja.ai')['json'];
$ids = $o['order_id'];
payments($ids, pay($ids, $o['amount']));
verify($ids);
$ks = $shop->token($shop->order($ids));
$got = array_map(fn($f) => http("/courses/api/download?order=$ids&key=$ks&file=$f")['status'], Shop::PRODUCTS['localai-both']['files']);
check('the English edition costs 299 and opens only the English files', $o['amount'] === 29900 && $got === [403, 403, 200, 200]);
$o = buy('localai-both', 'local-both@mail.sakthivelraja.ai')['json'];
$ids = $o['order_id'];
payments($ids, pay($ids, $o['amount']));
$p = http(verify($ids)['json']['url'])['body'];
$ks = $shop->token($shop->order($ids));
$got = array_map(fn($f) => http("/courses/api/download?order=$ids&key=$ks&file=$f")['body'], Shop::PRODUCTS['localai-both']['files']);
check('the combo costs 399 and opens all four files', $o['amount'] === 39900 && $got === ['%PDF-localai-tamil', 'PK-code', '%PDF-localai-english', 'PK-code-en']);
check('its download page tells the languages apart', str_contains($p, 'Download சொந்த AI: அடுத்த கட்டம் Code files') && str_contains($p, 'Download Your Own AI: The Next Step Code files'));

file_put_contents("$store/files/job-tamil.pdf", '%PDF-job-tamil');
check('the English job search book waits for its own file', buy('job-en')['status'] === 409);
file_put_contents("$store/files/job-english.pdf", '%PDF-job-english');
foreach (['job-ta' => '%PDF-job-tamil', 'job-en' => '%PDF-job-english'] as $product => $pdf) {
    $o = buy($product, "$product@mail.sakthivelraja.ai")['json'];
    $ids = $o['order_id'];
    payments($ids, pay($ids, $o['amount']));
    verify($ids);
    $ks = $shop->token($shop->order($ids));
    $got = array_map(fn($f) => http("/courses/api/download?order=$ids&key=$ks&file=$f"), ['job-ta', 'job-en']);
    check("$product is charged at the price of the day and opens only its own PDF", $o['amount'] === Shop::price($product) * 100 && array_values(array_filter(array_map(fn($g) => $g['status'] === 200 ? $g['body'] : null, $got))) === [$pdf]);
}

file_put_contents("$store/files/video-tamil.pdf", '%PDF-video-tamil');
check('the English video book waits for its own file', buy('video-en')['status'] === 409);
file_put_contents("$store/files/video-english.pdf", '%PDF-video-english');
foreach (['video-ta' => '%PDF-video-tamil', 'video-en' => '%PDF-video-english'] as $product => $pdf) {
    $o = buy($product, "$product@mail.sakthivelraja.ai")['json'];
    $ids = $o['order_id'];
    payments($ids, pay($ids, $o['amount']));
    verify($ids);
    $ks = $shop->token($shop->order($ids));
    $got = array_map(fn($f) => http("/courses/api/download?order=$ids&key=$ks&file=$f"), ['video-ta', 'video-en']);
    check("$product is charged at the price of the day and opens only its own PDF", $o['amount'] === Shop::price($product) * 100 && array_values(array_filter(array_map(fn($g) => $g['status'] === 200 ? $g['body'] : null, $got))) === [$pdf]);
}

$kit = ['toolkit-app' => '<!DOCTYPE html><title>Toolkit</title>', 'toolkit-ta' => '%PDF-toolkit-tamil', 'toolkit-en' => '%PDF-toolkit-english', 'toolkit-xls-ta' => 'PK-sheets-ta', 'toolkit-xls-en' => 'PK-sheets-en'];
foreach ($kit as $f => $body) {
    check("the toolkit is not sold before $f is there", buy('toolkit')['status'] === 409);
    file_put_contents($shop->pdf($f), $body);
}
$o = buy('toolkit', 'toolkit@mail.sakthivelraja.ai')['json'];
$ids = $o['order_id'];
$ks = $shop->token($shop->order($ids));
$url = "/courses/api/download?order=$ids&key=$ks&file=";
check('its search page stays closed until it is paid', http($url . 'toolkit-app')['status'] === 403);
payments($ids, pay($ids, $o['amount']));
$p = http(verify($ids)['json']['url'])['body'];
$got = array_map(fn($f) => http($url . $f), array_combine(array_keys($kit), array_keys($kit)));
check('the toolkit is charged at the price of the day and opens all five files', $o['amount'] === Shop::price('toolkit') * 100 && array_map(fn($g) => $g['body'], $got) === $kit);
check('its download page opens the search page and downloads the rest', substr_count($p, '>Open the search page<') === 1 && substr_count($p, '>Download ') === 4);
check('the search page opens in the browser, uncached', str_contains($got['toolkit-app']['head'], 'text/html') && str_contains($got['toolkit-app']['head'], 'inline;') && str_contains($got['toolkit-app']['head'], 'no-store'));
check('the sheets arrive as an Excel file', str_contains($got['toolkit-xls-ta']['head'], 'spreadsheetml') && str_contains($got['toolkit-xls-ta']['head'], 'attachment; filename="AI-Toolkit-Sheets-Tamil.xlsx"'));
check('a stranger without the key cannot open it', http(str_replace($ks, str_repeat('0', 64), $url) . 'toolkit-app')['status'] === 403);
for ($i = 0; $i <= Shop::MAX_DOWNLOADS; $i++) $last = http($url . 'toolkit-app');
check('the search page can be opened as often as the buyer likes', $last['status'] === 200);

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
$id4 = buy('en', 'tester@mail.sakthivelraja.ai', ['test' => 'letmein'])['json']['order_id'];
payments($id4, pay($id4, 14900));
$url = verify($id4)['json']['url'];
check('test purchase opens during testing', http($url)['status'] === 200);
config();
check('test purchase stops working once live', http($url)['status'] === 403);

config('rzp_live_x', ['RESEND_API_KEY' => 're_good', 'SELLER_EMAIL' => 'owner@mail.sakthivelraja.ai']);
$id5 = buy('en', 'resend@mail.sakthivelraja.ai')['json']['order_id'];
payments($id5, pay($id5, 14900));
verify($id5);
$sent = array_map(fn($l) => json_decode($l, true), file("$fake/resend.txt", FILE_IGNORE_NEW_LINES));
check('with a Resend key, buyer and seller mails go through Resend', array_merge(...array_column($sent, 'to')) === ['resend@mail.sakthivelraja.ai', 'owner@mail.sakthivelraja.ai'] && mails('resend@mail.sakthivelraja.ai') === 0);
check('Resend mail: domain sender, replies to the seller, working link', str_contains($sent[0]['from'], '<hello@sakthivelraja.ai>') && $sent[0]['reply_to'] === 'owner@mail.sakthivelraja.ai' && str_contains($sent[0]['text'], $shop->accessUrl($shop->order($id5))));
config('rzp_live_x', ['RESEND_API_KEY' => 're_bad']);
$id6 = buy('en', 'fallback@mail.sakthivelraja.ai')['json']['order_id'];
payments($id6, pay($id6, 14900));
verify($id6);
check('if Resend refuses, the hosting server sends the mail', mails('fallback@mail.sakthivelraja.ai') === 1);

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
check('lead: saved even when Resend refuses the mail', lead(['name' => 'Ravi', 'contact' => '9843012345', 'business' => '=1+1'])[1] === ['ok' => true] && ($r = $leads()[1])[1] === 'Ravi' && $r[3] === "'=1+1" && end($r) === 'server');
check('lead: needs a real phone number or email', lead(['name' => 'Ravi', 'contact' => '123'])[0] === 422 && count($leads()) === 2);
check('lead: bots that fill the hidden field are ignored', lead(['name' => 'Bot', 'contact' => 'b@mail.sakthivelraja.ai', 'website' => 'x'])[0] === 200 && count($leads()) === 2);
config('rzp_live_x', ['RESEND_API_KEY' => 're_good', 'SELLER_EMAIL' => 'owner@mail.sakthivelraja.ai']);
lead(['name' => "சக்தி\r\nBcc: z@example.com", 'contact' => 'customer@mail.sakthivelraja.ai']);
$m = json_decode((string) array_slice(file("$fake/resend.txt"), -1)[0], true);
check('lead: mailed to SELLER_EMAIL through Resend, reply goes to the customer', $m['to'] === ['owner@mail.sakthivelraja.ai'] && $m['reply_to'] === 'customer@mail.sakthivelraja.ai' && $m['subject'] === 'New lead: சக்தி Bcc: z@example.com' && ($all = $leads()) && end($all)[8] === 'resend');
$free = fn(array $f = []) => lead($f + ['name' => 'Mala', 'contact' => 'mala@mail.sakthivelraja.ai', 'book' => 'sontha-kaniniyil-sontha-ai']);
$readers = fn() => array_map(fn($l) => str_getcsv($l, ',', '"', ''), file("$store/free-readers.csv", FILE_IGNORE_NEW_LINES));
$before = count($leads());
$r = $free(['updates' => 'yes']);
check('free book: details are saved apart from the enquiries, then the PDF opens', $r[0] === 200 && is_file(dirname(__DIR__, 2) . $r[1]['download']) && ($row = $readers()[1])[1] === 'Mala' && end($row) === 'yes' && count($leads()) === $before);
foreach (['sontha-kaniniyil-sontha-ai', 'your-own-ai'] as $b) {
    preg_match('/id="freeForm".*?name="book" value="([\w-]+)"/s', file_get_contents("$root/books/$b/index.html"), $m);
    $pdf = $free(['book' => $m[1]])[1]['download'];
    check("free book: the form on /books/$b/ gives that page's own PDF", $pdf === "/books/free/$b.pdf" && is_file($root . $pdf));
}
foreach (['' => 'english', 'ta/' => 'tamil'] as $dir => $l) {
    preg_match('/id="freeForm".*?name="book" value="([\w-]+)"/s', file_get_contents("$root/books/ai-for-your-job-search/{$dir}index.html"), $m);
    $pdf = $free(['book' => $m[1]])[1]['download'];
    check("free checklist: the $l job search page gives the $l PDF", $pdf === "/books/free/resume-checklist-$l.pdf" && is_file($root . $pdf));
}
$free();
check('free book: no news unless the box is ticked', ($all = $readers()) && ($row = end($all)) && end($row) === 'no');
$fakes = [$free(['name' => 'test']), $free(['contact' => 'example@gmail.com']), $free(['contact' => '9999999999'])];
check('free book: test and example entries get no PDF and are not saved', array_column($fakes, 0) === [422, 422, 422] && !str_contains(json_encode($fakes), '.pdf') && count($readers()) === 7);
$n = count(file("$store/leads.csv"));
check('lead: fake entry refused and not saved', lead(['name' => 'Test', 'contact' => '9843012345'])[0] === 422 && count(file("$store/leads.csv")) === $n);
check('free book: needs a real phone number or email, and a known book', $free(['contact' => '12'])[0] === 422 && $free(['book' => '../x'])[0] === 404 && count($readers()) === 7);
rename("$store/leads.csv", "$store/kept.csv");
mkdir("$store/leads.csv"); // makes saving fail
check('lead: still accepted when only Resend works', lead(['name' => 'A', 'contact' => 'a@mail.sakthivelraja.ai'])[0] === 200);
config('rzp_live_x', ['RESEND_API_KEY' => 're_bad']);
check('lead: visitor is told when neither works', lead(['name' => 'A', 'contact' => 'a@mail.sakthivelraja.ai'])[0] === 500);

foreach (['config.sample.php', 'lib/Shop.php', 'tests/run.php', 'README.md'] as $f) check("$f is not served", http("/courses/$f")['status'] === 403);
echo $failed ? "\n$failed FAILED\n" : "\nAll passed\n";
exit($failed ? 1 : 0);

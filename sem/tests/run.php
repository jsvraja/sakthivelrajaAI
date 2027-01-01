<?php
// Offline tests: php tests/run.php
foreach (['Http', 'Config', 'Text', 'Limits', 'Local', 'Clients', 'Audit', 'Inspect', 'Geo', 'Rules', 'Claude', 'Ai', 'Export'] as $c) require_once __DIR__ . "/../lib/$c.php";
require_once __DIR__ . '/../integrations/Integrations.php';

$fails = 0;
$n = 0;
function t(string $name, callable $fn): void
{
    global $fails, $n;
    $n++;
    try {
        $fn();
        echo "ok   $name\n";
    } catch (Throwable $e) {
        $fails++;
        echo "FAIL $name: {$e->getMessage()} (" . basename($e->getFile()) . ":{$e->getLine()})\n";
    }
}
function ok($cond, string $msg = 'assertion failed'): void
{
    if (!$cond) throw new Exception($msg);
}
function throws(callable $fn): void
{
    try { $fn(); } catch (Throwable $e) { return; }
    throw new Exception('expected an exception');
}

$snap = [
    'url' => 'https://chennaibakes.example/', 'siteName' => 'Chennai Bakes', 'title' => 'Chennai Bakes | Baking Classes in Chennai',
    'description' => 'Hands-on baking classes in Chennai for beginners. Cakes, cookies and breads. Weekend batches.',
    'h1' => ['Baking Classes in Chennai'], 'headings' => ['Beginner Cake Course', 'Weekend Batches', 'Certificate Included'],
    'ctas' => ['Enroll Now', 'WhatsApp Us'], 'forms' => 1, 'phone' => true, 'whatsapp' => true, 'lang' => 'en',
    'text' => 'Baking classes in Chennai. Beginner cake course with certificate. Fees ₹4,999 onwards. Weekend batches in Anna Nagar. Small batches of 8. Lifetime recipe access.',
];
$settings = ['url' => $snap['url'], 'monthlyBudget' => 30000, 'currency' => 'INR', 'channels' => ['google', 'meta'], 'adLang' => 'en', 'explainLang' => 'en'];

t('normalizeUrl adds https and rejects other schemes', function () {
    ok(Http::normalizeUrl('example.com') === 'https://example.com/', Http::normalizeUrl('example.com'));
    throws(fn() => Http::normalizeUrl('ftp://x.com'));
    throws(fn() => Http::normalizeUrl('javascript:alert(1)'));
});
t('private and metadata addresses are blocked', function () {
    foreach (['127.0.0.1', '10.0.0.5', '192.168.1.1', '169.254.169.254', '::1', 'fd00::1', '0.0.0.0', '100.64.0.1'] as $ip) ok(Http::isPrivateIp($ip), $ip);
    ok(!Http::isPrivateIp('8.8.8.8'));
    throws(fn() => Http::get('http://127.0.0.1/'));
    throws(fn() => Http::get('http://169.254.169.254/latest/meta-data'));
});
t('robots.txt rules', function () {
    $r = "User-agent: *\nDisallow: /private\nAllow: /private/ok\n";
    ok(Audit::robotsAllows($r, '/'));
    ok(!Audit::robotsAllows($r, '/private/x'));
    ok(Audit::robotsAllows($r, '/private/ok'));
});
t('text length counts Tamil fairly', function () {
    ok(Text::len('hello') === 5);
    ok(Limits::fits(str_repeat('a', 30), Limits::HEADLINE) && !Limits::fits(str_repeat('a', 31), Limits::HEADLINE));
    ok(Limits::cleanPath('Baking Classes!') === 'Baking-Classes');
});

$brief = Rules::brief($snap, '', 'India');
t('rules brief understands the page', function () use ($brief) {
    ok($brief['businessName'] !== '', 'name');
    ok(stripos($brief['category'], 'cours') !== false || stripos($brief['category'], 'educ') !== false || stripos($brief['category'], 'class') !== false, 'category: ' . $brief['category']);
    ok(in_array('Chennai', $brief['locations']), 'locations: ' . implode(',', $brief['locations']));
    ok($brief['primaryGoal'] === 'leads');
    ok(str_contains($brief['priceSignals'], '4,999'), 'price: ' . $brief['priceSignals']);
    ok(count($brief['seedKeywords']) >= 2);
});

$plan = ['source' => 'rules', 'settings' => Ai::settings($settings, $snap), 'brief' => $brief];
foreach (['google', 'meta', 'strategy'] as $part) $plan[$part] = Ai::planPart($part, $brief, $settings, $snap)['data'];

t('rules Google plan respects every limit', function () use ($plan) {
    $g = $plan['google'];
    ok(count($g['adGroups']) >= 2);
    foreach ($g['adGroups'] as $ag) {
        ok(count($ag['headlines']) >= 10 && count($ag['descriptions']) >= 3, 'ad counts');
        foreach (array_merge($ag['headlines'], $ag['descriptions']) as $h) ok($h['ok'], "too long: {$h['text']}");
        foreach ($ag['headlines'] as $h) ok(!str_contains($h['text'], '!'), 'no ! in headlines');
        ok(count($ag['keywords']) >= 3);
        ok(mb_strlen($ag['path1']) <= 15 && !str_contains($ag['path1'], ' '));
    }
    foreach ($g['callouts'] as $c) ok($c['ok'], $c['text']);
    foreach ($g['sitelinks'] as $s) ok($s['ok'], $s['text']);
    foreach ($g['pmax']['longHeadlines'] as $h) ok($h['ok']);
});
t('rules Meta plan respects limits', function () use ($plan) {
    foreach ($plan['meta']['ads'] as $a) ok($a['headlineOk'] && $a['descriptionOk'], $a['headline']);
    ok(count($plan['meta']['adSets']) >= 3);
});
t('rules strategy budget adds up', function () use ($plan) {
    ok(array_sum(array_column($plan['strategy']['budgetSplit'], 'percent')) === 100);
    $e = $plan['strategy']['estimates'];
    ok($e['cpcLow'] > 0 && $e['cpcHigh'] >= $e['cpcLow']);
});
t('works outside India: city, estimates, address and no India-only advice', function () use ($snap) {
    $us = array_merge($snap, ['siteName' => 'Sunny Bakes', 'title' => 'Sunny Bakes | Baking Classes in New York', 'description' => 'Baking classes in New York for beginners.', 'h1' => ['Baking Classes'], 'text' => 'Baking classes. Fees $49.', 'whatsapp' => false]);
    $b = Rules::brief($us, '', 'New York');
    ok($b['locations'] === ['New York'] && !str_contains(implode('|', $b['seedKeywords']), 'york'), json_encode($b));
    $set = ['url' => $us['url'], 'currency' => 'USD', 'monthlyBudget' => 1000];
    $all = '';
    foreach (['google', 'meta', 'strategy'] as $part) $all .= json_encode($out[$part] = Ai::planPart($part, $b, $set, $us)['data'], JSON_UNESCAPED_UNICODE);
    ok(!preg_match('/india|tamil|₹/i', $all, $m), 'India-only text: ' . ($m[0] ?? ''));
    ok($out['strategy']['estimates']['cpcLow'] > 1, json_encode($out['strategy']['estimates']));
    foreach (['12 Main Street, Austin, TX 78701' => 'pass', '5 High Street, London SW1A 1AA' => 'pass', '12 Anna Salai, Chennai 600002' => 'pass', 'Founded on Main Street in 2026' => 'warn'] as $text => $want) {
        $C = new Checks();
        Local::siteChecks($C, new Dom('<html><body></body></html>'), [], [], $text);
        ok(array_column($C->list, 'status', 'id')['address'] === $want, $text);
    }
});
t('no placeholder USPs leak into ads', function () use ($plan) {
    $all = json_encode($plan['google']) . json_encode($plan['meta']);
    ok(!str_contains($all, 'Add your top'), 'placeholder leaked');
});
t('ads make no claim the page does not prove', function () use ($plan) {
    $lines = [];
    foreach ($plan['google']['adGroups'] as $ag) foreach (['headlines', 'descriptions'] as $k) $lines = array_merge($lines, array_column($ag[$k], 'text'));
    foreach ($plan['meta']['ads'] as $a) array_push($lines, $a['headline'], $a['primaryText'], $a['description']);
    $lines = array_merge($lines, array_column($plan['google']['callouts'], 'text'), array_column(Rules::rewrite('Baking Classes', 30, 'Chennai Bakes: x'), null));
    foreach ($lines as $l) ok(!preg_match('/\b(best|top rated|trusted|experts?|free quote|great prices|limited|experienced|affordable)\b/i', $l), "unproven: $l");
});
t('a movie site gets no "near me", city, price or quote ads, and no joined-up nonsense', function () {
    $s = ['url' => 'https://movies.example/', 'siteName' => 'Filmi', 'title' => 'Filmi: Tamil movie verdicts, OTT release dates and where to watch',
        'description' => 'Is it worth watching, and where? Honest verdicts and OTT release dates for every film.', 'h1' => ['Asareeri'],
        'headings' => ['Streaming now on Netflix', 'English movies', 'He joined the Madras Film Institute after seeing an advertisement for its acting course.'],
        'ctas' => [], 'forms' => 2, 'phone' => false, 'whatsapp' => false, 'lang' => 'en', 'links' => [['path' => '/about/', 'text' => 'About']],
        'text' => 'Coimbatore Mappillai 2026. 1 year Dear Radhi 2026. Worth watching tonight. Worth watching. Worth watching.'];
    $b = Rules::brief($s, '', 'India');
    ok($b['category'] === Rules::MEDIA && $b['locations'] === ['India'] && $b['usps'] === [] && $b['primaryGoal'] === 'traffic', json_encode($b));
    ok($b['seedKeywords'][0] === 'tamil movie verdicts', json_encode($b['seedKeywords']));
    ok(!preg_match('/worth watching|film institute|acting/', implode('|', $b['seedKeywords'])), json_encode($b['seedKeywords']));
    $g = Ai::planPart('google', $b, ['url' => $s['url']], $s)['data'];
    $kw = implode('|', array_merge(...array_map(fn($a) => array_column($a['keywords'], 'text'), $g['adGroups'])));
    ok(!preg_match('/near me|coimbatore|price|quote/', $kw), $kw);
    ok(array_column($g['sitelinks'], 'path') === ['/about/'], 'sitelinks only to real pages');
});
t("the owner's city and notes win over the page", function () use ($snap) {
    $b = Rules::brief($snap, '20% off this month. Avoid mentioning price', 'Madurai, India');
    ok($b['locations'] === ['Madurai'], json_encode($b['locations']));
    ok($b['usps'][0] === '20% off this month' && $b['priceSignals'] === '', json_encode($b));
});
t('every export works and everything is PAUSED', function () use ($plan) {
    foreach (Export::FILES as $kind => [$fn]) {
        $csv = Export::$fn($plan);
        ok($csv && str_starts_with($csv, "\xEF\xBB\xBF"), $kind);
    }
    $ge = Export::googleAdsEditor($plan);
    ok(str_contains($ge, 'Paused') || str_contains($ge, 'PAUSED'), 'google paused');
    ok(!preg_match('/\bEnabled\b/', explode("\n", $ge)[1] ?? ''), 'campaign row not enabled');
    ok(str_contains(Export::metaBulk($plan), 'PAUSED'), 'meta paused');
});
t('exports skip a channel that is not in the plan', function () use ($plan) {
    $p = $plan;
    $p['meta'] = null;
    ok(Export::metaBulk($p) === null);
});
t('Phase 2 dry run creates paused operations only', function () use ($plan) {
    $g = Integrations::publish($plan, 'google');
    ok($g['dryRun'] && $g['operations'][1]['campaignOperation']['create']['status'] === 'PAUSED');
    $m = Integrations::publish($plan, 'meta');
    foreach ($m['operations'] as $op) ok($op['body']['status'] === 'PAUSED');
    throws(fn() => Integrations::publish($plan, 'google', 'owner', 'wrong-hash', false));
});
t('rules SEO advice and rewrite', function () {
    $audit = ['finalUrl' => 'https://x.example/', 'score' => 50, 'grade' => 'C', 'counts' => ['fail' => 1, 'warn' => 0, 'pass' => 0, 'info' => 0], 'keyword' => 'baking classes',
        'page' => ['title' => 'Home', 'description' => '', 'h1' => [], 'headings' => [], 'siteName' => 'Chennai Bakes', 'host' => 'x.example', 'lang' => 'en', 'wordCount' => 120,
            'schemaTypes' => [], 'og' => [], 'favicon' => null, 'breadcrumb' => [], 'topTerms' => ['phrases' => [['term' => 'baking classes', 'count' => 4]], 'single' => [['term' => 'baking', 'count' => 6]]], 'textSample' => 'Baking classes in Chennai.'],
        'checks' => [['category' => 'Content', 'id' => 'title', 'title' => 'Title', 'status' => 'fail', 'impact' => 'high', 'detail' => 'Too short', 'fix' => 'x', 'value' => null]]];
    $a = Ai::seoAdvice($audit);
    ok($a['source'] === 'rules' && !empty($a['titleOptions']), 'advice');
    foreach (Ai::rewrite('Baking Classes in Chennai', 'headline', 'en', '', 'Chennai Bakes: classes')['variants'] as $v) ok($v['ok'], $v['text']);
});

t('local site checks find call, WhatsApp, map, schema, address and hours', function () {
    $html = '<html><body><main><p>Sri Krishna Sweets, 12 North Car Street, Tirunelveli 627006. Open daily 9 am - 9 pm.</p>'
        . '<a href="tel:+919876543210">Call</a><a href="https://wa.me/919876543210">WhatsApp</a><a href="https://maps.app.goo.gl/abc">Directions</a></main></body></html>';
    $d = new Dom($html);
    $ld = [['@context' => 'https://schema.org', '@graph' => [['@type' => 'Bakery', 'name' => 'Sri Krishna Sweets', 'address' => ['streetAddress' => '12 North Car Street'], 'telephone' => '+91 98765 43210', 'openingHours' => 'Mo-Su 09:00-21:00', 'geo' => ['latitude' => 8.7, 'longitude' => 77.7]]]]];
    $links = array_map(fn($a) => ['href' => $a->getAttribute('href'), 'text' => Dom::text($a)], $d->all('//a[@href]'));
    $C = new Checks();
    Local::siteChecks($C, $d, $ld, $links, $d->visibleText());
    foreach ($C->list as $c) ok($c['status'] === 'pass' && $c['category'] === 'local', $c['id'] . ' ' . $c['status']);
    ok(count($C->list) === 6, 'six checks');

    $C = new Checks();
    $bare = new Dom('<html><body><p>Welcome to our open source blog.</p></body></html>');
    Local::siteChecks($C, $bare, [], [], $bare->visibleText());
    $st = array_column($C->list, 'status', 'id');
    ok($st['tap-to-call'] === 'fail' && $st['whatsapp'] === 'warn' && $st['hours'] === 'warn' && $st['address'] === 'warn', json_encode($st));
});
t('Maps listing review scores the profile', function () {
    $good = Local::review(['id' => 'x', 'displayName' => ['text' => 'Sri Krishna Sweets'], 'rating' => 4.6, 'userRatingCount' => 420, 'nationalPhoneNumber' => '098765 43210',
        'websiteUri' => 'https://example.com', 'regularOpeningHours' => ['weekdayDescriptions' => ['Monday: 9 AM–9 PM']], 'photos' => array_fill(0, 10, ['name' => 'p']), 'businessStatus' => 'OPERATIONAL']);
    ok($good['score'] === 100, 'good ' . $good['score']);
    $bad = Local::review(['displayName' => ['text' => 'New Shop'], 'businessStatus' => 'CLOSED_TEMPORARILY']);
    ok($bad['score'] < 10, 'bad ' . $bad['score']);
    ok($bad['rating'] === null && $bad['reviews'] === 0 && $bad['photos'] === 0);
    $mid = Local::review(['rating' => 4.0, 'userRatingCount' => 40, 'photos' => [[], [], [], []]]);
    $st = array_column($mid['checks'], 'status', 'id');
    ok($st['rating'] === 'warn' && $st['reviews'] === 'warn' && $st['photos'] === 'warn' && $st['website'] === 'warn', json_encode($st));
});
t('Maps check without a key asks for one', function () {
    throws(fn() => Local::maps('Sri Krishna Sweets Tirunelveli'));
});
t('client list is off without an access key, and stores safely with one', function () {
    $dir = sys_get_temp_dir() . '/thedal-test-' . bin2hex(random_bytes(4));
    putenv("DATA_DIR=$dir");
    putenv('ACCESS_KEY');
    throws(fn() => Clients::all());
    putenv('ACCESS_KEY=test-key');
    $c = Clients::save(['name' => 'Sri Krishna Sweets', 'phone' => '98765 43210', 'website' => 'srikrishna.example', 'stage' => 'active', 'package' => 'growth', 'fee' => 8000]);
    ok($c['website'] === 'https://srikrishna.example/' && $c['stage'] === 'active' && $c['fee'] === 8000, json_encode($c));
    $c2 = Clients::save(['name' => 'Bad input', 'stage' => 'boss', 'package' => 'gold', 'fee' => -5]);
    ok($c2['stage'] === 'lead' && $c2['package'] === '' && $c2['fee'] === 0, 'sanitised');
    throws(fn() => Clients::save(['name' => '  ']));
    Clients::save(['id' => $c['id'], 'name' => 'Sri Krishna Sweets & Bakery', 'stage' => 'active', 'fee' => 9000]);
    $after = Clients::log($c['id'], ['kind' => 'seo', 'score' => 62, 'url' => 'https://srikrishna.example/', 'issues' => 14]);
    Clients::log($c['id'], ['kind' => 'maps', 'score' => 57, 'rating' => 4.1, 'reviews' => 33]);
    throws(fn() => Clients::log('nope', ['kind' => 'seo', 'score' => 1]));
    throws(fn() => Clients::log($c['id'], ['kind' => 'other']));
    $all = Clients::all();
    ok(count($all) === 2, 'two clients');
    $mine = array_values(array_filter($all, fn($x) => $x['id'] === $c['id']))[0];
    ok($mine['name'] === 'Sri Krishna Sweets & Bakery' && $mine['fee'] === 9000 && count($mine['history']) === 2 && $mine['history'][0]['kind'] === 'maps', json_encode($mine));
    ok($after['history'][0]['score'] === 62);
    $raw = file_get_contents(Clients::file());
    ok(str_starts_with($raw, '<?php http_response_code(404); exit; ?>'), 'file is guarded');
    Clients::delete($c2['id']);
    ok(count(Clients::all()) === 1, 'deleted');
    @unlink(Clients::file());
    @rmdir($dir);
    putenv('ACCESS_KEY');
    putenv('DATA_DIR');
});

$fixture = <<<'HTML'
<!doctype html><html lang="en"><head><title>Sri Krishna Sweets | Chennai</title>
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no">
<script src="https://www.googletagmanager.com/gtag/js?id=G-ABC123"></script>
<link rel="stylesheet" href="/wp-content/themes/x/style.css">
<style>.hero{animation:fade 1s}@keyframes fade{from{opacity:0}}</style>
<script type="application/ld+json">{"@context":"https://schema.org","@type":"Bakery","name":"Sri Krishna Sweets","sameAs":["https://instagram.com/srikrishna"]}</script>
</head><body>
<nav><a href="/">Home</a><a href="https://instagram.com/x" target="_blank"><i class="icon"></i></a><a href="http://old.example.org/">Old site</a><a href="https://bit.ly/abc">Offer</a></nav>
<h1>Sri Krishna Sweets in Anna Nagar</h1><h2>Mysore Pak and Kaju Katli</h2>
<p>Sri Krishna Sweets makes Mysore Pak fresh every morning in Anna Nagar. Price ₹450 per kg. Visit Sri Krishna Sweets today.</p>
<form><input type="email" placeholder="Email"><label>Phone <input type="tel"></label><button><svg></svg></button><button>Send</button></form>
<div onclick="go()">Menu</div><span role="buton">!</span><span id="x"></span><span id="x"></span>
<a href="#" aria-labelledby="nope">Read</a><iframe src="https://www.google.com/maps/embed?pb=1"></iframe>
<img src="/a.jpg"><img src="/b.webp" alt="">
</body></html>
HTML;

t('accessibility checks find the usual problems', function () use ($fixture) {
    $C = new Checks();
    Inspect::a11y($C, new Dom($fixture));
    $by = array_column($C->list, null, 'id');
    ok($by['a11y-forms']['status'] === 'fail' && str_contains($by['a11y-forms']['detail'], 'placeholder'), json_encode($by['a11y-forms']));
    ok($by['a11y-buttons']['status'] === 'fail' && str_contains($by['a11y-buttons']['detail'], '1 of 2'), $by['a11y-buttons']['detail']);
    ok($by['a11y-links']['status'] === 'warn', 'empty icon link');
    ok($by['a11y-zoom']['status'] === 'fail', 'zoom blocked');
    ok($by['a11y-skip']['status'] === 'warn');
    ok($by['a11y-landmarks']['status'] === 'warn' && $by['a11y-landmarks']['impact'] === 'medium', 'no <main>');
    ok($by['a11y-aria']['status'] === 'warn' && count($by['a11y-aria']['value']) === 2, json_encode($by['a11y-aria']['value']));
    ok($by['a11y-ids']['status'] === 'warn' && $by['a11y-ids']['value'] === ['x']);
    ok($by['a11y-keyboard']['status'] === 'warn' && $by['a11y-iframe']['status'] === 'warn');
    ok(Inspect::motion('.a{animation:x 1s}')['anim'] && !Inspect::motion('.a{color:red}')['anim'] && Inspect::motion('@media (prefers-reduced-motion: reduce){}')['reduced']);
});
t('Lighthouse accessibility results become checks', function () {
    $C = new Checks();
    Inspect::a11yLighthouse($C, ['ok' => true, 'scores' => ['accessibility' => 72], 'a11yFails' => [
        ['id' => 'color-contrast', 'title' => 'Low contrast', 'count' => 5, 'items' => [['text' => '<p class="grey">']]],
        ['id' => 'button-name', 'title' => 'Buttons do not have an accessible name', 'count' => 2, 'items' => []],
    ]]);
    $by = array_column($C->list, null, 'id');
    ok($by['a11y-contrast']['status'] === 'fail' && str_starts_with($by['a11y-contrast']['detail'], '5 text'));
    ok($by['a11y-lighthouse']['status'] === 'warn' && $by['a11y-lighthouse']['value'][0]['text'] === 'Buttons do not have an accessible name (2)');
    $C = new Checks();
    Inspect::a11yLighthouse($C, ['ok' => false, 'error' => 'quota']);
    ok(!$C->list, 'nothing when PageSpeed failed');
});
t('entities, tech stack and link security', function () use ($fixture) {
    $d = new Dom($fixture);
    $C = new Checks();
    $ld = [json_decode('{"@type":"Bakery","name":"Sri Krishna Sweets","sameAs":["https://instagram.com/srikrishna"]}', true)];
    $heads = [['level' => 1, 'text' => 'Sri Krishna Sweets in Anna Nagar'], ['level' => 2, 'text' => 'Mysore Pak and Kaju Katli']];
    $e = Inspect::entities($C, $d, $ld, ['Bakery'], $heads, [['text' => 'Home']], $d->visibleText(), 'Sri Krishna Sweets | Chennai', null);
    $by = array_column($C->list, null, 'id');
    ok(in_array('Sri Krishna Sweets', $e['headings']) && in_array('Mysore Pak', $e['headings']), json_encode($e['headings']));
    ok(!in_array('Home', $e['links']), 'stop words dropped');
    ok($e['schema'][0]['name'] === 'Sri Krishna Sweets' && $e['sameAs'] === ['https://instagram.com/srikrishna']);
    ok($by['entity-org']['status'] === 'pass' && $by['entity-offer']['status'] === 'warn', json_encode($by['entity-offer']));
    ok($e['density'] > 10 && $by['entity-density']['status'] === 'pass', (string) $e['density']);

    $tech = array_column(Inspect::tech($fixture, ['server' => 'LiteSpeed', 'cf-ray' => 'x']), 'name');
    foreach (['WordPress', 'Google Analytics 4', 'Google Maps embed', 'LiteSpeed', 'Cloudflare'] as $n) ok(in_array($n, $tech), "$n in " . implode(',', $tech));
    $C = new Checks();
    Inspect::techChecks($C, Inspect::tech($fixture, []));
    ok($C->list[0]['id'] === 'analytics' && $C->list[0]['status'] === 'pass');

    $raw = [];
    foreach ($d->all('//a[@href]') as $a) $raw[] = ['href' => $a->getAttribute('href'), 'text' => Dom::text($a), 'rel' => $a->getAttribute('rel'), 'blank' => $a->getAttribute('target') === '_blank'];
    $int = [];
    $ext = [];
    foreach ($raw as $l) {
        $abs = Http::resolve($l['href'], 'https://srikrishna.example/');
        if (parse_url($abs, PHP_URL_HOST) === 'srikrishna.example') $int[] = $l + ['abs' => $abs];
        else $ext[] = $l + ['abs' => $abs];
    }
    $list = Inspect::linkList($int, $ext, $raw, 'https://srikrishna.example/');
    $flags = array_merge(...array_column($list, 'flags'));
    ok(in_array('target=_blank without rel=noopener', $flags) && in_array('insecure http:// link', $flags) && in_array('URL shortener (hides where it goes)', $flags), json_encode($flags));
    $C = new Checks();
    Inspect::linkSecurity($C, $list);
    ok($C->list[0]['status'] === 'warn' && $C->list[0]['impact'] === 'medium');
    $imgs = Inspect::imageList($d, 'https://srikrishna.example/');
    ok(count($imgs) === 2 && $imgs[0]['alt'] === null && $imgs[1]['alt'] === '' && $imgs[1]['format'] === 'webp');
    $res = Inspect::resources($d, 'https://srikrishna.example/', $imgs);
    ok($res['css'] === ['https://srikrishna.example/wp-content/themes/x/style.css'] && count($res['js']) === 1 && count($res['img']) === 2, json_encode($res));
});
t('page weight checks', function () {
    $audit = ['page' => ['htmlKb' => 100, 'motion' => ['anim' => true, 'reduced' => false]]];
    $w = ['ok' => true, 'motion' => ['anim' => false, 'reduced' => false], 'totals' => ['css' => 100000, 'js' => 900000, 'img' => 1500000, 'font' => 0], 'items' => [
        ['url' => 'https://x.example/hero.jpg', 'type' => 'img', 'bytes' => 900000, 'status' => 200],
        ['url' => 'https://x.example/gone.png', 'type' => 'img', 'bytes' => 0, 'status' => 404],
        ['url' => 'https://cdn.example/a.js', 'type' => 'js', 'bytes' => 0, 'status' => 403],
    ]];
    $C = new Checks();
    Inspect::weightChecks($C, $audit, $w);
    $by = array_column($C->list, null, 'id');
    ok($by['page-weight']['status'] === 'warn' && str_contains($by['page-weight']['detail'], '2.4 MB') === false && str_contains($by['page-weight']['detail'], 'Images 1.4 MB'), $by['page-weight']['detail']);
    ok($by['img-heavy']['value'][0]['status'] === '879 KB', json_encode($by['img-heavy']['value']));
    ok(count($by['broken-resources']['value']) === 1, '403 is not counted as broken');
    ok($by['a11y-motion']['status'] === 'warn', 'inline animation without reduced-motion');
    // Merge keeps one copy of each late check when run twice.
    $a = ['checks' => [], 'page' => $audit['page'], 'categories' => []];
    $a = Audit::addPageSpeed(Audit::addPageSpeed($a, null, null, $w), null, null, $w);
    ok(count(array_filter($a['checks'], fn($c) => $c['id'] === 'page-weight')) === 1 && isset($a['categories']['a11y']));
    ok(Inspect::status(['http://127.0.0.1/', 'not a url at all'])['results'][0]['status'] === 0);
});

t('GEO / AEO analyzer', function () {
    $robots = "User-agent: GPTBot\nDisallow: /\n\nUser-agent: OAI-SearchBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n";
    ok(!Audit::robotsAllows($robots, '/', 'OAI-SearchBot') && Audit::robotsAllows($robots, '/', 'ClaudeBot') && Audit::robotsAllows($robots, '/'));
    $html = '<html><head><meta name="robots" content="max-snippet:50"><meta name="msvalidate.01" content="ABC"></head><body><main>
      <h1>Chennai Bakes</h1><p>Chennai Bakes is a baking school in Anna Nagar, Chennai that teaches beginners to bake cakes, cookies and bread in small weekend batches.</p>
      <h2>How much does the course cost?</h2><p>The beginner cake course costs ₹4,999 for four weekend classes, including all ingredients, tools and a certificate at the end of the course.</p>
      <h2>Do I need any experience?</h2><p>No.</p>
      <ul><li>Cakes</li><li>Cookies</li><li>Bread</li></ul><p>Rated 4.8 stars from 320 reviews. Over 2,000 students since 2015. Updated March 2026.</p>
      <a href="https://www.fssai.gov.in/">FSSAI</a></main></body></html>';
    $d = new Dom($html);
    $C = new Checks();
    $text = $d->visibleText();
    $heads = [['level' => 1, 'text' => 'Chennai Bakes'], ['level' => 2, 'text' => 'How much does the course cost?'], ['level' => 2, 'text' => 'Do I need any experience?']];
    $g = Geo::run($C, $d, ['robotsTxt' => $robots, 'path' => '/', 'mainText' => $text, 'headings' => $heads, 'types' => [], 'ld' => [],
        'external' => [['abs' => 'https://www.fssai.gov.in/']], 'xRobots' => '', 'bingAuth' => false]);
    $by = array_column($C->list, null, 'id');
    ok($by['ai-crawlers']['status'] === 'fail' && str_contains($by['ai-crawlers']['detail'], 'OAI-SearchBot') && !str_contains($by['ai-crawlers']['detail'], 'GPTBot'), $by['ai-crawlers']['detail']);
    ok($by['ai-snippet']['status'] === 'warn');
    ok($by['aeo-intro']['status'] === 'pass', json_encode($by['aeo-intro']));
    ok(count($g['questions']) === 2 && $g['questions'][0]['good'] && !$g['questions'][1]['good'], json_encode($g['questions']));
    ok($by['aeo-answers']['status'] === 'pass', 'half the questions answered');
    ok($by['geo-facts']['status'] === 'pass' && $by['geo-sources']['status'] === 'pass' && $by['geo-proof']['status'] === 'warn');
    ok($by['geo-bing']['status'] === 'pass' && $by['geo-updated']['status'] === 'pass', json_encode([$by['geo-bing'], $by['geo-updated']]));
    ok(!isset($by['faq-schema']) && $by['aeo-structure']['status'] === 'pass', 'two questions: no FAQ-schema nag; the list counts');
    $sc = Geo::score($C->list);
    ok($sc['score'] > 0 && $sc['score'] < 100 && $sc['pillars']['access']['score'] < 50 && in_array('ai-crawlers', $sc['pillars']['access']['issues']), json_encode($sc));

    $C = new Checks();
    $shell = new Dom('<html><body><div id="root"></div><noscript>You need to enable JavaScript to run this app.</noscript></body></html>');
    Geo::run($C, $shell, ['robotsTxt' => '', 'path' => '/', 'mainText' => '', 'headings' => [], 'types' => [], 'ld' => [], 'external' => [], 'xRobots' => 'nosnippet', 'bingAuth' => true]);
    $by = array_column($C->list, null, 'id');
    ok($by['ai-render']['status'] === 'fail' && $by['ai-snippet']['status'] === 'fail' && $by['ai-crawlers']['status'] === 'pass' && $by['geo-bing']['status'] === 'pass');
});

echo "\n" . ($n - $fails) . "/$n passed\n";
exit($fails ? 1 : 0);

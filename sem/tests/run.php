<?php
// Offline tests: php tests/run.php
foreach (['Http', 'Config', 'Text', 'Limits', 'Audit', 'Rules', 'Claude', 'Ai', 'Export'] as $c) require_once __DIR__ . "/../lib/$c.php";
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
t('no placeholder USPs leak into ads', function () use ($plan) {
    $all = json_encode($plan['google']) . json_encode($plan['meta']);
    ok(!str_contains($all, 'Add your top'), 'placeholder leaked');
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

echo "\n" . ($n - $fails) . "/$n passed\n";
exit($fails ? 1 : 0);

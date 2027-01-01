<?php
// Thedal API router. Apache rewrites /sem/api/<route> to api.php?r=<route> (see .htaccess).
declare(strict_types=1);

foreach (['Http', 'Config', 'Text', 'Limits', 'Local', 'Clients', 'Audit', 'Inspect', 'Geo', 'PageSpeed', 'Rules', 'Claude', 'Ai', 'Export', 'RateLimit'] as $c) require_once __DIR__ . "/lib/$c.php";

@set_time_limit(180);
ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');
header('Cache-Control: no-store');

function send(int $status, $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

$route = trim((string) ($_GET['r'] ?? ''), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($route === 'health') {
        $mode = Claude::mode();
        send(200, ['ok' => true, 'ai' => $mode === 'ai', 'mode' => $mode, 'model' => $mode === 'ai' ? Claude::model() : null,
            'pagespeedKey' => (bool) Config::get('PAGESPEED_API_KEY'), 'accessKey' => (bool) Config::get('ACCESS_KEY'),
            'placesKey' => (bool) Config::get('GOOGLE_PLACES_API_KEY'), 'clients' => Clients::enabled(), 'php' => PHP_VERSION]);
    }
    if ($route === 'agency') {
        // Your details for the client report header (public: they are printed on every report anyway).
        send(200, ['name' => (string) Config::get('AGENCY_NAME', 'Thedal Digital'), 'person' => (string) Config::get('AGENCY_PERSON', 'Sakthivel Raja'),
            'phone' => (string) Config::get('AGENCY_PHONE', ''), 'whatsapp' => preg_replace('/\D/', '', (string) Config::get('AGENCY_WHATSAPP', '')),
            'email' => (string) Config::get('AGENCY_EMAIL', 'hello@sakthivelraja.ai'), 'website' => (string) Config::get('AGENCY_WEBSITE', 'https://sakthivelraja.ai')]);
    }
    if ($method !== 'POST') throw new UserError('Not found', 404);

    // Optional shared access key so strangers can't spend the AI budget.
    $key = (string) Config::get('ACCESS_KEY', '');
    if ($key !== '' && !hash_equals($key, (string) ($_SERVER['HTTP_X_ACCESS_KEY'] ?? ''))) send(401, ['error' => 'Access key required.', 'needKey' => true]);

    $raw = file_get_contents('php://input', false, null, 0, 2_000_000);
    $in = json_decode($raw ?: '{}', true);
    if (!is_array($in)) throw new UserError('Bad request.');
    $aiPerHour = (int) Config::get('AI_REQUESTS_PER_HOUR', 40);
    $str = fn(string $k, int $max, string $def = '') => mb_substr(trim((string) ($in[$k] ?? $def)), 0, $max);

    switch (true) {
        case $route === 'seo/audit':
            RateLimit::hit('audit', 60);
            send(200, Audit::run($str('url', 2000), $str('keyword', 80)));

        case $route === 'seo/pagespeed':
            RateLimit::hit('ps', 120);
            $strategy = ($in['strategy'] ?? '') === 'desktop' ? 'desktop' : 'mobile';
            send(200, PageSpeed::run(Http::normalizeUrl($str('url', 2000)), $strategy));

        case $route === 'seo/merge':
            // Adds PageSpeed results to an audit and re-scores it (pure computation, no fetching).
            $audit = $in['audit'] ?? null;
            if (!is_array($audit) || !isset($audit['checks'], $audit['page'])) throw new UserError('Run an audit first.');
            send(200, Audit::addPageSpeed($audit, $in['mobile'] ?? null, $in['desktop'] ?? null, is_array($in['weight'] ?? null) ? $in['weight'] : null));

        case $route === 'seo/weight':
            // Sizes of the images, scripts, CSS and fonts the page loads (separate request, runs beside PageSpeed).
            RateLimit::hit('weight', 60);
            send(200, Inspect::weight(is_array($in['resources'] ?? null) ? $in['resources'] : []));

        case $route === 'tools/status':
            RateLimit::hit('status', 60);
            $urls = $in['urls'] ?? [];
            if (!is_array($urls) || !$urls) throw new UserError('Add at least one URL.');
            send(200, Inspect::status(array_slice($urls, 0, 50)));

        case $route === 'seo/advice':
            RateLimit::hit('ai', $aiPerHour);
            $audit = $in['audit'] ?? null;
            if (!is_array($audit) || !isset($audit['checks'], $audit['page'])) throw new UserError('Run an audit first.');
            send(200, Ai::seoAdvice($audit, $str('lang', 10, 'en')));

        case $route === 'sem/brief':
            RateLimit::hit('ai', $aiPerHour);
            send(200, Ai::brief($str('url', 2000), $str('notes', 2000), $str('country', 60) ?: throw new UserError('Say which country or cities you want to reach.')));

        case $route === 'sem/plan-part':
            RateLimit::hit('ai', $aiPerHour * 3);
            $part = (string) ($in['part'] ?? '');
            $brief = $in['brief'] ?? null;
            if (!in_array($part, ['google', 'meta', 'strategy'], true)) throw new UserError('Unknown plan part.');
            if (!is_array($brief) || empty($brief['businessName']) || empty($in['settings']['url'])) throw new UserError('A brief and landing page URL are required.');
            send(200, Ai::planPart($part, $brief, (array) $in['settings'], is_array($in['snapshot'] ?? null) ? $in['snapshot'] : null));

        case str_starts_with($route, 'sem/export/'):
            $kind = substr($route, strlen('sem/export/'));
            $ex = Export::FILES[$kind] ?? null;
            $plan = $in['plan'] ?? null;
            if (!$ex) throw new UserError('Unknown export.', 404);
            if (!is_array($plan) || empty($plan['settings'])) throw new UserError('Build a plan first.');
            try {
                $csv = Export::{$ex[0]}($plan);
            } catch (Throwable $e) {
                throw new UserError("Couldn't build that file from this plan.");
            }
            if (!$csv) throw new UserError("That channel isn't in this plan.");
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $ex[1] . '"');
            echo $csv;
            exit;

        case $route === 'local/maps':
            RateLimit::hit('maps', 60);
            send(200, Local::maps($str('query', 160)));

        case $route === 'clients/list':
            send(200, ['clients' => Clients::all()]);

        case $route === 'clients/save':
            RateLimit::hit('clients', 300);
            send(200, ['client' => Clients::save($in)]);

        case $route === 'clients/delete':
            Clients::delete($str('id', 40));
            send(200, ['ok' => true]);

        case $route === 'clients/log':
            RateLimit::hit('clients', 300);
            send(200, ['client' => Clients::log($str('id', 40), $in)]);

        case $route === 'ai/rewrite':
            RateLimit::hit('ai', $aiPerHour * 3);
            $text = $str('text', 500);
            if ($text === '') throw new UserError('Nothing to rewrite.');
            send(200, Ai::rewrite($text, $str('kind', 20, 'headline'), $str('lang', 10, 'en'), $str('instruction', 300), $str('context', 600)));

        default:
            throw new UserError('Not found', 404);
    }
} catch (UserError $e) {
    send($e->status, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('[thedal] ' . $e);
    send(500, ['error' => 'Something went wrong on our side. Please try again.']);
}

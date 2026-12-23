<?php
// Receives the enquiry form on every page (see assets/js/lead.js).
// Each lead is (1) appended to leads/leads.csv NEXT TO public_html, so it can never be opened
// from the web, and (2) emailed to LEAD_EMAIL. The visitor sees success if either one worked.
declare(strict_types=1);

const LEAD_EMAIL = 'hello@sakthivelraja.ai';
const COLUMNS = ['received_ist', 'name', 'contact', 'business', 'message', 'language', 'page', 'source', 'emailed'];

require_once __DIR__ . '/../sem/lib/Http.php'; // UserError
require_once __DIR__ . '/../sem/lib/RateLimit.php';

ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function reply(int $status, array $body): void
{
    http_response_code($status);
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($body, JSON_UNESCAPED_UNICODE);
    } else { // form sent without JavaScript
        header('Content-Type: text/html; charset=utf-8');
        $msg = htmlspecialchars($body['error'] ?? 'Thank you. Your enquiry has reached Sakthivel Raja.');
        echo "<!DOCTYPE html><meta charset=utf-8><meta name=viewport content='width=device-width'><title>Enquiry</title><p>$msg</p><p><a href='/'>Back to sakthivelraja.ai</a></p>";
    }
    exit;
}

/** One line of user text: no control characters, limited length. */
function field(string $key, int $max): string
{
    $v = $_POST[$key] ?? '';
    $v = is_string($v) ? mb_scrub($v, 'UTF-8') : '';
    return mb_substr(trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $v)), 0, $max);
}

/** Stops a spreadsheet from running a cell that starts like a formula. */
function cell(string $v): string
{
    return preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
}

function save(array $lead): bool
{
    $dir = dirname((string) realpath($_SERVER['DOCUMENT_ROOT'])) . '/leads';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return false;
    $fh = @fopen($dir . '/leads.csv', 'a');
    if (!$fh) return false;
    flock($fh, LOCK_EX);
    $ok = true;
    if (fstat($fh)['size'] === 0) {
        fwrite($fh, "\xEF\xBB\xBF"); // so Excel shows Tamil text correctly
        $ok = fputcsv($fh, COLUMNS, ',', '"', '') !== false;
    }
    $ok = $ok && fputcsv($fh, array_map('cell', array_values($lead)), ',', '"', '') !== false;
    fclose($fh);
    return $ok;
}

function notify(array $lead): bool
{
    $body = "New enquiry from sakthivelraja.ai\n\n";
    foreach ($lead as $k => $v) $body .= ucfirst($k) . ': ' . ($v === '' ? '-' : $v) . "\n";
    $headers = ['From' => 'sakthivelraja.ai <' . LEAD_EMAIL . '>', 'MIME-Version' => '1.0',
        'Content-Type' => 'text/plain; charset=utf-8', 'Content-Transfer-Encoding' => 'base64'];
    if (filter_var($lead['contact'], FILTER_VALIDATE_EMAIL)) $headers['Reply-To'] = $lead['contact'];
    $subject = '=?UTF-8?B?' . base64_encode('New lead: ' . mb_substr($lead['name'], 0, 30)) . '?=';
    return @mail(LEAD_EMAIL, $subject, chunk_split(base64_encode($body)), $headers, '-f' . LEAD_EMAIL);
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') reply(405, ['error' => 'Please use the enquiry form.']);
if (field('website', 200) !== '') reply(200, ['ok' => true]); // hidden field: only bots fill it

$lead = [
    'received_ist' => (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d H:i'),
    'name' => field('name', 100),
    'contact' => field('contact', 120),
    'business' => field('business', 120),
    'message' => field('message', 1500),
    'language' => field('language', 5),
    'page' => field('page', 200),
    'source' => field('source', 200),
];
$isEmail = filter_var($lead['contact'], FILTER_VALIDATE_EMAIL) !== false;
$isPhone = preg_match('/^[\d\s+().\-]+$/', $lead['contact']) && preg_match('/^\d{10,15}$/', preg_replace('/\D/', '', $lead['contact']));
if ($lead['name'] === '') reply(422, ['error' => 'Please enter your name.', 'field' => 'name']);
if (!$isEmail && !$isPhone) reply(422, ['error' => 'Please enter a valid phone number or email.', 'field' => 'contact']);

try {
    RateLimit::hit('lead', 30);
} catch (UserError $e) {
    reply(429, ['error' => 'Too many requests. Please try again later.']);
}

$emailed = notify($lead);
$saved = save($lead + ['emailed' => $emailed ? 'yes' : 'no']);
if (!$emailed) error_log('lead.php: notification email was not accepted by the mail server');
if (!$saved) error_log('lead.php: could not write leads.csv');
if (!$emailed && !$saved) reply(500, ['error' => 'Could not send your enquiry.']);
reply(200, ['ok' => true]);

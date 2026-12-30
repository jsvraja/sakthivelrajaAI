<?php
// Receives the enquiry form on every page (see assets/js/lead.js).
// Each lead is (1) mailed to SELLER_EMAIL through the course shop's mail setup (Resend) and
// (2) appended to course-store/leads.csv, NEXT TO public_html, which no web address can reach.
// The hosting server's own mail can vanish without an error, so it never counts as delivered here.
// The form in front of a free book comes here too (field "book"). Its readers go to course-store/free-readers.csv
// and are mailed only if that file cannot be written, so downloads never use up the mail quota the shop needs.
declare(strict_types=1);

const FREE_BOOKS = [
    'sontha-kaniniyil-sontha-ai' => '/books/free/sontha-kaniniyil-sontha-ai.pdf',
    'your-own-ai' => '/books/free/your-own-ai.pdf', // the same book in English
    // the free checklist on the job search book's pages
    'resume-checklist-en' => '/books/free/resume-checklist-english.pdf',
    'resume-checklist-ta' => '/books/free/resume-checklist-tamil.pdf',
];

require_once __DIR__ . '/../sem/lib/Http.php'; // UserError
require_once __DIR__ . '/../sem/lib/RateLimit.php';
require_once __DIR__ . '/../courses/lib/Shop.php';
require_once __DIR__ . '/../courses/lib/FakeEntry.php';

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
        $pdf = $body['download'] ?? '';
        $msg = htmlspecialchars($body['error'] ?? ($pdf ? 'Thank you. Your book is ready.' : 'Thank you. Your enquiry has reached Sakthivel Raja.'));
        if ($pdf) $msg .= " <a href='$pdf' download>Download the PDF</a>";
        echo "<!DOCTYPE html><meta charset=utf-8><meta name=viewport content='width=device-width'><title>sakthivelraja.ai</title><p>$msg</p><p><a href='/'>Back to sakthivelraja.ai</a></p>";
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

function save(string $dir, string $name, array $lead): bool
{
    if (!is_dir($dir) && !@mkdir($dir, 0700, true)) return false;
    $file = "$dir/$name";
    $fh = @fopen($file, 'a');
    if (!$fh) return false;
    @chmod($file, 0600);
    flock($fh, LOCK_EX);
    $ok = true;
    if (fstat($fh)['size'] === 0) {
        fwrite($fh, "\xEF\xBB\xBF"); // so Excel shows Tamil text correctly
        $ok = fputcsv($fh, array_keys($lead), ',', '"', '') !== false;
    }
    $ok = $ok && fputcsv($fh, array_map('cell', array_values($lead)), ',', '"', '') !== false;
    fclose($fh);
    return $ok;
}

/** @return string resend, server (accepted by the hosting server, may not arrive) or no */
function notify(string $dir, array $lead): string
{
    $body = "New enquiry from sakthivelraja.ai\n\n";
    foreach ($lead as $k => $v) $body .= ucfirst($k) . ': ' . ($v === '' ? '-' : $v) . "\n";
    $replyTo = filter_var($lead['contact'], FILTER_VALIDATE_EMAIL) ? $lead['contact'] : '';
    return (new Shop($dir))->mailEnquiry('New lead: ' . mb_substr($lead['name'], 0, 30), $body, $replyTo);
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
if ($fake = FakeEntry::find($lead['name'], $lead['contact'])) {
    reply(422, ['error' => $fake === 'name' ? 'Please enter your real name.' : 'Please enter your own phone number or email.', 'field' => $fake, 'fake' => true]);
}

try {
    RateLimit::hit('lead', 30);
} catch (UserError $e) {
    reply(429, ['error' => 'Too many requests. Please try again later.']);
}

$dir = getenv('COURSE_STORE') ?: dirname((string) realpath(__DIR__), 2) . '/course-store'; // as in courses/api.php
if (($book = field('book', 60)) !== '') {
    if (!isset(FREE_BOOKS[$book])) reply(404, ['error' => 'This book is not available.']);
    $reader = array_diff_key($lead, ['business' => 1, 'message' => 1])
        + ['book' => $book, 'wants_updates' => field('updates', 5) === 'yes' ? 'yes' : 'no'];
    if (!save($dir, 'free-readers.csv', $reader)) {
        error_log('lead.php: could not write free-readers.csv');
        if (notify($dir, $reader) !== 'resend') reply(500, ['error' => 'Could not save your details.']);
    }
    reply(200, ['ok' => true, 'download' => FREE_BOOKS[$book]]);
}
$emailed = notify($dir, $lead);
$saved = save($dir, 'leads.csv', $lead + ['emailed' => $emailed]);
if (!$saved) error_log('lead.php: could not write leads.csv');
if ($emailed !== 'resend' && !$saved) reply(500, ['error' => 'Could not send your enquiry.']);
reply(200, ['ok' => true]);

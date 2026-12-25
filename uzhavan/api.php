<?php
// Uzhavan AI voice demo. Routes (see .htaccess): status, ask.
// Errors are short codes; index.html holds the Tamil text for each.
declare(strict_types=1);

require_once __DIR__ . '/../sem/lib/Http.php'; // UserError
require_once __DIR__ . '/../sem/lib/RateLimit.php';
require_once __DIR__ . '/lib/Voice.php';

const PER_VISITOR_PER_HOUR = 10;

ini_set('display_errors', '0');
set_time_limit(150);
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
header('Content-Type: application/json; charset=utf-8');

function send(array $body, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

$voice = new Voice(getenv('COURSE_STORE') ?: dirname((string) realpath(__DIR__), 2) . '/course-store'); // as in courses/api.php
$route = is_string($_GET['r'] ?? null) ? $_GET['r'] : '';

try {
    if ($route === 'status') send(['ready' => $voice->ready(), 'open' => $voice->open()]);
    if ($route !== 'ask') send(['error' => 'notfound'], 404);
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') send(['error' => 'method'], 405);
    // Other websites must not spend this site's questions from their visitors' browsers.
    if (!in_array($_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin', ['same-origin', 'none'], true)) send(['error' => 'origin'], 403);
    if (!$voice->ready()) throw new UserError('soon', 503);

    $audio = $_FILES['audio'] ?? null;
    $typed = $_POST['text'] ?? '';
    $question = is_string($typed) ? Voice::question($typed) : '';
    $type = '';
    if ($audio !== null) {
        if (!is_int($audio['error']) || $audio['error'] !== UPLOAD_ERR_OK || $audio['size'] < 1) throw new UserError('audio', 422);
        if ($audio['size'] > Voice::MAX_AUDIO_BYTES) throw new UserError('long', 413);
        $type = strtolower(trim(explode(';', (string) $audio['type'])[0]));
        if (!isset(Voice::AUDIO_TYPES[$type])) throw new UserError('audio', 422);
    } elseif ($question === '') {
        throw new UserError('empty', 422);
    }

    try {
        RateLimit::hit('uzhavan', PER_VISITOR_PER_HOUR);
    } catch (UserError $e) {
        throw new UserError('slow', 429);
    }
    $voice->take();

    if ($audio !== null) $question = $voice->transcribe($audio['tmp_name'], $type);
    if ($question === '') throw new UserError('empty', 422);
    $answer = $voice->answer($question);
    send(['question' => $question, 'answer' => $answer, 'audio' => $voice->speak($answer)]);
} catch (UserError $e) {
    send(['error' => $e->getMessage()], $e->status);
} catch (Throwable $e) {
    error_log('uzhavan: ' . get_class($e) . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
    send(['error' => 'service'], 500);
}

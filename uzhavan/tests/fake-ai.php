<?php
// Stand-in for api.sarvam.ai and api.anthropic.com, used by run.php. FAKE_DIR/mode picks what goes wrong.
$dir = getenv('FAKE_DIR');
$mode = is_file("$dir/mode") ? trim(file_get_contents("$dir/mode")) : '';
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$body = json_decode((string) file_get_contents('php://input'), true);
file_put_contents("$dir/calls.jsonl", json_encode(['path' => $path, 'body' => $body ?? $_POST, 'file' => $_FILES['file'] ?? null], JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);
header('Content-Type: application/json');
function out(array $d, int $status = 200): never { http_response_code($status); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); }

if (str_starts_with($path, '/v1/messages')) {
    if (($_SERVER['HTTP_X_API_KEY'] ?? $_SERVER['HTTP_AUTHORIZATION'] ?? '') !== 'Bearer claude-good') out(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401);
    $long = str_repeat('இலையின் நிறத்தைப் பாருங்கள். ', 60);
    $text = $mode === 'long' ? $long : 'தழைச்சத்து குறைவாக இருக்கலாம். வயலில் தண்ணீர் தேங்குகிறதா என்று பாருங்கள்.';
    out(['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => $body['model'], 'content' => $mode === 'refusal' ? [] : [['type' => 'text', 'text' => $text, 'citations' => null]],
        'stop_reason' => $mode === 'refusal' ? 'refusal' : 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 10, 'output_tokens' => 10]]);
}
if (($_SERVER['HTTP_API_SUBSCRIPTION_KEY'] ?? '') !== 'sarvam-good') out(['error' => ['code' => 'invalid_api_key_error', 'message' => 'bad key']], 403);
if ($path === '/speech-to-text') out(['request_id' => 'r', 'transcript' => $mode === 'silence' ? '' : 'நெல் இலை மஞ்சளா மாறுது ஏன்?', 'language_code' => 'ta-IN']);
if ($path === '/text-to-speech') $mode === 'mute' ? out(['error' => ['code' => 'insufficient_quota_error']], 402) : out(['request_id' => 'r', 'audios' => [base64_encode('mp3')]]);
out([], 404);

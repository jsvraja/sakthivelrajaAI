<?php
// php uzhavan/tests/run.php : the voice API over HTTP against stand-ins for Sarvam and Claude.
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/uzhavan-test-' . getmypid();
foreach ([$tmp, "$tmp/store", "$tmp/fake"] as $d) mkdir($d, 0777, true);
$env = ['COURSE_STORE' => "$tmp/store", 'FAKE_DIR' => "$tmp/fake", 'TMPDIR' => $tmp, 'NO_PROXY' => '127.0.0.1', 'no_proxy' => '127.0.0.1',
    'UZHAVAN_SARVAM_URL' => 'http://127.0.0.1:8196', 'UZHAVAN_CLAUDE_URL' => 'http://127.0.0.1:8196'] + getenv();
$log = ['file', "$tmp/server.log", 'a'];
$procs = [
    proc_open([PHP_BINARY, '-S', '127.0.0.1:8196', __DIR__ . '/fake-ai.php'], [1 => $log, 2 => $log], $p1, null, $env),
    proc_open([PHP_BINARY, '-S', '127.0.0.1:8197', '-t', dirname(__DIR__, 2), __DIR__ . '/dev-router.php'], [1 => $log, 2 => $log], $p2, null, $env),
];
usleep(600000);
register_shutdown_function(function () use ($procs) { foreach ($procs as $p) proc_terminate($p); });

$failed = 0;
function check(string $what, bool $ok): void
{
    global $failed;
    echo ($ok ? 'ok    ' : 'FAIL  ') . $what . "\n";
    if (!$ok) $failed++;
}
/** @return array{0:int,1:mixed} */
function http(string $path, $post = null, array $headers = []): array
{
    $ch = curl_init("http://127.0.0.1:8197/uzhavan/$path");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_PROXY => '', CURLOPT_HTTPHEADER => $headers]);
    if ($post !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $post);
    $raw = (string) curl_exec($ch);
    return [curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode($raw, true)];
}
function setup(array $config = [], string $mode = '', int $used = 0): void
{
    global $tmp;
    $config += ['SARVAM_API_KEY' => 'sarvam-good', 'ANTHROPIC_API_KEY' => 'claude-good'];
    file_put_contents("$tmp/store/config.php", '<?php return ' . var_export($config, true) . ';');
    file_put_contents("$tmp/fake/mode", $mode);
    file_put_contents("$tmp/fake/calls.jsonl", '');
    file_put_contents("$tmp/store/voice-usage.json", json_encode(['day' => (new DateTime('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d'), 'questions' => $used]));
    foreach (glob("$tmp/thedal-rl/*") as $f) unlink($f);
    usleep(10000);
}
function calls(): array
{
    global $tmp;
    return array_map(fn($l) => json_decode($l, true), file("$tmp/fake/calls.jsonl", FILE_IGNORE_NEW_LINES));
}
function used(): int
{
    global $tmp;
    return json_decode(file_get_contents("$tmp/store/voice-usage.json"), true)['questions'];
}
function voice(string $bytes = 'sound', string $type = 'audio/webm;codecs=opus'): array
{
    return ['audio' => new CURLStringFile($bytes, 'question', $type)];
}

setup(['ANTHROPIC_API_KEY' => '']);
check('closed until both keys are set', http('api/status')[1] === ['ready' => false, 'open' => false] && http('api/ask', ['text' => 'a']) === [503, ['error' => 'soon']] && !calls());

setup();
check('open when both keys are set', http('api/status')[1] === ['ready' => true, 'open' => true]);
[$status, $r] = http('api/ask', voice());
$c = calls();
check('a voice question gets a written and spoken answer', $status === 200 && $r['question'] === 'நெல் இலை மஞ்சளா மாறுது ஏன்?' && str_starts_with($r['answer'], 'தழைச்சத்து') && base64_decode($r['audio']) === 'mp3');
check('the recording goes to Sarvam as Tamil', $c[0]['path'] === '/speech-to-text' && $c[0]['body']['language_code'] === 'ta-IN' && $c[0]['file']['type'] === 'audio/webm' && $c[0]['file']['name'] === 'question.webm');
check('Claude gets the question and the rules', $c[1]['body']['messages'][0]['content'] === $r['question'] && str_contains(json_encode($c[1]['body']['system']), 'Never give a dose') && $c[1]['body']['model'] === 'claude-haiku-5-5' && $c[1]['body']['output_config']['effort'] === 'low');
check('the answer is what gets spoken', $c[2]['path'] === '/text-to-speech' && $c[2]['body']['text'] === $r['answer'] && $c[2]['body']['language_code'] === 'ta-IN');
check('it counts as one question', used() === 1);

setup();
check('a typed question skips speech to text', http('api/ask', ['text' => " தை \n மாதம் "])[1]['question'] === 'தை மாதம்' && count(calls()) === 2);
check('Safari recordings are accepted', http('api/ask', voice('sound', 'audio/mp4'))[0] === 200 && calls()[2]['file']['name'] === 'question.m4a');

setup();
check('nothing is spent on an empty, wrong or oversized upload', http('api/ask', ['text' => ' ']) === [422, ['error' => 'empty']] && http('api/ask', voice('x', 'text/html')) === [422, ['error' => 'audio']]
    && http('api/ask', voice(str_repeat('x', 1500001))) === [413, ['error' => 'long']] && http('api/ask')[0] === 405 && !calls() && used() === 0);
check('another website cannot spend questions', http('api/ask', ['text' => 'a'], ['Sec-Fetch-Site: cross-site'])[0] === 403 && !calls());

setup([], 'silence');
check('silence is reported and Claude is not called', http('api/ask', voice()) === [422, ['error' => 'empty']] && count(calls()) === 1);
setup([], 'mute');
check('without speech the written answer still arrives', ($r = http('api/ask', voice())) && $r[0] === 200 && $r[1]['audio'] === null && $r[1]['answer'] !== '');
setup([], 'refusal');
check('a declined question is reported', http('api/ask', ['text' => 'a']) === [422, ['error' => 'declined']]);
setup([], 'long');
$r = http('api/ask', ['text' => 'a'])[1];
$spoken = calls()[1]['body']['text'];
check('a long answer is spoken up to a full sentence', mb_strlen($r['answer']) > 1000 && mb_strlen($spoken) <= 700 && mb_strlen($spoken) > 600 && str_ends_with($spoken, '.'));
setup(['SARVAM_API_KEY' => 'bad']);
check('a bad Sarvam key gives a plain error', http('api/ask', voice()) === [502, ['error' => 'service']]);
setup(['ANTHROPIC_API_KEY' => 'bad']);
check('a bad Claude key gives a plain error', http('api/ask', ['text' => 'a']) === [502, ['error' => 'service']]);

setup(['VOICE_QUESTIONS_PER_DAY' => '3'], '', 2);
check('the daily limit stops paid calls', http('api/ask', ['text' => 'a'])[0] === 200 && http('api/ask', ['text' => 'a']) === [429, ['error' => 'full']] && count(calls()) === 2 && http('api/status')[1]['open'] === false);
file_put_contents("$tmp/store/voice-usage.json", '{"day":"2020-01-01","questions":3}');
check('the next day starts again', http('api/ask', ['text' => 'a'])[0] === 200 && used() === 1);
setup(['VOICE_QUESTIONS_PER_DAY' => '0']);
check('0 closes the demo', http('api/ask', ['text' => 'a'])[0] === 429 && !calls());
setup();
unlink("$tmp/store/voice-usage.json");
mkdir("$tmp/store/voice-usage.json");
check('no count, no paid calls', http('api/ask', ['text' => 'a'])[0] === 429 && !calls());
rmdir("$tmp/store/voice-usage.json");
setup();
for ($i = 0; $i < 10; $i++) http('api/ask', ['text' => 'a']);
check('10 questions an hour per visitor', http('api/ask', ['text' => 'a']) === [429, ['error' => 'slow']] && used() === 10);

check('nothing a visitor said is in the log', !str_contains(file_get_contents("$tmp/server.log"), 'நெல்'));
foreach (['lib/Voice.php', 'tests/run.php', 'README.md'] as $f) check("$f is not served", http($f)[0] === 403);
echo $failed ? "\n$failed FAILED (log: $tmp/server.log)\n" : "\nAll passed\n";
exit($failed ? 1 : 0);

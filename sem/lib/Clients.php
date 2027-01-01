<?php
// Client list, stored on the server in one file so it works from any laptop or phone.
// Only available when ACCESS_KEY is set, because it holds client names and phone numbers.
// The file starts with a PHP exit line, so even if .htaccess is ignored it never shows its contents.

final class Clients
{
    private const GUARD = "<?php http_response_code(404); exit; ?>\n";
    public const STAGES = ['lead', 'audit-sent', 'active', 'paused', 'lost'];
    public const PACKAGES = ['', 'starter', 'growth', 'website-growth', 'custom'];

    public static function enabled(): bool
    {
        return (string) Config::get('ACCESS_KEY', '') !== '';
    }

    public static function file(): string
    {
        $dir = (string) Config::get('DATA_DIR', dirname(__DIR__) . '/data');
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        return rtrim($dir, '/') . '/clients.php';
    }

    private static function guard(): void
    {
        if (!self::enabled()) throw new UserError('Set an ACCESS_KEY in config.php to turn on the client list (it keeps client phone numbers, so it must be private).', 403);
    }

    /** Runs $fn on the list under an exclusive lock and saves what it returns. */
    private static function update(callable $fn): array
    {
        $fh = @fopen(self::file(), 'c+');
        if (!$fh) throw new UserError("Couldn't open the client list file on the server. Check that sem/data is writable.", 500);
        flock($fh, LOCK_EX);
        try {
            $list = $fn(self::decode((string) stream_get_contents($fh)));
            ftruncate($fh, 0);
            rewind($fh);
            fwrite($fh, self::GUARD . json_encode(array_values($list), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            fflush($fh);
            return $list;
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    private static function decode(string $raw): array
    {
        if (str_starts_with($raw, self::GUARD)) $raw = substr($raw, strlen(self::GUARD));
        $d = json_decode($raw, true);
        return is_array($d) ? $d : [];
    }

    public static function all(): array
    {
        self::guard();
        $f = self::file();
        $list = is_file($f) ? self::decode((string) file_get_contents($f)) : [];
        usort($list, fn($a, $b) => strcmp($b['updatedAt'] ?? '', $a['updatedAt'] ?? ''));
        return $list;
    }

    /** Creates or updates a client from user input. Returns the saved client. */
    public static function save(array $in): array
    {
        self::guard();
        $s = fn($k, $max) => mb_substr(trim((string) ($in[$k] ?? '')), 0, $max);
        $name = $s('name', 120);
        if ($name === '') throw new UserError('Client name is required.');
        $website = $s('website', 300);
        if ($website !== '') {
            try {
                $website = Http::normalizeUrl($website);
            } catch (Throwable $e) {
                throw new UserError('That website address does not look right.');
            }
        }
        $stage = (string) ($in['stage'] ?? '');
        $stage = in_array($stage, self::STAGES, true) ? $stage : 'lead';
        $package = (string) ($in['package'] ?? '');
        $package = in_array($package, self::PACKAGES, true) ? $package : '';
        $currency = preg_match('/^[A-Z]{3}$/', (string) ($in['currency'] ?? '')) ? $in['currency'] : 'INR'; // clients saved before currencies existed are in rupees
        $fee = max(0, min(10_000_000, (int) ($in['fee'] ?? 0)));
        $id = preg_replace('/[^a-z0-9]/', '', (string) ($in['id'] ?? ''));
        $now = gmdate('c');
        $saved = null;
        self::update(function (array $list) use ($id, $name, $website, $stage, $package, $fee, $currency, $s, $now, &$saved) {
            $fields = ['name' => $name, 'contact' => $s('contact', 120), 'phone' => $s('phone', 40), 'town' => $s('town', 80),
                'website' => $website, 'mapsQuery' => $s('mapsQuery', 160), 'stage' => $stage, 'package' => $package, 'fee' => $fee, 'currency' => $currency,
                'notes' => $s('notes', 2000), 'updatedAt' => $now];
            foreach ($list as &$c) {
                if ($id !== '' && $c['id'] === $id) {
                    $c = array_merge($c, $fields);
                    $saved = $c;
                    return $list;
                }
            }
            unset($c);
            if (count($list) >= 500) throw new UserError('The client list is full (500).');
            $saved = ['id' => bin2hex(random_bytes(6)), 'createdAt' => $now, 'history' => []] + $fields;
            $list[] = $saved;
            return $list;
        });
        return $saved;
    }

    public static function delete(string $id): void
    {
        self::guard();
        self::update(fn(array $list) => array_values(array_filter($list, fn($c) => $c['id'] !== $id)));
    }

    /** Adds one result to a client's history: an SEO score or a Maps score. Keeps the last 36. */
    public static function log(string $id, array $in): array
    {
        self::guard();
        $kind = in_array($in['kind'] ?? '', ['seo', 'maps'], true) ? $in['kind'] : throw new UserError('Unknown result type.');
        $entry = ['kind' => $kind, 'date' => gmdate('c'), 'score' => max(0, min(100, (int) ($in['score'] ?? 0)))];
        if ($kind === 'seo') $entry += ['url' => mb_substr((string) ($in['url'] ?? ''), 0, 300), 'issues' => (int) ($in['issues'] ?? 0)];
        else $entry += ['rating' => isset($in['rating']) ? (float) $in['rating'] : null, 'reviews' => (int) ($in['reviews'] ?? 0)];
        $saved = null;
        self::update(function (array $list) use ($id, $entry, &$saved) {
            foreach ($list as &$c) {
                if ($c['id'] === $id) {
                    $c['history'] = array_slice(array_merge([$entry], $c['history'] ?? []), 0, 36);
                    $c['updatedAt'] = $entry['date'];
                    $saved = $c;
                }
            }
            unset($c);
            if (!$saved) throw new UserError('Client not found.', 404);
            return $list;
        });
        return $saved;
    }
}

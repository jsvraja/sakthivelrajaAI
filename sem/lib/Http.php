<?php
// Safe fetching of user-supplied URLs: http(s) only, no private / loopback / link-local /
// cloud-metadata addresses, redirects re-checked at every hop, the checked IP is pinned
// (CURLOPT_RESOLVE) so DNS can't be swapped between check and connect, size and time limits.

final class UserError extends Exception
{
    public function __construct(string $message, public int $status = 400)
    {
        parent::__construct($message);
    }
}

final class Http
{
    const MAX_BYTES = 4194304;
    const UA = 'Mozilla/5.0 (compatible; ThedalBot/0.1; +https://sakthivelraja.ai/sem/)';

    public static function normalizeUrl(string $input): string
    {
        $s = trim($input);
        if ($s === '') throw new UserError('Please enter a website URL.');
        if (preg_match('~^[a-z][a-z0-9+.-]*://~i', $s) && !preg_match('~^https?://~i', $s)) {
            throw new UserError('Only http and https URLs are supported.');
        }
        if (!preg_match('~^https?://~i', $s)) $s = 'https://' . $s;
        $p = parse_url($s);
        if (!$p || empty($p['host'])) throw new UserError("That doesn't look like a valid URL.");
        if (isset($p['user']) || isset($p['pass'])) throw new UserError("URLs with passwords aren't allowed.");
        $scheme = strtolower($p['scheme']);
        $host = strtolower($p['host']);
        $port = isset($p['port']) ? ':' . $p['port'] : '';
        $path = $p['path'] ?? '/';
        if ($path === '') $path = '/';
        $query = isset($p['query']) ? '?' . $p['query'] : '';
        return "$scheme://$host$port$path$query";
    }

    public static function resolve(string $url, ?string $base = null): ?string
    {
        if ($url === '' || preg_match('~^(mailto:|tel:|javascript:|data:|#)~i', $url)) return null;
        if (preg_match('~^https?://~i', $url)) return $url;
        if (!$base) return null;
        $b = parse_url($base);
        $origin = $b['scheme'] . '://' . $b['host'] . (isset($b['port']) ? ':' . $b['port'] : '');
        if (str_starts_with($url, '//')) return $b['scheme'] . ':' . $url;
        if (str_starts_with($url, '/')) return $origin . $url;
        if (str_starts_with($url, '?')) return $origin . ($b['path'] ?? '/') . $url;
        $dir = preg_replace('~/[^/]*$~', '/', $b['path'] ?? '/');
        $path = $dir . $url;
        $out = [];
        foreach (explode('/', $path) as $seg) {
            if ($seg === '..') array_pop($out);
            elseif ($seg !== '.') $out[] = $seg;
        }
        return $origin . implode('/', $out);
    }

    public static function isPrivateIp(string $ip): bool
    {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
            || preg_match('/^(100\.(6[4-9]|[7-9]\d|1[01]\d|12[0-7])\.|0\.|169\.254\.|::ffff:(10|127|169\.254|192\.168|172\.(1[6-9]|2\d|3[01]))\.)/i', $ip)
            || preg_match('/^(fc|fd|fe80|ff)/i', $ip);
    }

    /** @return string[] public IPs for the host (empty in dev-proxy mode) */
    private static function checkHost(string $host): array
    {
        $host = trim($host, '[]');
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.internal')) {
            throw new UserError("Private or local addresses can't be scanned.");
        }
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            $ips = gethostbynamel($host) ?: [];
            $v6 = @dns_get_record($host, DNS_AAAA) ?: [];
            foreach ($v6 as $r) if (!empty($r['ipv6'])) $ips[] = $r['ipv6'];
            if (!$ips) {
                // Dev only: sandboxes where DNS goes through an egress proxy. Never set in production.
                if (getenv('SEM_DEV_PROXY_DNS') === '1') return [];
                throw new UserError("Couldn't find the website \"$host\". Check the spelling.");
            }
        }
        foreach ($ips as $ip) {
            if (self::isPrivateIp($ip)) throw new UserError("Private or local addresses can't be scanned.");
        }
        return $ips;
    }

    private static function handle(string $url, string $method, int $timeout, bool $readBody)
    {
        $p = parse_url($url);
        $ips = self::checkHost($p['host']);
        $port = $p['port'] ?? ($p['scheme'] === 'https' ? 443 : 80);
        $ch = curl_init($url);
        $st = new stdClass();
        $st->body = '';
        $st->headers = [];
        $opts = [
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(8, $timeout),
            CURLOPT_USERAGENT => self::UA,
            CURLOPT_ENCODING => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: en-IN,en;q=0.9,ta;q=0.8'],
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use ($st) {
                if (preg_match('~^HTTP/~', $line)) $st->headers = [];
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) $st->headers[strtolower(trim($parts[0]))] = trim($parts[1]);
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use ($st, $readBody) {
                if (!$readBody) return 0; // stop after headers
                $st->body .= $chunk;
                return strlen($st->body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ];
        if ($method === 'HEAD') $opts[CURLOPT_NOBODY] = true;
        if ($ips) $opts[CURLOPT_RESOLVE] = [$p['host'] . ':' . $port . ':' . (str_contains($ips[0], ':') ? '[' . $ips[0] . ']' : $ips[0])];
        curl_setopt_array($ch, $opts);
        return [$ch, $st];
    }

    private static function result($ch, string $url, string $body, array $headers): array
    {
        return [
            'status' => (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE),
            'headers' => $headers,
            'body' => $body,
            'bytes' => strlen($body),
            'ttfbMs' => (int) round(curl_getinfo($ch, CURLINFO_STARTTRANSFER_TIME) * 1000),
            'url' => $url,
            'errno' => curl_errno($ch),
            'error' => curl_error($ch),
        ];
    }

    /** Fetch one URL following up to $maxRedirects redirects, each hop re-validated. */
    public static function get(string $input, array $o = []): array
    {
        $method = $o['method'] ?? 'GET';
        $timeout = $o['timeout'] ?? 15;
        $max = $o['maxRedirects'] ?? 5;
        $readBody = $o['readBody'] ?? true;
        $url = self::normalizeUrl($input);
        $redirects = [];
        $t0 = microtime(true);
        for ($hop = 0; $hop <= $max; $hop++) {
            [$ch, $st] = self::handle($url, $method, $timeout, $readBody);
            curl_exec($ch);
            $r = self::result($ch, $url, $st->body, $st->headers);
            curl_close($ch);
            $aborted = in_array($r['errno'], [CURLE_WRITE_ERROR, 23], true);
            if ($r['errno'] && !$aborted) {
                if ($r['errno'] === CURLE_OPERATION_TIMEDOUT) throw new UserError('The website took too long to respond.', 504);
                throw new UserError("Couldn't connect to " . parse_url($url, PHP_URL_HOST) . ': ' . $r['error'], 502);
            }
            if ($r['status'] >= 300 && $r['status'] < 400 && !empty($r['headers']['location'])) {
                $next = self::resolve($r['headers']['location'], $url);
                if (!$next || !preg_match('~^https?://~i', $next)) throw new UserError('Redirect to an unsupported URL.');
                $redirects[] = ['from' => $url, 'to' => $next, 'status' => $r['status']];
                if ($hop === $max) break;
                $url = self::normalizeUrl($next);
                continue;
            }
            return $r + ['finalUrl' => $url, 'redirects' => $redirects, 'totalMs' => (int) round((microtime(true) - $t0) * 1000)];
        }
        if ($max === 0) return ['status' => 301, 'headers' => [], 'body' => '', 'bytes' => 0, 'ttfbMs' => 0, 'url' => $input, 'finalUrl' => $url, 'redirects' => $redirects, 'totalMs' => 0];
        throw new UserError('Too many redirects.');
    }

    /** Fetch many URLs in parallel; failures become null. Keys are preserved. */
    public static function many(array $urls, array $o = []): array
    {
        $timeout = $o['timeout'] ?? 8;
        $mh = curl_multi_init();
        $handles = [];
        $out = [];
        foreach ($urls as $k => $u) {
            try {
                $readBody = is_array($u) ? ($u['readBody'] ?? true) : ($o['readBody'] ?? true);
                $url = self::normalizeUrl(is_array($u) ? $u['url'] : $u);
                [$ch, $st] = self::handle($url, $o['method'] ?? 'GET', $timeout, $readBody);
                $handles[$k] = [$ch, $st, $url];
                curl_multi_add_handle($mh, $ch);
            } catch (Throwable $e) {
                $out[$k] = null;
            }
        }
        do {
            $st = curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running && $st === CURLM_OK);
        foreach ($handles as $k => $h) {
            $r = self::result($h[0], $h[2], $h[1]->body, $h[1]->headers);
            $ok = !$r['errno'] || in_array($r['errno'], [CURLE_WRITE_ERROR, 23], true);
            $out[$k] = $ok ? $r + ['finalUrl' => $h[2], 'redirects' => []] : null;
            curl_multi_remove_handle($mh, $h[0]);
            curl_close($h[0]);
        }
        curl_multi_close($mh);
        return $out;
    }

    /** Plain JSON GET for trusted APIs (PageSpeed). */
    public static function json(string $url, int $timeout = 55): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_ENCODING => '']);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_errno($ch) === CURLE_OPERATION_TIMEDOUT ? 'timeout' : curl_error($ch);
        curl_close($ch);
        return ['status' => $status, 'data' => $raw ? json_decode($raw, true) : null, 'error' => $err];
    }
}

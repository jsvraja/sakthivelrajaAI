<?php
// Tiny per-IP hourly limiter stored in the system temp folder (works on shared hosting).
final class RateLimit
{
    public static function hit(string $bucket, int $perHour): void
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
        $dir = sys_get_temp_dir() . '/thedal-rl';
        if (!is_dir($dir)) @mkdir($dir, 0700, true);
        $file = $dir . '/' . md5("$bucket|$ip");
        $fh = @fopen($file, 'c+');
        if (!$fh) return; // never block real users because the temp folder is unavailable
        flock($fh, LOCK_EX);
        $now = time();
        $d = json_decode((string) stream_get_contents($fh), true) ?: ['n' => 0, 'reset' => $now + 3600];
        if ($now > $d['reset']) $d = ['n' => 0, 'reset' => $now + 3600];
        $d['n']++;
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($d));
        flock($fh, LOCK_UN);
        fclose($fh);
        if ($d['n'] > $perHour) throw new UserError('Too many requests. Please wait a bit and try again.', 429);
    }
}

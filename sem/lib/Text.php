<?php
// Text helpers: words, top terms, readability. Mirrors the original JS helpers.
final class Text
{
    private static ?array $stop = null;

    private static function stop(): array
    {
        return self::$stop ??= array_flip(preg_split('/\s+/', "a about above after again against all am an and any are as at be because been before being below between both but by can could did do does doing down during each few for from further had has have having he her here hers herself him himself his how i if in into is it its itself just me more most my myself no nor not now of off on once only or other our ours ourselves out over own same she should so some such than that the their theirs them themselves then there these they this those through to too under until up very was we were what when where which while who whom why will with you your yours yourself yourselves also get got may might must shall us via per etc one two new use used using like make made see well way even many much every want need just can't don't won't it's we're you're i'm let's yes"));
    }

    public static function words(string $text): array
    {
        preg_match_all("/[\p{L}\p{N}][\p{L}\p{N}\p{M}'-]*/u", mb_strtolower($text), $m);
        return array_values(array_filter($m[0], fn($w) => mb_strlen($w) > 1));
    }

    /** Runs of meaningful words: text split at punctuation, small words and the given extra words. */
    public static function chunks(string $text, array $breakAt = []): array
    {
        $stop = self::stop() + array_flip($breakAt);
        $out = [];
        foreach (preg_split('/[^\p{L}\p{N}\p{M}\s\'&-]+|\s[-–—&]\s/u', mb_strtolower($text)) as $part) {
            $run = [];
            foreach (preg_split('/\s+/u', $part, -1, PREG_SPLIT_NO_EMPTY) as $w) {
                $w = trim($w, "'-&");
                if ($w === '' || isset($stop[$w]) || in_array($w, $run, true)) { if ($run) $out[] = $run; $run = []; continue; }
                $run[] = $w;
            }
            if ($run) $out[] = $run;
        }
        return $out;
    }

    public static function topTerms(string $text, int $n = 15): array
    {
        $stop = self::stop();
        $ws = array_values(array_filter(self::words($text), fn($w) => !isset($stop[$w]) && !preg_match('/^\d+$/', $w) && mb_strlen($w) > 2));
        $total = max(1, count($ws));
        $uni = [];
        $bi = [];
        foreach ($ws as $i => $w) {
            $uni[$w] = ($uni[$w] ?? 0) + 1;
            if ($i < count($ws) - 1) {
                $b = $w . ' ' . $ws[$i + 1];
                $bi[$b] = ($bi[$b] ?? 0) + 1;
            }
        }
        $fmt = function ($m) use ($n, $total) {
            $m = array_filter($m, fn($c) => $c >= 2);
            arsort($m);
            $out = [];
            foreach (array_slice($m, 0, $n, true) as $term => $count) {
                $out[] = ['term' => (string) $term, 'count' => $count, 'density' => round($count / $total * 100, 2)];
            }
            return $out;
        };
        return ['single' => $fmt($uni), 'phrases' => $fmt($bi)];
    }

    private static function syllables(string $w): int
    {
        $w = preg_replace('/[^a-z]/', '', strtolower($w));
        if ($w === '') return 0;
        if (strlen($w) <= 3) return 1;
        $w = preg_replace('/^y/', '', preg_replace('/(?:[^laeiouy]es|ed|[^laeiouy]e)$/', '', $w));
        return max(1, preg_match_all('/[aeiouy]{1,2}/', $w));
    }

    /** Flesch reading ease, English only; null when it can't be scored fairly. */
    public static function readingEase(string $text): ?int
    {
        $latin = preg_match_all('/[a-z]/i', $text);
        if ($latin < 200 || $latin / max(mb_strlen($text), 1) < 0.5) return null;
        $sentences = max(1, preg_match_all('/[.!?]+(\s|$)/', $text));
        $ws = self::words($text);
        if (count($ws) < 50) return null;
        if (count($ws) / $sentences > 40) return null;
        $syl = array_sum(array_map([self::class, 'syllables'], $ws));
        $score = 206.835 - 1.015 * (count($ws) / $sentences) - 84.6 * ($syl / count($ws));
        return (int) max(0, min(100, round($score)));
    }

    public static function len(string $s): int
    {
        // Google counts double-width (CJK) characters as 2; Tamil and Latin count per code point.
        $n = 0;
        foreach (mb_str_split($s) as $ch) {
            $n += preg_match('/[\x{1100}-\x{115F}\x{2E80}-\x{A4CF}\x{AC00}-\x{D7A3}\x{F900}-\x{FAFF}\x{FE30}-\x{FE4F}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}]/u', $ch) ? 2 : 1;
        }
        return $n;
    }

    public static function clip(?string $s, int $n): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $s));
        if (mb_strlen($s) <= $n) return $s;
        $cut = mb_substr($s, 0, $n - 1);
        $sp = mb_strrpos($cut, ' ');
        $cut = mb_substr($cut, 0, max($sp === false ? 0 : $sp, (int) ($n * 0.6)));
        return rtrim($cut, ",;:-–| ") . '…';
    }

    public static function title(string $s): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s));
        return preg_replace_callback('/\b\p{Ll}/u', fn($m) => mb_strtoupper($m[0]), $s);
    }

    /** Case-insensitive de-duplication, keeps first spelling and order. */
    public static function uniq(array $a): array
    {
        $seen = [];
        $out = [];
        foreach ($a as $x) {
            $x = trim((string) $x);
            if ($x === '') continue;
            $k = mb_strtolower($x);
            if (isset($seen[$k])) continue;
            $seen[$k] = 1;
            $out[] = $x;
        }
        return $out;
    }
}

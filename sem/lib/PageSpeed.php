<?php
// Google PageSpeed Insights (Lighthouse + Chrome UX Report). Works without a key at low volume;
// results are cached on disk for 30 minutes so re-scans don't use up the free quota.
final class PageSpeed
{
    public static function run(string $url, string $strategy = 'mobile'): array
    {
        $cacheFile = sys_get_temp_dir() . '/thedal-ps2-' . md5($strategy . $url) . '.json';
        if (is_file($cacheFile) && time() - filemtime($cacheFile) < 1800) {
            $c = json_decode((string) file_get_contents($cacheFile), true);
            if ($c) return $c;
        }
        $q = http_build_query(['url' => $url, 'strategy' => $strategy]);
        foreach (['performance', 'accessibility', 'best-practices', 'seo'] as $c) $q .= '&category=' . $c;
        if ($k = Config::get('PAGESPEED_API_KEY')) $q .= '&key=' . urlencode($k);
        $r = Http::json("https://www.googleapis.com/pagespeedonline/v5/runPagespeed?$q");
        if ($r['status'] === 429) {
            sleep(2);
            $r = Http::json("https://www.googleapis.com/pagespeedonline/v5/runPagespeed?$q");
        }
        if ($r['status'] !== 200 || !$r['data']) {
            $msg = $r['data']['error']['message'] ?? ($r['error'] === 'timeout' ? 'PageSpeed timed out' : ($r['error'] ?: "PageSpeed returned {$r['status']}"));
            $quota = $r['status'] === 429 || stripos($msg, 'quota') !== false;
            return ['ok' => false, 'strategy' => $strategy, 'error' => $quota
                ? "Google's free PageSpeed limit is used up for now. Try again in a few minutes, or add a free PAGESPEED_API_KEY for reliable speed data. All other checks still ran."
                : $msg];
        }
        $d = $r['data'];
        $lh = $d['lighthouseResult'] ?? [];
        $audits = $lh['audits'] ?? [];
        $field = $d['loadingExperience']['metrics'] ?? [];
        $fm = fn($k) => isset($field[$k]) ? ['value' => $field[$k]['percentile'], 'rating' => strtolower($field[$k]['category'] ?? '')] : null;
        $lab = fn($k) => isset($audits[$k]) ? ['value' => $audits[$k]['numericValue'] ?? null, 'display' => $audits[$k]['displayValue'] ?? '', 'score' => $audits[$k]['score'] ?? null] : null;
        $opps = [];
        foreach ($audits as $a) {
            if (($a['details']['type'] ?? '') === 'opportunity' && isset($a['score']) && $a['score'] < 0.9) {
                $opps[] = ['id' => $a['id'], 'title' => $a['title'], 'savingsMs' => (int) round($a['details']['overallSavingsMs'] ?? 0), 'savingsBytes' => (int) round($a['details']['overallSavingsBytes'] ?? 0), 'display' => $a['displayValue'] ?? ''];
            }
        }
        usort($opps, fn($a, $b) => $b['savingsMs'] <=> $a['savingsMs']);
        $scores = [];
        foreach ($lh['categories'] ?? [] as $k => $v) $scores[$k] = isset($v['score']) ? (int) round($v['score'] * 100) : null;
        // Failed accessibility rules (colour contrast, focus, names...) from Lighthouse's axe-core run.
        $a11yFails = [];
        foreach ($lh['categories']['accessibility']['auditRefs'] ?? [] as $ref) {
            $a = $audits[$ref['id']] ?? null;
            if (!$a || ($a['scoreDisplayMode'] ?? '') !== 'binary' || ($a['score'] ?? 1) !== 0) continue;
            $its = $a['details']['items'] ?? [];
            $a11yFails[] = [
                'id' => $a['id'], 'title' => $a['title'], 'count' => count($its),
                'items' => array_slice(array_map(fn($i) => ['text' => mb_substr(($i['node']['snippet'] ?? '') . (isset($i['node']['explanation']) ? ' · ' . strtok($i['node']['explanation'], "\n") : ''), 0, 220)], $its), 0, 8),
            ];
        }
        $out = [
            'ok' => true,
            'strategy' => $strategy,
            'scores' => $scores,
            'field' => [
                'overall' => isset($d['loadingExperience']['overall_category']) ? strtolower($d['loadingExperience']['overall_category']) : null,
                'lcp' => $fm('LARGEST_CONTENTFUL_PAINT_MS'), 'inp' => $fm('INTERACTION_TO_NEXT_PAINT'), 'cls' => $fm('CUMULATIVE_LAYOUT_SHIFT_SCORE'),
                'fcp' => $fm('FIRST_CONTENTFUL_PAINT_MS'), 'ttfb' => $fm('EXPERIMENTAL_TIME_TO_FIRST_BYTE'),
            ],
            'lab' => ['lcp' => $lab('largest-contentful-paint'), 'cls' => $lab('cumulative-layout-shift'), 'tbt' => $lab('total-blocking-time'), 'fcp' => $lab('first-contentful-paint'), 'si' => $lab('speed-index')],
            'opportunities' => array_slice($opps, 0, 8),
            'a11yFails' => $a11yFails,
        ];
        @file_put_contents($cacheFile, json_encode($out));
        return $out;
    }
}

<?php
// Turns a plan into files the owner can upload by hand today (Phase 1), in the same shape the
// API integrations will push later (Phase 2). Everything is created PAUSED.
final class Export
{
    const FILES = [
        'google-ads-editor' => ['googleAdsEditor', 'google-ads-editor-import.csv'],
        'keywords' => ['keywords', 'keywords.csv'],
        'meta-bulk' => ['metaBulk', 'meta-ads-bulk-import.csv'],
        'meta-audiences' => ['metaAudiences', 'meta-audiences.csv'],
    ];

    public static function csv(array $headers, array $rows): string
    {
        $cell = function ($v) {
            $s = $v === null ? '' : (is_bool($v) ? ($v ? 'true' : 'false') : (string) $v);
            return preg_match('/[",\r\n]/', $s) ? '"' . str_replace('"', '""', $s) . '"' : $s;
        };
        $lines = [implode(',', array_map($cell, $headers))];
        foreach ($rows as $r) $lines[] = implode(',', array_map(fn($h) => $cell($r[$h] ?? ''), $headers));
        return "\u{FEFF}" . implode("\r\n", $lines) . "\r\n"; // BOM so Excel and Editor read Tamil correctly
    }

    private static function txt($x): string
    {
        return is_array($x) ? (string) ($x['text'] ?? '') : (string) $x;
    }

    private static function okTexts(array $list, int $limit): array
    {
        return array_values(array_filter(array_map([self::class, 'txt'], $list), fn($t) => $t !== '' && Limits::fits($t, $limit)));
    }

    private static function share(array $plan, string $re): float
    {
        foreach ($plan['strategy']['budgetSplit'] ?? [] as $b) if (preg_match($re, $b['channel'])) return (float) $b['percent'];
        return 100;
    }

    private static function bidStrategy(string $s): string
    {
        if (preg_match('/target cpa|tcpa/i', $s)) return 'Target CPA';
        if (preg_match('/conversion value|roas/i', $s)) return 'Maximize conversion value';
        if (preg_match('/maximi[sz]e conversions/i', $s)) return 'Maximize conversions';
        if (preg_match('/manual/i', $s)) return 'Manual CPC';
        return 'Maximize clicks';
    }

    public static function googleAdsEditor(array $plan): ?string
    {
        $g = $plan['google'] ?? null;
        if (!$g) return null;
        $url = $plan['settings']['url'];
        $camp = $g['campaignName'];
        $daily = max(1, (int) round($plan['settings']['monthlyBudget'] * self::share($plan, '/google|search/i') / 100 / 30.4));
        $H = ['Campaign', 'Campaign Type', 'Networks', 'Budget', 'Budget type', 'Bid Strategy Type', 'Campaign Status', 'Ad Group', 'Ad Group Status', 'Keyword', 'Criterion Type', 'Status', 'Final URL', 'Ad type'];
        for ($i = 1; $i <= 15; $i++) $H[] = "Headline $i";
        for ($i = 1; $i <= 4; $i++) $H[] = "Description $i";
        array_push($H, 'Path 1', 'Path 2', 'Link Text', 'Description Line 1', 'Description Line 2', 'Callout text');
        $match = ['exact' => 'Exact', 'phrase' => 'Phrase', 'broad' => 'Broad'];
        $rows = [['Campaign' => $camp, 'Campaign Type' => 'Search', 'Networks' => 'Google search', 'Budget' => $daily, 'Budget type' => 'Daily', 'Bid Strategy Type' => self::bidStrategy($g['bidStrategy']), 'Campaign Status' => 'Paused']];
        foreach ($g['campaignNegatives'] as $n) $rows[] = ['Campaign' => $camp, 'Keyword' => $n, 'Criterion Type' => 'Campaign Negative Broad', 'Status' => 'Enabled'];
        foreach ($g['adGroups'] as $ag) {
            $rows[] = ['Campaign' => $camp, 'Ad Group' => $ag['name'], 'Ad Group Status' => 'Enabled'];
            foreach ($ag['keywords'] as $k) $rows[] = ['Campaign' => $camp, 'Ad Group' => $ag['name'], 'Keyword' => $k['text'], 'Criterion Type' => $match[$k['match']] ?? 'Phrase', 'Status' => 'Enabled', 'Final URL' => $url];
            foreach ($ag['negatives'] as $n) $rows[] = ['Campaign' => $camp, 'Ad Group' => $ag['name'], 'Keyword' => $n, 'Criterion Type' => 'Negative Broad', 'Status' => 'Enabled'];
            $ad = ['Campaign' => $camp, 'Ad Group' => $ag['name'], 'Ad type' => 'Responsive search ad', 'Status' => 'Enabled', 'Final URL' => $url, 'Path 1' => $ag['path1'], 'Path 2' => $ag['path2']];
            foreach (array_slice(self::okTexts($ag['headlines'], Limits::HEADLINE), 0, 15) as $i => $h) $ad['Headline ' . ($i + 1)] = $h;
            foreach (array_slice(self::okTexts($ag['descriptions'], Limits::DESCRIPTION), 0, 4) as $i => $d) $ad['Description ' . ($i + 1)] = $d;
            $rows[] = $ad;
        }
        foreach ($g['sitelinks'] as $s) {
            if (($s['ok'] ?? true) === false) continue;
            $rows[] = ['Campaign' => $camp, 'Link Text' => $s['text'], 'Description Line 1' => $s['line1'], 'Description Line 2' => $s['line2'], 'Final URL' => Http::resolve($s['path'] ?: '/', $url) ?? $url, 'Status' => 'Enabled'];
        }
        foreach (self::okTexts($g['callouts'], Limits::CALLOUT) as $c) $rows[] = ['Campaign' => $camp, 'Callout text' => $c, 'Status' => 'Enabled'];
        return self::csv($H, $rows);
    }

    public static function keywords(array $plan): ?string
    {
        $g = $plan['google'] ?? null;
        if (!$g) return null;
        $H = ['Ad group', 'Keyword', 'Match type', 'Intent', 'Priority', 'Est. CPC band (estimate)'];
        $rows = [];
        foreach ($g['adGroups'] as $ag) foreach ($ag['keywords'] as $k) $rows[] = ['Ad group' => $ag['name'], 'Keyword' => $k['text'], 'Match type' => $k['match'], 'Intent' => $k['intent'], 'Priority' => $k['priority'], 'Est. CPC band (estimate)' => $k['estCpcBand']];
        foreach ($g['campaignNegatives'] as $n) $rows[] = ['Ad group' => '(campaign)', 'Keyword' => $n, 'Match type' => 'negative'];
        return self::csv($H, $rows);
    }

    public static function metaBulk(array $plan): ?string
    {
        $m = $plan['meta'] ?? null;
        if (!$m) return null;
        $opt = ['OUTCOME_LEADS' => 'LEAD_GENERATION', 'OUTCOME_SALES' => 'OFFSITE_CONVERSIONS', 'OUTCOME_TRAFFIC' => 'LINK_CLICKS', 'OUTCOME_AWARENESS' => 'REACH', 'OUTCOME_ENGAGEMENT' => 'POST_ENGAGEMENT', 'OUTCOME_APP_PROMOTION' => 'APP_INSTALLS'];
        $gender = ['all' => '', 'men' => 'Male', 'women' => 'Female'];
        $metaDaily = $plan['settings']['monthlyBudget'] * self::share($plan, '/meta|facebook|instagram/i') / 100 / 30.4;
        $H = ['Campaign Name', 'Campaign Status', 'Campaign Objective', 'Buying Type', 'Ad Set Name', 'Ad Set Run Status', 'Ad Set Daily Budget', 'Optimization Goal', 'Billing Event', 'Countries', 'Gender', 'Age Min', 'Age Max', 'Ad Name', 'Ad Status', 'Title', 'Body', 'Link Description', 'Link', 'Call to Action'];
        $rows = [];
        foreach ($m['adSets'] as $set) {
            $daily = max(1, (int) round($metaDaily * ($set['budgetShare'] ?: 100 / count($m['adSets'])) / 100));
            foreach ($m['ads'] as $ad) {
                $rows[] = [
                    'Campaign Name' => $m['campaignName'], 'Campaign Status' => 'PAUSED', 'Campaign Objective' => $m['objective'], 'Buying Type' => 'AUCTION',
                    'Ad Set Name' => $set['name'], 'Ad Set Run Status' => 'PAUSED', 'Ad Set Daily Budget' => $daily,
                    'Optimization Goal' => $opt[$m['objective']] ?? 'LINK_CLICKS', 'Billing Event' => 'IMPRESSIONS',
                    'Countries' => implode(', ', $set['locations']), 'Gender' => $gender[$set['gender']] ?? '', 'Age Min' => (int) $set['ageMin'], 'Age Max' => (int) $set['ageMax'],
                    'Ad Name' => "{$set['name']} | {$ad['name']}", 'Ad Status' => 'PAUSED', 'Title' => $ad['headline'], 'Body' => $ad['primaryText'],
                    'Link Description' => $ad['description'], 'Link' => $plan['settings']['url'], 'Call to Action' => $ad['cta'],
                ];
            }
        }
        return self::csv($H, $rows);
    }

    public static function metaAudiences(array $plan): ?string
    {
        $m = $plan['meta'] ?? null;
        if (!$m) return null;
        $H = ['Ad set', 'Type', 'Locations', 'Age', 'Gender', 'Interests to add in Ads Manager', 'How to build', 'Budget share %'];
        return self::csv($H, array_map(fn($s) => [
            'Ad set' => $s['name'], 'Type' => $s['type'], 'Locations' => implode('; ', $s['locations']), 'Age' => (int) $s['ageMin'] . '-' . (int) $s['ageMax'], 'Gender' => $s['gender'],
            'Interests to add in Ads Manager' => implode('; ', $s['interests']), 'How to build' => $s['notes'], 'Budget share %' => $s['budgetShare'],
        ], $m['adSets']));
    }
}

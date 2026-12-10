<?php
// Phase 2 entry point (not wired to a route yet). Maps a plan to Google Ads / Meta API operations.
// Safety: dry run by default, owner approval of the exact plan hash, everything PAUSED, daily budget cap.

final class Integrations
{
    public static function planHash(array $plan): string
    {
        return substr(hash('sha256', json_encode($plan)), 0, 16);
    }

    public static function capBudget(float $amount): float
    {
        $cap = (float) Config::get('MAX_DAILY_BUDGET', 0);
        return $cap > 0 ? min($amount, $cap) : $amount;
    }

    private static function share(array $plan, string $re): float
    {
        foreach ($plan['strategy']['budgetSplit'] ?? [] as $b) if (preg_match($re, $b['channel'])) return (float) $b['percent'];
        return 100;
    }

    /** Google Ads API mutate operations (temporary negative IDs, as the API expects). */
    public static function googleOperations(array $plan): array
    {
        $g = $plan['google'] ?? null;
        if (!$g) return [];
        $cid = Config::get('GOOGLE_ADS_CUSTOMER_ID', 'CUSTOMER_ID');
        $txt = fn($x) => is_array($x) ? ($x['text'] ?? '') : (string) $x;
        $daily = self::capBudget(round($plan['settings']['monthlyBudget'] * self::share($plan, '/google|search/i') / 100 / 30.4));
        $camp = "customers/$cid/campaigns/-2";
        $ops = [
            ['campaignBudgetOperation' => ['create' => ['resourceName' => "customers/$cid/campaignBudgets/-1", 'name' => "{$g['campaignName']} budget", 'amountMicros' => (int) ($daily * 1_000_000), 'deliveryMethod' => 'STANDARD']]],
            ['campaignOperation' => ['create' => ['resourceName' => $camp, 'name' => $g['campaignName'], 'status' => 'PAUSED', 'advertisingChannelType' => 'SEARCH', 'campaignBudget' => "customers/$cid/campaignBudgets/-1", 'maximizeConversions' => new stdClass(), 'networkSettings' => ['targetGoogleSearch' => true, 'targetSearchNetwork' => false, 'targetContentNetwork' => false]]]],
        ];
        foreach ($g['adGroups'] as $i => $ag) {
            $rn = "customers/$cid/adGroups/-" . (10 + $i);
            $ops[] = ['adGroupOperation' => ['create' => ['resourceName' => $rn, 'name' => $ag['name'], 'campaign' => $camp, 'status' => 'ENABLED', 'type' => 'SEARCH_STANDARD']]];
            foreach ($ag['keywords'] as $k) $ops[] = ['adGroupCriterionOperation' => ['create' => ['adGroup' => $rn, 'status' => 'ENABLED', 'keyword' => ['text' => $k['text'], 'matchType' => strtoupper($k['match'])]]]];
            foreach ($ag['negatives'] as $n) $ops[] = ['adGroupCriterionOperation' => ['create' => ['adGroup' => $rn, 'negative' => true, 'keyword' => ['text' => $n, 'matchType' => 'BROAD']]]];
            $ok = fn($l, $n) => array_slice(array_map($txt, array_filter($l, fn($h) => ($h['ok'] ?? true) !== false)), 0, $n);
            $ops[] = ['adGroupAdOperation' => ['create' => ['adGroup' => $rn, 'status' => 'ENABLED', 'ad' => ['finalUrls' => [$plan['settings']['url']], 'responsiveSearchAd' => [
                'headlines' => array_map(fn($t) => ['text' => $t], $ok($ag['headlines'], 15)),
                'descriptions' => array_map(fn($t) => ['text' => $t], $ok($ag['descriptions'], 4)),
                'path1' => $ag['path1'], 'path2' => $ag['path2']]]]]];
        }
        foreach ($g['campaignNegatives'] ?? [] as $n) $ops[] = ['campaignCriterionOperation' => ['create' => ['campaign' => $camp, 'negative' => true, 'keyword' => ['text' => $n, 'matchType' => 'BROAD']]]];
        return $ops;
    }

    /** Meta Marketing API calls (campaigns, adsets, ads), all PAUSED. */
    public static function metaOperations(array $plan): array
    {
        $m = $plan['meta'] ?? null;
        if (!$m) return [];
        $daily = $plan['settings']['monthlyBudget'] * self::share($plan, '/meta|facebook|instagram/i') / 100 / 30.4;
        $ops = [['endpoint' => 'campaigns', 'body' => ['name' => $m['campaignName'], 'objective' => $m['objective'], 'status' => 'PAUSED', 'special_ad_categories' => []]]];
        foreach ($m['adSets'] as $s) $ops[] = ['endpoint' => 'adsets', 'body' => ['name' => $s['name'], 'status' => 'PAUSED', 'daily_budget' => (int) round(self::capBudget($daily * $s['budgetShare'] / 100) * 100), 'billing_event' => 'IMPRESSIONS',
            'targeting' => ['age_min' => $s['ageMin'], 'age_max' => $s['ageMax'], 'geo_locations' => ['countries_or_cities' => $s['locations']], 'interests_by_name' => $s['interests']]]];
        foreach ($m['ads'] as $a) $ops[] = ['endpoint' => 'ads', 'body' => ['name' => $a['name'], 'status' => 'PAUSED', 'creative' => ['title' => $a['headline'], 'body' => $a['primaryText'], 'link_description' => $a['description'], 'call_to_action_type' => $a['cta'], 'link' => $plan['settings']['url']]]];
        return $ops;
    }

    /** Dry run returns the operations. A real send needs owner approval of this exact plan and API credentials. */
    public static function publish(array $plan, string $channel, ?string $approvedBy = null, ?string $approvedHash = null, bool $dryRun = true): array
    {
        $ops = match ($channel) {
            'google' => self::googleOperations($plan),
            'meta' => self::metaOperations($plan),
            default => throw new InvalidArgumentException("Unknown channel $channel"),
        };
        if ($dryRun) return ['dryRun' => true, 'operations' => $ops];
        if (!$approvedBy || $approvedHash !== self::planHash($plan)) throw new RuntimeException('Owner approval for this exact plan is required before publishing.');
        throw new RuntimeException('Publishing to ' . $channel . ' arrives in Phase 2 (needs API credentials).');
    }
}

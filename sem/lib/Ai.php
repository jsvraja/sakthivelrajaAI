<?php
// The "brain": each function uses Claude when a key is set, otherwise the smart templates in Rules.
// Prompts are the same ones the original Node version used.

final class Ai
{
    private const AD_LANG = [
        'en' => 'Write all ad copy in English.',
        'ta' => 'Write all ad copy in Tamil script (keep brand names in English).',
        'tanglish' => 'Write ad copy in natural Tanglish (Tamil in English letters mixed with English) as used in Tamil Nadu social media.',
        'bilingual' => 'Write roughly half the ad copy in English and half in Tamil script, so both can be A/B tested.',
    ];

    private const SEO_SYSTEM = "You are a senior technical SEO consultant who explains things to busy small-business owners.
You receive the results of an automated audit plus the page's visible text. Turn them into the few fixes that move rankings and clicks the most.
Rules:
- Only recommend fixes supported by the audit findings or the page text. Never invent facts about the business.
- Every title option must be 50-60 characters, every meta description 140-158 characters. Count carefully.
- JSON-LD must be valid JSON inside a <script type=\"application/ld+json\"> tag and use only details visible on the page (leave out fields you don't know).
- Be specific: name the exact element, text, or file to change.";

    private const BRIEF_SYSTEM = "You are a performance-marketing strategist. From a landing page, write a crisp advertising brief.
Only state what the page supports; when you infer (audience, competitors), keep it plausible and modest.";

    private const GOOGLE_SYSTEM = "You are a Google Ads specialist who builds tightly themed Search campaigns (SKAG-lite: one theme per ad group).
Hard rules, because Google rejects violations:
- Every RSA headline <= 30 characters. Every description <= 90 characters. Paths <= 15 characters, no spaces.
- No exclamation mark in headlines, no ALL CAPS words except brand acronyms, no phone numbers in ad text.
- Include the core keyword in at least 3 headlines per ad group; include the brand once; include at least two clear calls to action and one offer/USP headline.
- Keywords must be what real people type, in the English used in the target country, with local modifiers (\"near me\", city names) where relevant.
- Use only facts from the brief. Never write claims it does not prove: no \"best\", \"top rated\", \"No. 1\", \"trusted\", \"experts\", customer counts, guarantees, free quotes or limited-time offers unless the brief says so.
- Every keyword must be something a buyer of this exact business would type. Skip phrases that only describe the website's content. Use \"near me\" and city names only when customers visit or are served in that area.
- Sitelinks may only use the site pages you are given. If none are given, return an empty sitelinks list.
- Negative keywords should block job seekers, free/DIY seekers, and irrelevant meanings.
Count characters carefully before answering.";

    private const META_SYSTEM = "You are a Meta (Facebook + Instagram) ads strategist. Fit the plan to the country in the brief.
Build a simple, budget-friendly structure: one campaign, 3-4 ad sets (always include one Broad/Advantage+ audience and one retargeting idea), 4-6 ads with distinct creative angles.
Headline <= 40 characters, description <= 30 characters, primary text hook in the first 125 characters. Use only facts from the brief: no invented offers, scarcity, reviews or \"trusted by\" claims. Follow Meta ad policies (no personal attributes like \"Are you diabetic?\", no before/after claims).";

    private const STRATEGY_SYSTEM = "You are a paid-media planner. Plan budget, rollout, tracking and landing-page fixes for a small advertiser.
CPC and conversion-rate figures must be realistic industry-typical ranges for the given market and currency, and you must say they are estimates.
Protect the advertiser from wasting money: start small, learn, then scale.";

    private static function lang(string $l): string
    {
        return Claude::LANG_NOTE[$l] ?? Claude::LANG_NOTE['en'];
    }

    /* ───────── SEO fixes ───────── */
    public static function seoAdvice(array $audit, string $lang = 'en'): array
    {
        if (Claude::mode() === 'rules') return Rules::seoAdvice($audit) + ['source' => 'rules'];
        $issues = [];
        foreach ($audit['checks'] as $c) {
            if ($c['status'] === 'fail' || $c['status'] === 'warn') $issues[] = '- [' . strtoupper($c['status']) . " · {$c['impact']}] {$c['title']}: {$c['detail']}";
        }
        $p = $audit['page'];
        $mob = $audit['pagespeed']['mobile'] ?? null;
        $ps = !empty($mob['ok'])
            ? 'Mobile Lighthouse: ' . json_encode($mob['scores']) . '. Top speed opportunities: ' . implode('; ', array_column($mob['opportunities'] ?? [], 'title'))
            : 'PageSpeed data not available.';
        $heads = implode(' / ', array_map(fn($h) => "H{$h['level']} {$h['text']}", $p['headings'] ?? []));
        $terms = array_slice(array_merge(array_column($p['topTerms']['phrases'] ?? [], 'term'), array_column($p['topTerms']['single'] ?? [], 'term')), 0, 20);
        $kw = !empty($audit['keyword']) ? "Focus keyword chosen by the owner: \"{$audit['keyword']}\"" : 'No focus keyword given; infer the most valuable one.';
        $prompt = "URL: {$audit['finalUrl']}
Overall score: {$audit['score']}/100 ({$audit['grade']})
$kw

Current title: " . ($p['title'] ?: '(none)') . "
Current meta description: " . ($p['description'] ?: '(none)') . "
H1: " . (implode(' | ', $p['h1'] ?? []) ?: '(none)') . "
Headings: " . mb_substr($heads, 0, 1500) . "
Schema types present: " . (implode(', ', $p['schemaTypes'] ?? []) ?: 'none') . "
Language: " . ($p['lang'] ?: 'unknown') . " · Words: {$p['wordCount']}
Top terms: " . implode(', ', $terms) . "
Entities in headings: " . (implode(', ', $p['entities']['headings'] ?? []) ?: 'none') . " · Entity density: " . ($p['entities']['density'] ?? 'n/a') . "% · Tech stack: " . (implode(', ', array_column($p['tech'] ?? [], 'name')) ?: 'unknown') . "
$ps

Audit problems:
" . (implode("\n", $issues) ?: '(none)') . "

Visible page text (truncated):
\"\"\"
{$p['textSample']}
\"\"\"

" . self::lang($lang) . " Titles, descriptions, H1, JSON-LD and FAQ must be in the page's own language.";
        return Claude::json(self::SEO_SYSTEM, $prompt, 'SeoFixes') + ['source' => 'ai'];
    }

    /* ───────── Copy rewrite ───────── */
    public static function rewrite(string $text, string $kind, string $lang, string $instruction, string $context): array
    {
        $kinds = [
            'headline' => ['Google Ads headline', Limits::HEADLINE],
            'description' => ['Google Ads description', Limits::DESCRIPTION],
            'metaHeadline' => ['Meta ad headline', Limits::META_HEADLINE],
            'metaPrimary' => ['Meta ad primary text (hook in first 125 characters)', 300],
            'title' => ['SEO page title', 60],
            'meta' => ['SEO meta description', 158],
        ];
        [$label, $limit] = $kinds[$kind] ?? $kinds['headline'];
        if (Claude::mode() === 'rules') return ['variants' => Limits::annotate(Rules::rewrite($text, $limit, $context), $limit), 'limit' => $limit, 'source' => 'rules'];
        $langs = ['en' => 'English', 'ta' => 'Tamil script', 'tanglish' => 'Tanglish (Tamil in English letters)'];
        $out = Claude::json(
            "You are an expert ad and SEO copywriter. Write {$label}s. Each variant MUST be at most $limit characters including spaces. Count carefully.",
            "Original: \"$text\"
Business context: " . ($context ?: '(none)') . "
Language: " . ($langs[$lang] ?? 'English') . "
Owner's instruction: " . ($instruction ?: 'Make it more compelling and specific.') . "
Give 5 distinct variants (different angles: benefit, urgency, proof, question, offer).",
            'Rewrite', 'low', 4000
        );
        return ['variants' => Limits::annotate($out['variants'] ?? [], $limit), 'limit' => $limit, 'source' => 'ai'];
    }

    /* ───────── Landing-page snapshot ───────── */
    public static function snapshot(string $url): array
    {
        $page = Http::get(Http::normalizeUrl($url));
        if ($page['status'] >= 400) throw new UserError("The page returned HTTP {$page['status']}.", 422);
        $d = new Dom($page['body']);
        $texts = fn(string $xp, int $n) => array_slice(array_values(array_filter(array_map(fn($e) => Dom::text($e), $d->all($xp)), 'strlen')), 0, $n);
        $ctas = array_values(array_filter(array_map(fn($e) => Dom::text($e), $d->all('//a|//button')), fn($t) => $t !== '' && mb_strlen($t) < 40));
        // Real pages on the same site, so ads only link to pages that exist.
        $links = [];
        $host = fn($u) => preg_replace('/^www\./', '', (string) parse_url($u, PHP_URL_HOST));
        foreach ($d->all('//a[@href]') as $a) {
            $abs = Http::resolve(trim($a->getAttribute('href')), $page['finalUrl']);
            $path = $abs ? (string) parse_url($abs, PHP_URL_PATH) : '';
            $text = Dom::text($a);
            if ($path === '' || $path === '/' || isset($links[$path]) || $text === '' || mb_strlen($text) > 40 || $host($abs) !== $host($page['finalUrl'])) continue;
            $links[$path] = ['path' => $path, 'text' => $text];
            if (count($links) >= 40) break;
        }
        return [
            'url' => $page['finalUrl'],
            'links' => array_values($links),
            'siteName' => $d->attr('//meta[@property="og:site_name"]', 'content') ?? '',
            'title' => isset($d->all('//title')[0]) ? Dom::text($d->all('//title')[0]) : '',
            'description' => $d->attr('//meta[@name="description"]', 'content') ?? '',
            'h1' => $texts('//h1', 3),
            'headings' => $texts('//h2|//h3', 30),
            'ctas' => array_slice($ctas, 0, 40),
            'forms' => count($d->all('//form')),
            'phone' => count($d->all('//a[starts-with(@href,"tel:")]')) > 0,
            'whatsapp' => count($d->all('//a[contains(@href,"wa.me") or contains(@href,"whatsapp")]')) > 0,
            'lang' => $d->attr('//html', 'lang') ?? '',
            'text' => mb_substr($d->visibleText(), 0, 8000),
        ];
    }

    /* ───────── Ad brief ───────── */
    public static function brief(string $url, string $notes, string $country): array
    {
        $snap = self::snapshot($url);
        $public = $snap;
        unset($public['text']);
        if (Claude::mode() === 'rules') return ['brief' => Rules::brief($snap, $notes, $country), 'snapshot' => $public, 'source' => 'rules'];
        $brief = Claude::json(self::BRIEF_SYSTEM, "Landing page: {$snap['url']}
Default target country: $country
Owner's notes: " . ($notes ?: '(none)') . "
Title: {$snap['title']}
Meta description: {$snap['description']}
H1: " . implode(' | ', $snap['h1']) . "
Headings: " . implode(' / ', $snap['headings']) . "
Buttons/links: " . implode(' · ', $snap['ctas']) . "
Forms: {$snap['forms']} · Phone link: " . json_encode($snap['phone']) . " · WhatsApp: " . json_encode($snap['whatsapp']) . "
Page text:
\"\"\"{$snap['text']}\"\"\"", 'Brief', 'low');
        return ['brief' => $brief, 'snapshot' => $public, 'source' => 'ai'];
    }

    /** Normalised campaign settings (same defaults as the frontend). */
    public static function settings(array $settings, ?array $snap): array
    {
        $ch = array_values(array_intersect((array) ($settings['channels'] ?? []), ['google', 'meta']));
        return [
            'url' => $snap['url'] ?? Http::normalizeUrl((string) ($settings['url'] ?? '')),
            'monthlyBudget' => (float) ($settings['monthlyBudget'] ?? 0) ?: 1000,
            'currency' => mb_substr((string) ($settings['currency'] ?? 'USD'), 0, 5) ?: 'USD',
            'channels' => $ch ?: ['google', 'meta'],
            'adLang' => (string) ($settings['adLang'] ?? 'en'),
            'explainLang' => (string) ($settings['explainLang'] ?? 'en'),
            'notes' => mb_substr((string) ($settings['notes'] ?? ''), 0, 2000),
        ];
    }

    private static function briefBlock(array $b, array $s): string
    {
        $j = fn($k, $sep) => implode($sep, (array) ($b[$k] ?? []));
        return "BUSINESS BRIEF
Name: {$b['businessName']}
Offer: {$b['offering']}
Category: {$b['category']}
USPs: {$j('usps', '; ')}
Audience: {$b['targetAudience']}
Locations: {$j('locations', ', ')}
Tone: {$b['tone']}
Goal: {$b['primaryGoal']}
Competitors: " . ($j('competitors', ', ') ?: 'unknown') . "
Price/offer signals: " . (($b['priceSignals'] ?? '') ?: 'none') . "
Seed keywords: {$j('seedKeywords', ', ')}

CAMPAIGN SETTINGS
Landing page: {$s['url']}
Monthly budget: {$s['currency']} {$s['monthlyBudget']}
Channels: " . implode(', ', $s['channels']) . "
Extra instructions from owner: " . ($s['notes'] ?: '(none)');
    }

    /**
     * One part of the SEM plan: "google", "meta" or "strategy". The page asks for the three parts
     * at the same time, so each request stays short enough for shared hosting time limits.
     */
    public static function planPart(string $part, array $brief, array $settings, ?array $snap): array
    {
        $s = self::settings($settings, $snap);
        if (Claude::mode() === 'rules') {
            $out = match ($part) {
                'google' => Rules::google($brief, $s, $snap),
                'meta' => Rules::meta($brief, $snap),
                'strategy' => Rules::strategy($brief, $s, $snap),
            };
        } else {
            $base = self::briefBlock($brief, $s);
            $lang = (self::AD_LANG[$s['adLang']] ?? self::AD_LANG['en']) . ' ' . self::lang($s['explainLang']) . ' (Explanations = notes, why, reasons, advice fields.)';
            $lp = $snap ? "LANDING PAGE SNAPSHOT
Title: " . ($snap['title'] ?? '') . "
H1: " . implode(' | ', (array) ($snap['h1'] ?? [])) . "
Headings: " . implode(' / ', (array) ($snap['headings'] ?? [])) . "
Buttons: " . implode(' · ', (array) ($snap['ctas'] ?? [])) . "
Forms: " . ($snap['forms'] ?? 0) . ' · Phone: ' . json_encode((bool) ($snap['phone'] ?? false)) . ' · WhatsApp: ' . json_encode((bool) ($snap['whatsapp'] ?? false)) : '';
            $out = match ($part) {
                'google' => Claude::json(self::GOOGLE_SYSTEM, "$base\n\nReal pages on the site: " . (implode(', ', array_map(fn($l) => "{$l['path']} ({$l['text']})", (array) ($snap['links'] ?? []))) ?: 'none given') . "\n\n$lang\n\nBuild the Google Ads Search campaign plus Performance Max asset ideas.", 'GooglePlan'),
                'meta' => Claude::json(self::META_SYSTEM, "$base\n\n$lang\n\nBuild the Meta campaign.", 'MetaPlan'),
                'strategy' => Claude::json(self::STRATEGY_SYSTEM, "$base\n\n$lp\n\n$lang\n\nPlan the budget split across: " . implode(', ', $s['channels']) . '. Review the landing page for message match and conversion.', 'Strategy'),
            };
        }
        if ($part === 'google') $out = Limits::annotateGoogle($out);
        if ($part === 'meta') $out = Limits::annotateMeta($out);
        return ['part' => $part, 'data' => $out, 'settings' => $s, 'source' => Claude::mode()];
    }
}

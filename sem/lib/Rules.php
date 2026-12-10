<?php
// "Smart templates" mode: everything the AI does, done with rules and templates, so the tool
// works with no API key. Output has the same shape as the AI schemas (lib/schemas/*.json).
final class Rules
{
    const CITIES = ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Trichy', 'Salem', 'Tirunelveli', 'Erode', 'Vellore', 'Thoothukudi', 'Tiruppur', 'Pondicherry', 'Puducherry', 'Kanchipuram', 'Thanjavur', 'Nagercoil', 'Hosur', 'Bengaluru', 'Bangalore', 'Hyderabad', 'Mumbai', 'Delhi', 'New Delhi', 'Pune', 'Kolkata', 'Kochi', 'Ahmedabad', 'Jaipur', 'Dubai', 'Singapore', 'London', 'Kuala Lumpur', 'Colombo'];

    const CATEGORIES = [
        ['re' => 'restaurant|food|biryani|cafe|bakery|cake|catering|menu|dine', 'name' => 'Food & restaurants', 'interests' => ['Food', 'Restaurants', 'Fast food', 'Cooking'], 'cpc' => [5, 20], 'cr' => [4, 10]],
        ['re' => 'clinic|hospital|doctor|dental|health|physio|ayurved|skin|hair', 'name' => 'Healthcare', 'interests' => ['Health and wellness', 'Physical fitness', 'Medicine'], 'cpc' => [15, 60], 'cr' => [3, 8]],
        ['re' => 'school|course|class|training|academy|tuition|coaching|learn|institute', 'name' => 'Education & training', 'interests' => ['Education', 'Online learning', 'Higher education'], 'cpc' => [10, 40], 'cr' => [3, 9]],
        ['re' => 'real estate|property|plots?|villa|apartment|flat|builder|construction', 'name' => 'Real estate', 'interests' => ['Real estate', 'Property', 'Home improvement'], 'cpc' => [20, 80], 'cr' => [1, 4]],
        ['re' => 'software|saas|app|platform|crm|erp|cloud|ai\b|automation|developer', 'name' => 'Software & technology', 'interests' => ['Technology', 'Software', 'Small business', 'Entrepreneurship'], 'cpc' => [25, 120], 'cr' => [2, 6]],
        ['re' => 'shop|store|buy|cart|fashion|saree|jewell?ery|clothing|product|price', 'name' => 'E-commerce & retail', 'interests' => ['Online shopping', 'Shopping', 'Fashion'], 'cpc' => [5, 25], 'cr' => [1.5, 4]],
        ['re' => 'travel|tour|holiday|hotel|resort|trip|package', 'name' => 'Travel & hospitality', 'interests' => ['Travel', 'Vacations', 'Hotels'], 'cpc' => [10, 45], 'cr' => [1.5, 5]],
        ['re' => 'insurance|loan|finance|bank|tax|account|invest|mutual fund', 'name' => 'Finance & insurance', 'interests' => ['Personal finance', 'Investment', 'Insurance'], 'cpc' => [30, 150], 'cr' => [2, 6]],
        ['re' => 'salon|spa|beauty|makeup|bridal|wedding|photograph|event', 'name' => 'Beauty & events', 'interests' => ['Beauty', 'Weddings', 'Photography'], 'cpc' => [8, 30], 'cr' => [3, 8]],
        ['re' => 'farm|agri|seed|fertili[sz]er|organic|tractor|crop', 'name' => 'Agriculture', 'interests' => ['Agriculture', 'Organic farming', 'Gardening'], 'cpc' => [4, 18], 'cr' => [2, 6]],
    ];
    const DEFAULT_CAT = ['name' => 'Local services', 'interests' => ['Small business', 'Shopping', 'Family'], 'cpc' => [10, 40], 'cr' => [2, 6]];
    const PER_INR = ['INR' => 1, 'USD' => 1 / 85, 'AED' => 1 / 23, 'GBP' => 1 / 108, 'EUR' => 1 / 92, 'SGD' => 1 / 64, 'MYR' => 1 / 19, 'LKR' => 3.5];
    const JUNK = '/\b(trademarks?|copyright|rights|reserved|privacy|cookies?|policy|terms|login|sign in|menu|footer|subscribe|newsletter|sitemap|powered|foundation|partners?|supported|proudly|skip|toggle|click|read more)\b/i';
    const GENERIC_HEADLINES = ['Call Us Today', 'Get a Free Quote', 'Enquire Now', 'Book Online Today', 'Trusted Local Experts', 'Fast & Friendly Service', 'Quality You Can Trust', 'Talk to Our Team', 'Affordable Pricing', 'Visit Our Website', 'Get Started Today', 'Message Us on WhatsApp', 'Serving Customers Daily', 'Honest, Clear Pricing'];
    const GOAL_CTA = ['leads' => 'Get a Free Quote', 'sales' => 'Shop Now', 'calls' => 'Call Us Today', 'store_visits' => 'Visit Us Today', 'app_installs' => 'Download the App', 'awareness' => 'Learn More', 'traffic' => 'Learn More'];
    const META_OBJ = ['leads' => 'OUTCOME_LEADS', 'sales' => 'OUTCOME_SALES', 'calls' => 'OUTCOME_LEADS', 'store_visits' => 'OUTCOME_AWARENESS', 'app_installs' => 'OUTCOME_APP_PROMOTION', 'awareness' => 'OUTCOME_AWARENESS', 'traffic' => 'OUTCOME_TRAFFIC'];
    const META_CTA = ['leads' => 'GET_QUOTE', 'sales' => 'SHOP_NOW', 'calls' => 'CALL_NOW', 'store_visits' => 'LEARN_MORE', 'app_installs' => 'DOWNLOAD', 'awareness' => 'LEARN_MORE', 'traffic' => 'LEARN_MORE'];

    /* ───────── helpers ───────── */
    private static function fit(array $list, int $limit): array
    {
        return array_values(array_filter(Text::uniq(array_map(fn($x) => trim(preg_replace('/\s+/u', ' ', (string) $x)), array_filter($list))), fn($x) => Limits::fits($x, $limit)));
    }
    private static function pad(array $list, array $fillers, int $n): array
    {
        return array_slice(Text::uniq(array_merge($list, $fillers)), 0, $n);
    }
    private static function T(string $s): string { return Text::title($s); }
    private static function clip(?string $s, int $n): string { return Text::clip($s, $n); }

    public static function category(string $text): array
    {
        $best = self::DEFAULT_CAT;
        $bestN = 0;
        foreach (self::CATEGORIES as $c) {
            $n = preg_match_all('/' . $c['re'] . '/i', $text);
            if ($n > $bestN) [$best, $bestN] = [$c, $n];
        }
        return $best;
    }
    private static function catByName(string $name): array
    {
        foreach (self::CATEGORIES as $c) if ($c['name'] === $name) return $c;
        return self::DEFAULT_CAT;
    }
    private static function cities(string $text): array
    {
        return Text::uniq(array_filter(self::CITIES, fn($c) => preg_match('/\b' . preg_quote($c, '/') . '\b/i', $text)));
    }
    private static function brandFrom(array $snap): string
    {
        if (!empty($snap['siteName'])) return $snap['siteName'];
        $parts = array_values(array_filter(array_map('trim', preg_split('/\s[|\-–—:·]\s/u', (string) ($snap['title'] ?? '')))));
        $short = array_values(array_filter($parts, fn($p) => count(explode(' ', $p)) <= 4));
        if ($short) return end($short);
        $h = preg_replace('/^www\./', '', (string) parse_url($snap['url'] ?? '', PHP_URL_HOST));
        return $h ? self::T(str_replace(['-', '_'], ' ', explode('.', $h)[0])) : 'Our business';
    }
    private static function uspsFrom(string $text): array
    {
        $s = preg_split('/(?<=[.!?])\s+|\s{2,}|\s[•|·]\s/u', $text);
        $s = array_filter(array_map('trim', $s), fn($x) => mb_strlen($x) > 8 && mb_strlen($x) < 90);
        $hits = array_filter($s, fn($x) => preg_match('/\b(free|\d+\s?%|\d+\+?\s?(years?|yrs|customers|clients|students|projects)|certified|guarantee|warranty|award|trusted|same[- ]day|24\s?[x\/]\s?7|delivery|eco|organic|handmade|expert|licensed|no hidden|affordable|lowest|fast)\b/i', $x));
        return array_slice(Text::uniq(array_map(fn($x) => rtrim($x, '.!'), $hits)), 0, 6);
    }
    private static function seedKeywords(array $snap): array
    {
        $brandWords = array_flip(explode(' ', mb_strtolower(self::brandFrom($snap))));
        $clean = fn($list) => array_values(array_filter($list, fn($p) => !preg_match(self::JUNK, $p) && mb_strlen($p) > 3 && array_filter(explode(' ', $p), fn($w) => !isset($brandWords[$w]))));
        $strong = implode('. ', array_merge([$snap['title'] ?? ''], $snap['h1'] ?? [], array_slice($snap['headings'] ?? [], 0, 12)));
        $t = Text::topTerms("$strong. $strong. " . ($snap['description'] ?? ''), 20);
        $phr = array_column(array_filter($t['phrases'], fn($x) => $x['count'] >= 2 && str_contains(mb_strtolower($strong), $x['term'])), 'term');
        $body = Text::topTerms(mb_substr($snap['text'] ?? '', 0, 4000), 20);
        $strongWords = array_flip(array_column($t['single'], 'term'));
        $bodyPhr = array_column(array_filter($body['phrases'], fn($x) => $x['count'] >= 3 && array_filter(explode(' ', $x['term']), fn($w) => isset($strongWords[$w]))), 'term');
        return array_slice(Text::uniq(array_merge($clean($phr), $clean($bodyPhr), $clean(array_column($t['single'], 'term')))), 0, 12);
    }
    private static function realUsps(array $b): array
    {
        return array_values(array_filter($b['usps'], fn($u) => !preg_match('/^Add /i', $u)));
    }

    /* ═════════ SEO fix plan ═════════ */
    public static function seoAdvice(array $audit): array
    {
        $p = $audit['page'];
        $brand = $p['siteName'] ?: trim((string) (preg_split('/[|\-–]/u', (string) ($p['og']['title'] ?? ''))[0] ?? '')) ?: preg_replace('/^www\./', '', $p['host']);
        $kw = $audit['keyword'] ?: ($p['topTerms']['phrases'][0]['term'] ?? $p['topTerms']['single'][0]['term'] ?? $p['h1'][0] ?? $brand);
        $city = self::cities($p['textSample'])[0] ?? '';
        $in = $city ? " in $city" : '';
        $issues = array_values(array_filter($audit['checks'], fn($c) => in_array($c['status'], ['fail', 'warn'])));
        $rank = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($issues, fn($a, $b) => [($a['status'] === 'fail' ? 0 : 1), $rank[$a['impact']]] <=> [($b['status'] === 'fail' ? 0 : 1), $rank[$b['impact']]]);
        $K = self::T($kw);
        $h1short = !empty($p['h1'][0]) && mb_strlen($p['h1'][0]) < 40 ? $p['h1'][0] : 'Trusted Experts';
        $titles = array_slice(self::fit(["$K$in | $brand", "$K: $h1short | $brand", "Best $K$in – $brand", "$brand | $K", "$K | $brand"], 60), 0, 3);
        $descBase = $p['description'] ?: ($p['og']['description'] ?? '') ?: mb_substr($p['textSample'], 0, 200);
        $descs = self::fit([
            self::clip("$K$in from $brand. " . self::clip($descBase, 90) . ' Contact us today.', 158),
            self::clip("Looking for $kw? $brand " . ($city ? "in $city " : '') . 'helps you get it done right. ' . self::clip($descBase, 70) . ' Call or WhatsApp now.', 158),
            self::clip(self::clip($descBase, 110) . " Explore $brand and get started today.", 158),
        ], 158);
        $t0 = $titles[0] ?? self::clip("$kw | $brand", 60);
        $d0 = $descs[0] ?? '';
        $e = fn($s) => htmlspecialchars($s, ENT_QUOTES);
        $snip = [
            'title' => "<title>{$e($t0)}</title>",
            'description' => "<meta name=\"description\" content=\"{$e($d0)}\">",
            'canonical' => "<link rel=\"canonical\" href=\"{$e($audit['finalUrl'])}\">",
            'viewport' => '<meta name="viewport" content="width=device-width, initial-scale=1">',
            'og' => "<meta property=\"og:title\" content=\"{$e($t0)}\">\n<meta property=\"og:description\" content=\"{$e($d0)}\">\n<meta property=\"og:image\" content=\"https://{$p['host']}/og-image.jpg\">\n<meta property=\"og:url\" content=\"{$e($audit['finalUrl'])}\">",
            'twitter' => '<meta name="twitter:card" content="summary_large_image">',
            'lang' => '<html lang="en">',
            'h1' => "<h1>{$e($K . $in)}</h1>",
            'favicon' => '<link rel="icon" href="/favicon.ico">',
        ];
        $quick = ['title', 'description', 'canonical', 'viewport', 'og', 'twitter', 'lang', 'favicon', 'h1', 'sitemap-in-robots', 'robots-txt', 'llms-txt', 'website', 'org'];
        $big = ['word-count', 'faq', 'eeat', 'ps-mobile', 'cwv', 'lcp-lab', 'ttfb'];
        $ld = ['@context' => 'https://schema.org', '@type' => preg_match('/clinic|shop|store|restaurant|salon|school|academy/i', $p['textSample']) ? 'LocalBusiness' : 'Organization', 'name' => $brand, 'url' => "https://{$p['host']}/"];
        if (!empty($p['og']['image'])) $ld['image'] = $p['og']['image'];
        if ($p['description']) $ld['description'] = $p['description'];
        if ($city) $ld['address'] = ['@type' => 'PostalAddress', 'addressLocality' => $city, 'addressCountry' => 'IN'];
        $bases = array_slice(Text::uniq(array_merge([$kw], array_column(array_slice($p['topTerms']['phrases'], 0, 4), 'term'))), 0, 4);
        $kws = [];
        foreach ($bases as $b) foreach (['best', 'near me', 'price'] as $m) $kws[] = $m === 'near me' ? "$b $m" : "$m $b";
        $kws = array_slice(Text::uniq($kws), 0, 10);
        $ideas = [];
        foreach ($bases as $i => $b) {
            $ideas[] = [
                ['title' => self::T($b) . ": a complete beginner's guide", 'targetKeyword' => $b, 'format' => 'Long-form guide'],
                ['title' => "How much does $b cost in " . ($city ?: 'India') . '?', 'targetKeyword' => "$b price", 'format' => 'Pricing page / blog'],
                ['title' => self::T($b) . ': 7 mistakes to avoid', 'targetKeyword' => "$b tips", 'format' => 'Blog + short video'],
                ['title' => "$brand vs alternatives for $b", 'targetKeyword' => "best $b", 'format' => 'Comparison page'],
            ][$i];
        }
        $first = $issues[0]['title'] ?? null;
        $second = $issues[1]['title'] ?? null;
        return [
            'summary' => "Score {$audit['score']}/100 (grade {$audit['grade']}). {$audit['counts']['fail']} critical problems and {$audit['counts']['warn']} warnings were found. " . ($first ? 'Start with "' . mb_strtolower($first) . '"' : 'Nothing urgent') . ($second ? ', then "' . mb_strtolower($second) . '"' : '') . '. This plan was made with built-in rules (no AI key yet), so the wording is generic: edit it to sound like you.',
            'priorityActions' => array_map(fn($c) => [
                'title' => $c['title'], 'why' => $c['detail'], 'how' => $c['fix'] ?: 'See the finding below for details.',
                'impact' => $c['impact'] === 'low' && $c['status'] === 'fail' ? 'medium' : $c['impact'],
                'effort' => in_array($c['id'], $quick) ? 'quick' : (in_array($c['id'], $big) ? 'big' : 'medium'),
                'code' => $snip[$c['id']] ?? '',
            ], array_slice($issues, 0, 10)),
            'titleOptions' => $titles ?: [$t0],
            'descriptionOptions' => $descs ?: [self::clip($descBase, 158)],
            'h1Suggestion' => $K . $in,
            'jsonLd' => "<script type=\"application/ld+json\">\n" . json_encode($ld, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n</script>",
            'keywordOpportunities' => array_map(fn($k) => ['keyword' => $k, 'intent' => preg_match('/near me/', $k) ? 'local' : (preg_match('/price/', $k) ? 'transactional' : 'commercial'), 'why' => 'Built from the main phrases on your page plus common buyer modifiers. Check volume in Google Keyword Planner.'], $kws),
            'contentIdeas' => $ideas,
            'faq' => [
                ['q' => "What does $brand offer?", 'a' => self::clip($p['description'] ?: $p['textSample'], 200)],
                ['q' => "How much does $kw cost?", 'a' => 'Add your price range or starting price here. Clear pricing builds trust and gets quoted by AI answers.'],
                ['q' => 'Do you serve ' . ($city ?: 'my area') . '?', 'a' => 'Add the areas you serve' . ($city ? ", e.g. $city and nearby" : '') . '.'],
                ['q' => "How do I get started with $brand?", 'a' => 'Explain the first step: call, WhatsApp, book online or visit.'],
            ],
        ];
    }

    /* ═════════ Ad brief ═════════ */
    public static function brief(array $snap, string $notes = '', string $country = 'India'): array
    {
        $all = implode(' ', array_merge([$snap['title'] ?? '', $snap['description'] ?? ''], $snap['h1'] ?? [], $snap['headings'] ?? [], [$snap['text'] ?? '', $notes]));
        $cat = self::category($all);
        $locs = array_slice(Text::uniq(array_merge(self::cities($notes), self::cities($all))), 0, 4);
        $goal = preg_match('/add to cart|buy now|shop now|checkout|cart/i', $all) ? 'sales' : (($snap['forms'] ?? 0) > 0 ? 'leads' : (!empty($snap['phone']) || !empty($snap['whatsapp']) ? 'calls' : 'leads'));
        preg_match_all('/(₹|\brs\.?|\binr|\$|\baed|£|€)\s?\d[\d,]*(\.\d+)?(\s?(\/-|per \w+|onwards))?/iu', $all, $pm);
        $usps = self::uspsFrom($snap['text'] ?? '');
        return [
            'businessName' => self::brandFrom($snap),
            'offering' => self::clip($snap['description'] ?: ($snap['h1'][0] ?? $snap['title'] ?? ''), 160),
            'category' => $cat['name'],
            'usps' => $usps ?: ['Add your top selling point', 'Add what makes you different'],
            'targetAudience' => 'People in ' . ($locs ? implode(', ', $locs) : $country) . ' looking for ' . mb_strtolower($cat['name']),
            'locations' => $locs ?: [$country],
            'tone' => 'Friendly and trustworthy',
            'primaryGoal' => $goal,
            'competitors' => [],
            'priceSignals' => implode(', ', array_slice(Text::uniq($pm[0]), 0, 3)),
            'seedKeywords' => self::seedKeywords($snap),
        ];
    }

    /* ═════════ Google Search plan ═════════ */
    public static function google(array $b, array $s): array
    {
        $city = '';
        foreach ($b['locations'] as $l) if (in_array(self::T($l), self::CITIES)) { $city = self::T($l); break; }
        $seeds = array_slice(Text::uniq($b['seedKeywords']), 0, 4) ?: [$b['category']];
        $cta = self::GOAL_CTA[$b['primaryGoal']] ?? 'Learn More';
        $usps = self::realUsps($b);
        $groups = [];
        foreach ($seeds as $seed) {
            $kw = mb_strtolower($seed);
            $T = self::T($kw);
            $keywords = array_map(fn($k) => $k + ['estCpcBand' => $k['priority'] === 'high' ? 'medium' : 'low'], [
                ['text' => $kw, 'match' => 'phrase', 'intent' => 'commercial', 'priority' => 'high'],
                ['text' => $city ? "$kw in " . mb_strtolower($city) : "$kw services", 'match' => 'exact', 'intent' => $city ? 'local' : 'commercial', 'priority' => 'high'],
                ['text' => "$kw near me", 'match' => 'phrase', 'intent' => 'local', 'priority' => 'medium'],
                ['text' => "best $kw", 'match' => 'phrase', 'intent' => 'commercial', 'priority' => 'medium'],
                ['text' => "$kw price", 'match' => 'phrase', 'intent' => 'transactional', 'priority' => 'medium'],
                ['text' => "$kw online", 'match' => 'broad', 'intent' => 'transactional', 'priority' => 'low'],
            ]);
            $headlines = self::pad(self::fit(array_merge([$T, $city ? "$T in $city" : '', "Best $T", "$T Near You", $b['businessName'], "$T Experts", $cta], array_map([self::class, 'T'], $usps), ["$T at Great Prices", "Top Rated $T", $city ? "Serving $city" : '']), Limits::HEADLINE), self::fit(self::GENERIC_HEADLINES, Limits::HEADLINE), 15);
            $descriptions = self::pad(self::fit([
                self::clip("{$b['businessName']}: {$b['offering']}", Limits::DESCRIPTION),
                self::clip("Looking for $kw" . ($city ? " in $city" : '') . '? ' . ($usps[0] ?? '') . ($usps ? '. ' : '') . "$cta.", Limits::DESCRIPTION),
                self::clip((implode('. ', array_slice($usps, 0, 2)) ?: 'Friendly, experienced team') . ". Contact {$b['businessName']} today.", Limits::DESCRIPTION),
                self::clip("Clear pricing, quick replies and real support. $cta in minutes.", Limits::DESCRIPTION),
            ], Limits::DESCRIPTION), ['Friendly team, clear pricing and fast replies. Get in touch today.', 'Trusted by local customers. Call, WhatsApp or enquire online now.'], 4);
            $words = explode(' ', $kw);
            $groups[] = ['name' => mb_substr($T, 0, 60), 'theme' => "Searches about \"$kw\"", 'keywords' => $keywords, 'negatives' => [], 'headlines' => $headlines, 'descriptions' => $descriptions, 'path1' => $words[0] ?? 'info', 'path2' => $words[1] ?? mb_strtolower($city)];
        }
        $line = fn($s) => self::clip($s, Limits::SITELINK_LINE);
        return [
            'campaignName' => mb_substr("Search | {$b['businessName']} | " . ($b['locations'][0] ?? 'All'), 0, 80),
            'bidStrategy' => 'Maximize clicks for the first 2 weeks, then Maximize conversions once tracking records conversions',
            'adGroups' => $groups,
            'campaignNegatives' => ['free', 'jobs', 'job', 'salary', 'careers', 'internship', 'pdf', 'download', 'diy', 'how to make', 'wikipedia', 'meaning', 'second hand', 'used', 'cheap'],
            'sitelinks' => [
                ['text' => 'Contact Us', 'line1' => 'Call, WhatsApp or email', 'line2' => 'Quick replies from our team', 'path' => '/contact'],
                ['text' => 'About Us', 'line1' => $line('Meet ' . self::clip($b['businessName'], 26)), 'line2' => 'Our story and experience', 'path' => '/about'],
                ['text' => 'Our Services', 'line1' => $line($b['category']), 'line2' => 'See everything we offer', 'path' => '/'],
                ['text' => 'Pricing', 'line1' => 'Clear, honest pricing', 'line2' => 'No hidden charges', 'path' => '/pricing'],
            ],
            'callouts' => self::pad(self::fit(array_map([self::class, 'T'], $usps), Limits::CALLOUT), ['Quick Response', 'Experienced Team', 'Clear Pricing', 'Customer Support', 'Trusted Locally'], 8),
            'snippet' => ['header' => 'Service catalog', 'values' => self::pad(self::fit(array_map([self::class, 'T'], $seeds), Limits::SNIPPET), ['Consultation', 'Support'], 4)],
            'pmax' => [
                'headlines' => array_slice(self::fit(array_merge([$b['businessName']], array_map([self::class, 'T'], $seeds), [$cta]), Limits::HEADLINE), 0, 5),
                'longHeadlines' => self::fit([self::clip("{$b['businessName']}: {$b['offering']}", Limits::PMAX_LONG), self::clip(self::T($seeds[0]) . ($city ? " in $city" : '') . ". $cta today", Limits::PMAX_LONG)], Limits::PMAX_LONG),
                'descriptions' => self::fit([self::clip($b['offering'], 60), self::clip((implode('. ', array_slice($usps, 0, 2)) ?: $b['businessName']) . ". $cta.", Limits::DESCRIPTION)], Limits::DESCRIPTION),
                'imageIdeas' => ['Your real team or shop front (people trust real faces)', 'Product or service in use, close-up', 'Happy customer with a short quote', 'Simple offer card with your logo'],
                'audienceSignals' => ['Custom segment: people searching ' . implode(', ', array_slice($seeds, 0, 3)), 'Your website visitors', 'Your customer list (upload)'],
            ],
        ];
    }

    /* ═════════ Meta plan ═════════ */
    public static function meta(array $b): array
    {
        $cat = self::catByName($b['category']);
        $kw = $b['seedKeywords'][0] ?? mb_strtolower($b['category']);
        $usps = self::realUsps($b);
        $usp = $usps[0] ?? 'Trusted by local customers';
        $goal = $b['primaryGoal'];
        $loc = $b['locations'][0] ?? 'All';
        $head = fn($s) => self::clip($s, Limits::META_HEADLINE);
        $price = $b['priceSignals'] ? explode(',', $b['priceSignals'])[0] : '';
        return [
            'campaignName' => mb_substr(($goal === 'sales' ? 'Sales' : 'Leads') . " | {$b['businessName']} | $loc", 0, 80),
            'objective' => self::META_OBJ[$goal] ?? 'OUTCOME_LEADS',
            'whyObjective' => 'Chosen from your main goal. Leads objective with an instant form or WhatsApp works well for small budgets in India.',
            'adSets' => [
                ['name' => "Broad | $loc | 22-55", 'type' => 'broad', 'ageMin' => 22, 'ageMax' => 55, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => [], 'notes' => "No interests: let Meta's Advantage+ audience find buyers. Usually the cheapest once the pixel has data.", 'budgetShare' => 50],
                ['name' => "Interests | {$cat['name']}", 'type' => 'interest', 'ageMin' => 22, 'ageMax' => 55, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => $cat['interests'], 'notes' => 'Add these interests in Ads Manager (search each name). Good for the first 1-2 weeks while the pixel learns.', 'budgetShare' => 30],
                ['name' => 'Retargeting | Website + Instagram engagers 30d', 'type' => 'retargeting', 'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => [], 'notes' => 'Custom audience: website visitors (needs Meta Pixel) plus people who engaged with your Instagram/Facebook in 30 days.', 'budgetShare' => 20],
            ],
            'ads' => [
                ['name' => 'Problem → solution', 'angle' => 'Pain point', 'primaryText' => "Still searching for the right $kw? {$b['businessName']} makes it simple. $usp.", 'headline' => $head(self::T($kw) . ' Made Simple'), 'description' => self::clip(self::GOAL_CTA[$goal] ?? 'Learn More', Limits::META_DESCRIPTION), 'cta' => self::META_CTA[$goal] ?? 'LEARN_MORE', 'format' => 'reel', 'creativeBrief' => 'First 3 seconds: the problem your customer feels. Then your product/service solving it. End with logo and offer.'],
                ['name' => 'Offer', 'angle' => 'Offer', 'primaryText' => ($price ? "Starting at $price. " : '') . "{$b['offering']} Limited slots this month.", 'headline' => $head($price ? "Prices From $price" : 'Special Offer This Month'), 'description' => 'Limited time', 'cta' => self::META_CTA[$goal] ?? 'LEARN_MORE', 'format' => 'single_image', 'creativeBrief' => 'Clean image with the offer in large text (under 20% of the image), your logo, bright background.'],
                ['name' => 'Social proof', 'angle' => 'Trust', 'primaryText' => "Why customers choose {$b['businessName']}: " . (implode(' · ', array_slice($usps, 0, 3)) ?: 'quality, care and quick replies') . '.', 'headline' => $head('Trusted ' . self::T($kw)), 'description' => 'See why', 'cta' => 'LEARN_MORE', 'format' => 'carousel', 'creativeBrief' => 'Carousel: 1 customer review per card, real photos, last card = call to action.'],
                ['name' => 'Behind the scenes', 'angle' => 'Authenticity', 'primaryText' => "Meet the team behind {$b['businessName']}. Real people, real work" . ($loc !== 'All' ? ", right here in $loc" : '') . '.', 'headline' => $head("Meet {$b['businessName']}"), 'description' => 'Say hello', 'cta' => $goal === 'calls' ? 'CALL_NOW' : 'WHATSAPP_MESSAGE', 'format' => 'video', 'creativeBrief' => 'Phone-shot vertical video, 15-20s, founder talking to camera, subtitles on.'],
            ],
            'placementsAdvice' => 'Use Advantage+ placements. Make every creative vertical (9:16) first; Reels and Stories are usually cheapest in India.',
        ];
    }

    /* ═════════ Strategy, budget, landing page ═════════ */
    public static function strategy(array $b, array $s, ?array $snap): array
    {
        $cat = self::catByName($b['category']);
        $rate = self::PER_INR[$s['currency']] ?? 1;
        $round = fn($n) => $n >= 10 ? (int) round($n) : round($n, 2);
        $hasG = in_array('google', $s['channels']);
        $hasM = in_array('meta', $s['channels']);
        $g = $hasG && $hasM ? ($b['primaryGoal'] === 'awareness' ? 30 : ($b['primaryGoal'] === 'sales' ? 55 : 60)) : ($hasG ? 100 : 0);
        $split = [];
        if ($hasG) $split[] = ['channel' => 'Google Search', 'percent' => $g, 'why' => 'Reaches people already searching for what you sell, so intent is highest.'];
        if ($hasM) $split[] = ['channel' => 'Meta (Facebook + Instagram)', 'percent' => 100 - $g, 'why' => 'Creates demand and retargets visitors; cheaper reach with good creatives.'];
        $usps = self::realUsps($b);
        $lp = 70;
        $strengths = [];
        $issues = [];
        if ($snap) {
            if (!empty($snap['h1'])) $strengths[] = 'Has a clear main heading';
            else { $lp -= 12; $issues[] = ['issue' => 'No main heading (H1)', 'fix' => 'Add a headline that repeats what the ad promises.', 'impact' => 'high']; }
            if (($snap['forms'] ?? 0) > 0) $strengths[] = 'Has an enquiry form';
            elseif ($b['primaryGoal'] === 'leads') { $lp -= 15; $issues[] = ['issue' => 'No form on the page', 'fix' => 'Add a short form (name, phone, need) above the fold.', 'impact' => 'high']; }
            if (!empty($snap['whatsapp'])) $strengths[] = 'WhatsApp contact available';
            else { $lp -= 6; $issues[] = ['issue' => 'No WhatsApp button', 'fix' => 'Add a floating WhatsApp button (wa.me link). Indian users often prefer it to forms.', 'impact' => 'medium']; }
            if (!empty($snap['phone'])) $strengths[] = 'Click-to-call number';
            else { $lp -= 6; $issues[] = ['issue' => 'No click-to-call link', 'fix' => 'Make your phone number a tel: link.', 'impact' => 'medium']; }
            if (!$b['priceSignals']) { $lp -= 5; $issues[] = ['issue' => 'No price or offer visible', 'fix' => 'Show a starting price or offer; it filters out window-shoppers and lifts conversion.', 'impact' => 'medium']; }
            else $strengths[] = 'Prices / offers visible';
            if (!$usps) { $lp -= 5; $issues[] = ['issue' => 'Selling points are hard to find', 'fix' => 'Add 3-4 bullet points near the top on why customers choose you.', 'impact' => 'medium']; }
        }
        $lp = max(20, min(95, $lp));
        $cta = self::GOAL_CTA[$b['primaryGoal']] ?? 'Learn More';
        $loc0 = $b['locations'][0] ?? '';
        return [
            'budgetSplit' => $split,
            'estimates' => ['cpcLow' => $round($cat['cpc'][0] * $rate), 'cpcHigh' => $round($cat['cpc'][1] * $rate), 'convRateLowPct' => $cat['cr'][0], 'convRateHighPct' => $cat['cr'][1], 'assumptions' => 'Rule-of-thumb ranges for ' . mb_strtolower($cat['name']) . ' in India, not live auction data. Check Google Keyword Planner for real bids.'],
            'rollout' => [
                ['period' => 'Week 1', 'focus' => 'Tracking + Search', 'actions' => ['Install Google Analytics 4, Google tag and Meta Pixel', 'Set up conversion tracking and test it with a real enquiry', 'Launch Google Search at about 50% of the daily budget']],
                ['period' => 'Week 2', 'focus' => 'Clean up + Meta', 'actions' => ['Check the Search terms report daily and add negatives', 'Pause keywords with spend but no clicks', 'Launch Meta broad and interest ad sets']],
                ['period' => 'Weeks 3-4', 'focus' => 'Optimise', 'actions' => ['Move budget to the best ad groups and ad sets', 'Replace the weakest Meta creative', 'Start retargeting once you have 1,000+ visitors']],
                ['period' => 'Month 2', 'focus' => 'Scale', 'actions' => ['Switch Google to Maximize conversions (needs 15+ conversions/month)', 'Raise budget 20% at a time on winners', 'Test Performance Max with your best assets']],
            ],
            'landingPage' => [
                'messageMatchScore' => $lp,
                'strengths' => $strengths ?: ['Page loads and is reachable'],
                'issues' => $issues ?: [['issue' => 'Make the ad promise and page headline match word-for-word', 'fix' => 'Use the ad group keyword in the page headline.', 'impact' => 'medium']],
                'headlineSuggestion' => self::clip(self::T($b['seedKeywords'][0] ?? $b['category']) . ($loc0 && $loc0 !== 'India' ? " in $loc0" : '') . ': ' . ($usps[0] ?? $b['offering']), 90),
                'ctaSuggestion' => $cta,
            ],
            'tracking' => [
                'conversions' => [
                    ['name' => $b['primaryGoal'] === 'sales' ? 'Purchase' : 'Enquiry form submitted', 'how' => 'Create a GA4 event (or use the thank-you page URL), mark it as a key event, import into Google Ads.'],
                    ['name' => 'WhatsApp / call click', 'how' => 'In Google Tag Manager, add a click trigger on wa.me and tel: links and send it as a GA4 event.'],
                    ['name' => 'Meta Pixel Lead', 'how' => 'Fire the Lead event on form submit, or use Meta instant forms.'],
                ],
                'utm' => ['google' => '?utm_source=google&utm_medium=cpc&utm_campaign={campaignid}&utm_term={keyword}', 'meta' => '?utm_source=meta&utm_medium=paid_social&utm_campaign={{campaign.name}}&utm_content={{ad.name}}'],
            ],
            'launchChecklist' => [
                'Conversion tracking tested with a real enquiry',
                'Location targeting set to ' . implode(', ', $b['locations']) . ' ("presence" only, not "interest")',
                'Google: Search partners and Display network switched off',
                'Daily budgets double-checked in Google Ads and Ads Manager',
                'Every ad read once for typos and wrong prices',
                'Landing page works on mobile and loads in under 3 seconds',
                'Negative keywords added',
                'Billing set up and a monthly spend limit set',
            ],
            'risks' => [
                'Broad match keywords without negatives can burn budget on irrelevant searches. Check search terms daily in week 1.',
                'Judging Meta ads in the first 2-3 days. Give each ad set at least 3-5 days.',
                'Sending traffic to a slow or generic home page instead of a focused landing page.',
                'Turning on Display or Search partners by accident (Google switches them on by default).',
            ],
        ];
    }

    /* ═════════ rewrite ═════════ */
    public static function rewrite(string $text, int $limit, string $context = ''): array
    {
        $t = rtrim(trim($text), '.!');
        $brand = trim(explode(':', $context)[0] ?? '');
        $v = self::fit(["$t Today", "Get $t", "$t – Book Now", "Trusted $t", "$t Near You", $brand ? "Why Choose $brand?" : '', "Top Rated $t", "$t. Call Us", "Try $t Now", "$t Made Easy"], $limit);
        return array_slice(self::pad($v, self::fit(self::GENERIC_HEADLINES, $limit), 5), 0, 5);
    }
}

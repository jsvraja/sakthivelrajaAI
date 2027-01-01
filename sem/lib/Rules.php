<?php
// "Smart templates" mode: everything the AI does, done with rules and templates, so the tool
// works with no API key. Output has the same shape as the AI schemas (lib/schemas/*.json).
final class Rules
{
    const CITIES = ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Trichy', 'Salem', 'Tirunelveli', 'Erode', 'Vellore', 'Thoothukudi', 'Tiruppur', 'Pondicherry', 'Puducherry', 'Kanchipuram', 'Thanjavur', 'Nagercoil', 'Hosur', 'Bengaluru', 'Bangalore', 'Hyderabad', 'Mumbai', 'Delhi', 'New Delhi', 'Pune', 'Kolkata', 'Kochi', 'Ahmedabad', 'Jaipur', 'Dubai', 'Singapore', 'London', 'Kuala Lumpur', 'Colombo',
        'New York', 'Los Angeles', 'Chicago', 'Houston', 'Dallas', 'Austin', 'San Antonio', 'San Diego', 'San Francisco', 'San Jose', 'Seattle', 'Denver', 'Boston', 'Atlanta', 'Miami', 'Philadelphia', 'Las Vegas', 'Portland', 'Detroit', 'Minneapolis', 'Toronto', 'Vancouver', 'Montreal', 'Calgary', 'Ottawa', 'Manchester', 'Birmingham', 'Leeds', 'Liverpool', 'Glasgow', 'Edinburgh', 'Bristol', 'Dublin', 'Sydney', 'Melbourne', 'Brisbane', 'Perth', 'Adelaide', 'Auckland', 'Paris', 'Berlin', 'Munich', 'Hamburg', 'Madrid', 'Barcelona', 'Rome', 'Milan', 'Amsterdam', 'Brussels', 'Vienna', 'Zurich', 'Lisbon', 'Stockholm', 'Copenhagen', 'Abu Dhabi', 'Sharjah', 'Riyadh', 'Jeddah', 'Doha', 'Cape Town', 'Johannesburg', 'Nairobi', 'Lagos', 'Jakarta', 'Manila', 'Bangkok', 'Hong Kong', 'Tokyo'];

    const CATEGORIES = [
        ['re' => 'restaurant|food|biryani|cafe|bakery|cake|catering|menu|dine', 'name' => 'Food & restaurants', 'interests' => ['Food', 'Restaurants', 'Fast food', 'Cooking'], 'cpc' => [5, 20], 'cr' => [4, 10]],
        ['re' => 'clinic|hospital|doctor|dental|health|physio|ayurved|skin|hair', 'name' => 'Healthcare', 'interests' => ['Health and wellness', 'Physical fitness', 'Medicine'], 'cpc' => [15, 60], 'cr' => [3, 8]],
        ['re' => 'school|course|class|training|academy|tuition|coaching|learn|institute', 'name' => 'Education & training', 'interests' => ['Education', 'Online learning', 'Higher education'], 'cpc' => [10, 40], 'cr' => [3, 9]],
        ['re' => 'real estate|property|plots?|villa|apartment|flat|builder|construction', 'name' => 'Real estate', 'interests' => ['Real estate', 'Property', 'Home improvement'], 'cpc' => [20, 80], 'cr' => [1, 4]],
        ['re' => 'software|saas|apps?\b|platform|crm|erp\b|cloud|ai\b|automation|developer', 'name' => 'Software & technology', 'interests' => ['Technology', 'Software', 'Small business', 'Entrepreneurship'], 'cpc' => [25, 120], 'cr' => [2, 6]],
        ['re' => 'shop|store|buy|cart|fashion|saree|jewell?ery|clothing|product|price', 'name' => 'E-commerce & retail', 'interests' => ['Online shopping', 'Shopping', 'Fashion'], 'cpc' => [5, 25], 'cr' => [1.5, 4]],
        ['re' => 'travel|tours?\b|holiday|hotel|resort|trips?\b', 'name' => 'Travel & hospitality', 'interests' => ['Travel', 'Vacations', 'Hotels'], 'cpc' => [10, 45], 'cr' => [1.5, 5]],
        ['re' => 'insurance|loans?\b|finance|bank|tax\b|accounting|invest|mutual fund', 'name' => 'Finance & insurance', 'interests' => ['Personal finance', 'Investment', 'Insurance'], 'cpc' => [30, 150], 'cr' => [2, 6]],
        ['re' => 'salon|spa\b|beauty|makeup|bridal|wedding|photograph|event', 'name' => 'Beauty & events', 'interests' => ['Beauty', 'Weddings', 'Photography'], 'cpc' => [8, 30], 'cr' => [3, 8]],
        ['re' => 'farm|agri|seeds?\b|fertili[sz]er|organic|tractor|crop', 'name' => 'Agriculture', 'interests' => ['Agriculture', 'Organic farming', 'Gardening'], 'cpc' => [4, 18], 'cr' => [2, 6]],
        ['re' => 'movie|films?\b|cinema|ott\b|web series|streaming|trailer|songs?\b|lyrics|news\b|magazine|podcast|epaper', 'name' => self::MEDIA, 'interests' => ['Movies', 'Entertainment', 'Online streaming'], 'cpc' => [2, 12], 'cr' => [5, 15]],
    ];
    const MEDIA = 'Media & entertainment';
    // What kind of thing is sold decides which search words make sense ("near me" is wrong for a website people only read).
    const KIND = [self::MEDIA => 'media', 'Software & technology' => 'software', 'E-commerce & retail' => 'product', 'Agriculture' => 'product', 'Education & training' => 'course'];
    const DEFAULT_CAT = ['re' => 'services?\b|repairs?\b|works?\b|rental', 'name' => 'Local services', 'interests' => ['Small business', 'Shopping', 'Family'], 'cpc' => [10, 40], 'cr' => [2, 6]];
    // US averages by industry: [cost per click in USD, conversion rate %]. WordStream Google Ads benchmarks 2026
    // (US campaigns, April 2025 to March 2026). Used outside India; the 'cpc' ranges above are for India.
    const US_AVG = ['Food & restaurants' => [2.05, 8.05], 'Healthcare' => [6.17, 6.94], 'Education & training' => [4.81, 13.14], 'Real estate' => [3.22, 3.7], 'Software & technology' => [5.87, 4.85], 'E-commerce & retail' => [4.14, 4.01], 'Travel & hospitality' => [2.14, 5.83], 'Finance & insurance' => [3.39, 2.64], 'Beauty & events' => [4.62, 10.35], self::MEDIA => [1.63, 5.91]];
    const US_ALL = [5.42, 8.18];
    const PER_INR = ['INR' => 1, 'USD' => 1 / 85, 'AED' => 1 / 23, 'GBP' => 1 / 108, 'EUR' => 1 / 92, 'SGD' => 1 / 64, 'MYR' => 1 / 19, 'LKR' => 3.5, 'AUD' => 1 / 57, 'CAD' => 1 / 62, 'NZD' => 1 / 50, 'SAR' => 1 / 23, 'ZAR' => 1 / 5];
    const JUNK = '/\b(trademarks?|copyright|rights|reserved|privacy|cookies?|policy|terms|login|sign in|menu|footer|subscribe|newsletter|sitemap|powered|foundation|partners?|supported|proudly|skip|toggle|click|read more)\b/i';
    // Filler lines are invitations only. Nothing here is a claim the business would have to prove.
    const FILLERS = [
        'service' => ['Enquire Online Today', 'Talk to Our Team', 'See What We Offer', 'Ask Us Your Questions', 'Check Availability', 'Tell Us What You Need', 'View Our Services', 'Learn More Online', 'Plan Ahead With Us', 'See Details on Our Website', 'Get in Touch Today', 'Find Out More'],
        'course' => ['Enquire Online Today', 'See the Course Details', 'Ask About the Next Batch', 'Talk to Our Team', 'Check What You Will Learn', 'View Our Courses', 'Ask Us Your Questions', 'Plan Your Learning', 'Learn More Online', 'Get in Touch Today', 'Find the Right Course', 'Find Out More'],
        'product' => ['See the Full Range', 'Browse Our Products', 'Shop on Our Website', 'Compare Your Options', 'Find the Right One', 'View Product Details', 'See What Is New', 'Ask Us Before You Buy', 'Explore the Collection', 'Check It Out Online', 'Pick Your Favourite', 'Find Out More'],
        'software' => ['See How It Works', 'Explore the Features', 'View the Details', 'Find Out If It Fits You', 'Ask Us Your Questions', 'Talk to Our Team', 'Learn More Online', 'Compare Your Options', 'See What It Can Do', 'Visit Our Website', 'Get in Touch Today', 'Find Out More'],
        'media' => ['Explore Now', 'Browse the Full List', 'See What Is New', 'Read More Online', 'Find Your Next Pick', 'Open It on Your Phone', 'Search the Site', 'Start Here', 'Visit Our Website', 'Take a Look Today', 'See the Latest', 'Find Out More'],
    ];
    const FLUFF = '/^(best|top|leading|trusted|honest|real|quality|premium|affordable|cheap|welcome|home|official|website|online|hands-on|beginners?|latest|worth|watching|watch|tonight|today|now|new|dates?|week|weeks|weekend|month|year|day|days|january|february|march|april|may|june|july|august|september|october|november|december|jan|feb|mar|apr|jun|jul|aug|sep|sept|oct|nov|dec|included|available|popular|great|good|easy|simple|india|tamil nadu|\d.*)$/iu';
    const GOAL_CTA = ['leads' => 'Enquire Now', 'sales' => 'Shop Now', 'calls' => 'Call Us Today', 'store_visits' => 'Visit Us Today', 'app_installs' => 'Download the App', 'awareness' => 'Learn More', 'traffic' => 'Learn More'];
    const META_OBJ = ['leads' => 'OUTCOME_LEADS', 'sales' => 'OUTCOME_SALES', 'calls' => 'OUTCOME_LEADS', 'store_visits' => 'OUTCOME_AWARENESS', 'app_installs' => 'OUTCOME_APP_PROMOTION', 'awareness' => 'OUTCOME_AWARENESS', 'traffic' => 'OUTCOME_TRAFFIC'];
    const META_CTA = ['leads' => 'CONTACT_US', 'sales' => 'SHOP_NOW', 'calls' => 'CALL_NOW', 'store_visits' => 'LEARN_MORE', 'app_installs' => 'DOWNLOAD', 'awareness' => 'LEARN_MORE', 'traffic' => 'LEARN_MORE'];

    /* ───────── helpers ───────── */
    private static function fit(array $list, int $limit): array
    {
        return array_values(array_filter(Text::uniq(array_map(fn($x) => trim(preg_replace('/\s+/u', ' ', (string) $x)), array_filter($list))), fn($x) => Limits::fits($x, $limit)));
    }
    private static function pad(array $list, array $fillers, int $n): array
    {
        return array_slice(Text::uniq(array_merge($list, $fillers)), 0, $n);
    }
    private static function T(string $s): string
    {
        return preg_replace_callback('/\b(ai|ott|seo|crm|erp|ac|ro|led|tv|cctv|it|gst|neet|jee|tnpsc|upsc|ias|uk|usa|uae|mba)\b/i', fn($m) => mb_strtoupper($m[0]), Text::title($s));
    }
    /** Shortens ad text at a comma or full stop, so an ad never ends in the middle of a sentence. */
    private static function trimLine(string $s, int $n): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s), " …");
        if (mb_strlen($s) <= $n) return $s;
        $cut = mb_substr($s, 0, $n);
        $at = max(array_map(fn($c) => (int) mb_strrpos($cut, $c), ['. ', '? ', '! ', ', ', '; ']));
        if ($at < $n * 0.4) $at = (int) mb_strrpos($cut, ' ');
        return preg_replace('/(?:[\s,;:–-]+(?:in|and|a|an|the|of|for|to|with|from|or|by|on|at|your|our))*[\s,;:–-]*$/iu', '', mb_substr($cut, 0, $at + 1));
    }
    private static function clip(?string $s, int $n): string { return Text::clip($s, $n); }

    public static function category(string $text): array
    {
        $best = self::DEFAULT_CAT;
        $bestN = 0;
        foreach (self::CATEGORIES as $c) {
            $n = preg_match_all('/\b(?:' . $c['re'] . ')/i', $text);
            if ($n > $bestN) [$best, $bestN] = [$c, $n];
        }
        return $best;
    }
    private static function catByName(string $name): array
    {
        foreach (self::CATEGORIES as $c) if ($c['name'] === $name) return $c;
        return self::DEFAULT_CAT;
    }
    private static function kind(array $b): string
    {
        return self::KIND[$b['category']] ?? 'service';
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
    /** Selling points, only as the business itself states them (its page or the owner's notes). */
    private static function uspsFrom(string $text): array
    {
        $s = preg_split('/(?<=[.!?])\s+|\s{2,}|\s[•|·]\s|[\r\n]+/u', $text);
        $s = array_filter(array_map('trim', $s), fn($x) => mb_strlen($x) > 8 && mb_strlen($x) <= 60 && !str_ends_with($x, '?'));
        $hits = array_filter($s, fn($x) => !preg_match("/\b(avoid|don'?t|do not|never|only|mention)\b/i", $x) && preg_match('/\b(free (?:[\w-]+ ){0,2}(?:delivery|shipping|trial|consultation|samples?|demo|call|estimate|pickup|installation|parking)|\d+\s?%\s?off|\d+\+?\s?(years?|yrs)[\' ]*(of|experience|in business|warranty)|\d[\d,]*\+?\s?(customers|clients|students|projects)|certified|certificate|guarantee|warranty|award|same[- ]day|24\s?[x\/]\s?7|home delivery|eco|organic|handmade|licensed|no hidden|lifetime)\b/i', $x));
        return array_slice(Text::uniq(array_map(fn($x) => rtrim($x, '.!'), $hits)), 0, 6);
    }

    /**
     * Seed keywords: whole phrases from the title, main heading, description and short headings.
     * Text is split at punctuation and small words, so a phrase never joins two unrelated sentences.
     */
    private static function seedKeywords(array $snap, array $cat): array
    {
        $brand = mb_strtolower(self::brandFrom($snap));
        $brandWords = array_flip(Text::words($brand));
        $cities = array_map('mb_strtolower', self::CITIES);
        $score = [];
        $noCity = fn($t) => preg_replace('/\b(' . implode('|', array_filter($cities, fn($c) => str_contains($c, ' '))) . ')\b/iu', ',', $t);
        $sources = [[4, [$snap['title'] ?? '']], [3, $snap['h1'] ?? []], [2, [$snap['description'] ?? '']], [1, array_filter($snap['headings'] ?? [], fn($h) => count(Text::words($h)) <= 6)]];
        $body = mb_strtolower($snap['text'] ?? '');
        foreach ($sources as [$w, $texts]) foreach ($texts as $t) foreach (Text::chunks($noCity((string) $t), $cities) as $ws) {
            while ($ws && preg_match(self::FLUFF, $ws[0])) array_shift($ws);
            while ($ws && preg_match(self::FLUFF, end($ws))) array_pop($ws);
            if (count($ws) > 4) $ws = array_slice($ws, 0, 4);
            $p = implode(' ', $ws);
            if (!$ws || mb_strlen($p) < 4 || preg_match(self::JUNK, $p) || !array_diff_key(array_flip($ws), $brandWords)) continue;
            $fits = (bool) preg_match('/\b(?:' . $cat['re'] . ')/i', $p);
            if (!$fits && (count($ws) < 2 || $w === 1)) continue; // a loose word, or a heading that isn't about what is sold
            $score[$p] = max($score[$p] ?? 0, $w + ($fits ? 4 : 0) + (count($ws) > 1 ? 1 : -2)) + min(2, substr_count($body, $p) * 0.5);
        }
        arsort($score);
        $keys = array_map('strval', array_keys($score));
        $multi = array_values(array_filter($keys, fn($p) => str_contains($p, ' ')));
        if (count($multi) >= 2) $keys = $multi; // one loose word is too broad to bid on
        // Prefer phrases about the category; use the others only when the page gives nothing better.
        $good = array_values(array_filter($keys, fn($p) => preg_match('/\b(?:' . $cat['re'] . ')/i', $p)));
        return array_slice(count($good) >= 2 ? $good : $keys, 0, 10);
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
        $h1short = !empty($p['h1'][0]) && mb_strlen($p['h1'][0]) < 40 ? $p['h1'][0] : 'What We Offer';
        $titles = array_slice(self::fit(["$K$in | $brand", "$K: $h1short | $brand", "$K$in – $brand", "$brand | $K", "$K | $brand"], 60), 0, 3);
        $descBase = $p['description'] ?: ($p['og']['description'] ?? '') ?: mb_substr($p['textSample'], 0, 200);
        $descs = self::fit([
            self::clip("$K$in from $brand. " . self::clip($descBase, 90) . ' Contact us today.', 158),
            self::clip("Looking for $kw? $brand " . ($city ? "in $city " : '') . 'helps you get it done right. ' . self::clip($descBase, 70) . ' Get in touch today.', 158),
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
                ['title' => "How much does $b cost " . ($city ? "in $city" : 'on average') . '?', 'targetKeyword' => "$b price", 'format' => 'Pricing page / blog'],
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
                ['q' => "How do I get started with $brand?", 'a' => 'Explain the first step: call, message, book online or visit.'],
            ],
        ];
    }

    /* ═════════ Ad brief ═════════ */
    public static function brief(array $snap, string $notes = '', string $country = ''): array
    {
        $all = implode(' ', array_merge([$snap['title'] ?? '', $snap['description'] ?? ''], $snap['h1'] ?? [], $snap['headings'] ?? [], [$snap['text'] ?? '', $notes]));
        // The title, description and main heading say what is sold; the rest of the page only breaks a tie.
        $strong = implode(' ', array_merge([$snap['title'] ?? '', $snap['description'] ?? ''], $snap['h1'] ?? []));
        $cat = self::category($strong);
        if ($cat === self::DEFAULT_CAT && self::category($all) !== self::DEFAULT_CAT && preg_match_all('/\b(?:' . self::category($all)['re'] . ')/i', $all) >= 5) $cat = self::category($all);
        $media = $cat['name'] === self::MEDIA;
        // The owner's own target comes first. Otherwise only cities the page says it is in, not every city it mentions.
        $locs = Text::uniq(array_merge(self::cities($country), self::cities($notes)));
        if (!$locs && !$media) {
            $locs = self::cities(implode(' ', array_merge([$snap['title'] ?? '', $snap['description'] ?? ''], $snap['h1'] ?? [])));
            if (!$locs) $locs = array_values(array_filter(self::cities($snap['text'] ?? ''), fn($c) => preg_match('/\b' . $c . '\b[\s,\-–]*([a-z]{2}[\s,]+|tamil nadu[\s,\-–]*)?(\d{3}\s?\d{3}|\d{5}|[a-z]{1,2}\d[a-z\d]?\s\d[a-z]{2})\b/iu', $snap['text'])));
        }
        $locs = array_slice($locs, 0, 4);
        $goal = $media ? 'traffic' : (preg_match('/add to cart|buy now|shop now|checkout|cart/i', $all) ? 'sales' : (($snap['forms'] ?? 0) > 0 ? 'leads' : (!empty($snap['phone']) || !empty($snap['whatsapp']) ? 'calls' : 'leads')));
        preg_match_all('/(₹|\brs\.?|\binr|\$|\baed|£|€)\s?\d[\d,]*(\.\d+)?(\s?(\/-|per \w+|onwards))?/iu', $all, $pm);
        $usps = array_slice(Text::uniq(array_merge(self::uspsFrom($notes), $media ? [] : self::uspsFrom($snap['text'] ?? ''))), 0, 6);
        if (preg_match("/\b(avoid|don'?t|do not|no|without)\b[^.]*\bprices?\b/i", $notes)) $pm[0] = [];
        return [
            'businessName' => self::brandFrom($snap),
            'offering' => self::clip($snap['description'] ?: ($snap['h1'][0] ?? $snap['title'] ?? ''), 160),
            'category' => $cat['name'],
            'usps' => $usps,
            'targetAudience' => 'People' . (($in = $locs ? implode(', ', $locs) : $country) ? " in $in" : '') . ' looking for ' . (self::seedKeywords($snap, $cat)[0] ?? mb_strtolower($cat['name'])),
            'locations' => $locs ?: array_values(array_filter([$country])),
            'tone' => 'Friendly and trustworthy',
            'primaryGoal' => $goal,
            'competitors' => [],
            'priceSignals' => implode(', ', array_slice(Text::uniq($pm[0]), 0, 3)),
            'seedKeywords' => self::seedKeywords($snap, $cat),
        ];
    }

    /* ═════════ Google Search plan ═════════ */
    public static function google(array $b, array $s, ?array $snap = null): array
    {
        $city = '';
        foreach ($b['locations'] as $l) if (in_array(self::T($l), self::CITIES)) { $city = self::T($l); break; }
        $kind = self::kind($b);
        $seeds = array_slice(Text::uniq($b['seedKeywords']), 0, 4) ?: [mb_strtolower($b['category'])];
        $priceOk = trim((string) ($b['priceSignals'] ?? '')) !== '';
        $cta = self::GOAL_CTA[$b['primaryGoal']] ?? 'Learn More';
        $usps = self::realUsps($b);
        $groups = [];
        foreach ($seeds as $seed) {
            $kw = mb_strtolower($seed);
            $T = self::T($kw);
            $add = [['text' => $kw, 'match' => 'phrase', 'intent' => 'commercial', 'priority' => 'high'], ['text' => $kw, 'match' => 'exact', 'intent' => 'commercial', 'priority' => 'high']];
            if ($city && $kind !== 'media') {
                $add[] = ['text' => "$kw in " . mb_strtolower($city), 'match' => 'phrase', 'intent' => 'local', 'priority' => 'high'];
                if ($kind !== 'software') $add[] = ['text' => "$kw near me", 'match' => 'phrase', 'intent' => 'local', 'priority' => 'medium'];
            }
            if ($kind === 'media') $add[] = ['text' => str_starts_with($kw, 'latest ') ? "$kw list" : "latest $kw", 'match' => 'phrase', 'intent' => 'informational', 'priority' => 'medium'];
            elseif ($priceOk || $kind !== 'service') $add[] = ['text' => $kw . ($kind === 'course' ? ' fees' : ' price'), 'match' => 'phrase', 'intent' => 'transactional', 'priority' => 'medium'];
            if ($kind === 'product') $add[] = ['text' => "buy $kw online", 'match' => 'phrase', 'intent' => 'transactional', 'priority' => 'medium'];
            $keywords = array_map(fn($k) => $k + ['estCpcBand' => $k['priority'] === 'high' ? 'medium' : 'low'], $add);
            // Only facts from the brief, plus invitations to act. No "Best", "Top Rated" or "Trusted" without proof.
            $headlines = self::pad(self::fit(array_merge([$T, $city && $kind !== 'media' ? "$T in $city" : '', $b['businessName'], $cta, $priceOk ? 'See Prices on Our Website' : '', "$T Online", "Explore $T"], array_map([self::class, 'T'], $usps), ["$T: Learn More", "{$b['businessName']} Online"]), Limits::HEADLINE), self::fit(self::FILLERS[$kind], Limits::HEADLINE), 15);
            $descriptions = self::pad(self::fit([
                self::trimLine("{$b['businessName']}: {$b['offering']}", Limits::DESCRIPTION),
                self::trimLine("Looking for $kw" . ($city && $kind !== 'media' ? " in $city" : '') . '? ' . ($usps ? "{$usps[0]}. " : "See what {$b['businessName']} offers. ") . "$cta.", Limits::DESCRIPTION),
                $usps ? self::trimLine(implode('. ', array_slice($usps, 0, 2)) . '.', Limits::DESCRIPTION) : '',
            ], Limits::DESCRIPTION), self::fit([self::clip("Visit the {$b['businessName']} website for full details. $cta.", Limits::DESCRIPTION), $kind === 'media' ? 'Browse, search and find what you want in one place.' : 'Have a question? Ask us before you decide. All the details are on our website.'], Limits::DESCRIPTION), 4);
            $words = explode(' ', $kw);
            $groups[] = ['name' => mb_substr($T, 0, 60), 'theme' => "Searches about \"$kw\"", 'keywords' => $keywords, 'negatives' => [], 'headlines' => $headlines, 'descriptions' => $descriptions, 'path1' => $words[0] ?? 'info', 'path2' => $words[1] ?? mb_strtolower($city)];
        }
        $line = fn($s) => self::clip($s, Limits::SITELINK_LINE);
        return [
            'campaignName' => mb_substr("Search | {$b['businessName']} | " . ($b['locations'][0] ?? 'All'), 0, 80),
            'bidStrategy' => 'Maximize clicks for the first 2 weeks, then Maximize conversions once tracking records conversions',
            'adGroups' => $groups,
            'campaignNegatives' => $kind === 'media' ? ['jobs', 'job', 'salary', 'careers', 'internship', 'torrent', 'download'] : ['free', 'jobs', 'job', 'salary', 'careers', 'internship', 'pdf', 'download', 'diy', 'how to make', 'wikipedia', 'meaning', 'second hand', 'used', 'cheap'],
            'sitelinks' => self::sitelinks($snap),
            'callouts' => array_slice(Text::uniq(array_merge(self::fit(array_map([self::class, 'T'], $usps), Limits::CALLOUT), array_keys(array_filter([
                'Call Us Directly' => !empty($snap['phone']), 'Chat on WhatsApp' => !empty($snap['whatsapp']), 'Online Enquiry Form' => $kind !== 'media' && ($snap['forms'] ?? 0) > 0, 'Prices on Our Website' => $priceOk,
            ])))), 0, 8),
            'snippet' => ['header' => 'Service catalog', 'values' => self::fit(array_map([self::class, 'T'], $seeds), Limits::SNIPPET)],
            'pmax' => [
                'headlines' => array_slice(self::fit(array_merge([$b['businessName']], array_map([self::class, 'T'], $seeds), [$cta]), Limits::HEADLINE), 0, 5),
                'longHeadlines' => self::fit([self::trimLine("{$b['businessName']}: {$b['offering']}", Limits::PMAX_LONG), self::clip(self::T($seeds[0]) . ($city ? " in $city" : '') . ". $cta today", Limits::PMAX_LONG)], Limits::PMAX_LONG),
                'descriptions' => self::fit([self::trimLine($b['offering'], 60), self::clip((implode('. ', array_slice($usps, 0, 2)) ?: $b['businessName']) . ". $cta.", Limits::DESCRIPTION)], Limits::DESCRIPTION),
                'imageIdeas' => ['Your real team or shop front (people trust real faces)', 'Product or service in use, close-up', 'Happy customer with a short quote', 'Simple offer card with your logo'],
                'audienceSignals' => ['Custom segment: people searching ' . implode(', ', array_slice($seeds, 0, 3)), 'Your website visitors', 'Your customer list (upload)'],
            ],
        ];
    }

    /** Sitelinks only to pages that really exist on the site (read from its own links). */
    private static function sitelinks(?array $snap): array
    {
        $want = [
            ['re' => 'contact|reach us', 'text' => 'Contact Us', 'line1' => 'Ask us anything', 'line2' => 'See all the ways to reach us'],
            ['re' => 'about', 'text' => 'About Us', 'line1' => 'Who we are', 'line2' => 'Read our story'],
            ['re' => 'pricing|price|fees|plans', 'text' => 'Prices', 'line1' => 'See our prices', 'line2' => 'Details on our website'],
            ['re' => 'service|product|course|shop|menu|collection|catalog', 'text' => '', 'line1' => 'See what we offer', 'line2' => 'Details on our website'],
            ['re' => 'faq', 'text' => 'FAQ', 'line1' => 'Common questions', 'line2' => 'Answered on our website'],
        ];
        $out = [];
        foreach ($want as $w) foreach ($snap['links'] ?? [] as $l) {
            if (!preg_match('/\b(' . $w['re'] . ')/i', $l['text'] . ' ' . str_replace(['-', '_', '/'], ' ', $l['path'])) || in_array($l['path'], array_column($out, 'path'), true)) continue;
            $text = $w['text'] ?: self::T($l['text']);
            if ($text === '' || !Limits::fits($text, Limits::SITELINK_TEXT)) continue;
            $out[] = ['text' => $text, 'line1' => $w['line1'], 'line2' => $w['line2'], 'path' => $l['path']];
            break;
        }
        return $out;
    }

    /* ═════════ Meta plan ═════════ */
    public static function meta(array $b, ?array $snap = null): array
    {
        $cat = self::catByName($b['category']);
        $kw = $b['seedKeywords'][0] ?? mb_strtolower($b['category']);
        $usps = self::realUsps($b);
        $goal = $b['primaryGoal'];
        $loc = $b['locations'][0] ?? 'All';
        $head = fn($s) => self::clip($s, Limits::META_HEADLINE);
        $cta = self::META_CTA[$goal] ?? 'LEARN_MORE';
        $ctaText = self::GOAL_CTA[$goal] ?? 'Learn More';
        $price = $b['priceSignals'] ? trim(preg_split('/,\s/', $b['priceSignals'])[0]) : '';
        return [
            'campaignName' => mb_substr((['sales' => 'Sales', 'traffic' => 'Traffic', 'awareness' => 'Awareness'][$goal] ?? 'Leads') . " | {$b['businessName']} | $loc", 0, 80),
            'objective' => self::META_OBJ[$goal] ?? 'OUTCOME_LEADS',
            'whyObjective' => 'Chosen from your main goal.' . (in_array($goal, ['leads', 'calls']) ? ' Leads objective with an instant form or WhatsApp suits small budgets.' : ''),
            'adSets' => [
                ['name' => "Broad | $loc | 22-55", 'type' => 'broad', 'ageMin' => 22, 'ageMax' => 55, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => [], 'notes' => "No interests: let Meta's Advantage+ audience find buyers. Usually the cheapest once the pixel has data.", 'budgetShare' => 50],
                ['name' => "Interests | {$cat['name']}", 'type' => 'interest', 'ageMin' => 22, 'ageMax' => 55, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => $cat['interests'], 'notes' => 'Add these interests in Ads Manager (search each name). Good for the first 1-2 weeks while the pixel learns.', 'budgetShare' => 30],
                ['name' => 'Retargeting | Website + Instagram engagers 30d', 'type' => 'retargeting', 'ageMin' => 18, 'ageMax' => 65, 'gender' => 'all', 'locations' => $b['locations'], 'interests' => [], 'notes' => 'Custom audience: website visitors (needs Meta Pixel) plus people who engaged with your Instagram/Facebook in 30 days.', 'budgetShare' => 20],
            ],
            'ads' => [
                ['name' => 'Problem → solution', 'angle' => 'Pain point', 'primaryText' => "Looking for $kw? " . ($usps ? "{$usps[0]}. " : '') . "See what {$b['businessName']} offers.", 'headline' => $head(self::T($kw)), 'description' => self::clip($ctaText, Limits::META_DESCRIPTION), 'cta' => $cta, 'format' => 'reel', 'creativeBrief' => 'First 3 seconds: the problem your customer feels. Then your product/service solving it. End with your logo.'],
                $price
                    ? ['name' => 'Price', 'angle' => 'Price', 'primaryText' => "{$b['offering']} Price on our website: $price.", 'headline' => $head("Price: $price"), 'description' => 'Details on our website', 'cta' => $cta, 'format' => 'single_image', 'creativeBrief' => 'Clean image with the price in large text, your logo, bright background. Check the price is still right before launch.']
                    : ['name' => 'What you get', 'angle' => 'Clarity', 'primaryText' => $b['offering'], 'headline' => $head("What {$b['businessName']} Offers"), 'description' => 'Details on our website', 'cta' => $cta, 'format' => 'single_image', 'creativeBrief' => 'One clean photo of the real product, place or screen, with a short line saying what it is.'],
                $usps
                    ? ['name' => 'Reasons to choose', 'angle' => 'Selling points', 'primaryText' => "{$b['businessName']}: " . implode(' · ', array_slice($usps, 0, 3)) . '.', 'headline' => $head("Why {$b['businessName']}?"), 'description' => 'See the details', 'cta' => 'LEARN_MORE', 'format' => 'carousel', 'creativeBrief' => 'Carousel: one selling point per card with a real photo. Add real customer reviews if you have permission to use them.']
                    : ['name' => 'Common question', 'angle' => 'Question', 'primaryText' => "Have a question about $kw? Ask {$b['businessName']}.", 'headline' => $head('Ask Us About It'), 'description' => 'See the details', 'cta' => 'LEARN_MORE', 'format' => 'carousel', 'creativeBrief' => 'Carousel: one question customers often ask per card, with the short answer. Add your selling points to the brief for stronger ads.'],
                ['name' => 'Behind the scenes', 'angle' => 'Authenticity', 'primaryText' => "Meet the team behind {$b['businessName']}.", 'headline' => $head("Meet {$b['businessName']}"), 'description' => 'Say hello', 'cta' => $goal === 'calls' ? 'CALL_NOW' : (!empty($snap['whatsapp']) ? 'WHATSAPP_MESSAGE' : 'LEARN_MORE'), 'format' => 'video', 'creativeBrief' => 'Phone-shot vertical video, 15-20s, founder talking to camera, subtitles on.'],
            ],
            'placementsAdvice' => 'Use Advantage+ placements. Make every creative vertical (9:16) first; Reels and Stories are usually the cheapest.',
        ];
    }

    /* ═════════ Strategy, budget, landing page ═════════ */
    private static function estimates(array $cat, string $currency, array $locations): array
    {
        $round = fn($n) => $n >= 10 ? (int) round($n) : round($n, 2);
        $india = in_array($currency, ['INR', 'LKR'], true) || preg_match('/\bindia\b/i', implode(' ', $locations));
        if ($india) {
            $rate = self::PER_INR[$currency] ?? 1;
            return ['cpcLow' => $round($cat['cpc'][0] * $rate), 'cpcHigh' => $round($cat['cpc'][1] * $rate), 'convRateLowPct' => $cat['cr'][0], 'convRateHighPct' => $cat['cr'][1],
                'assumptions' => 'Rule-of-thumb ranges for ' . mb_strtolower($cat['name']) . ' in India, not live auction data. Check Google Keyword Planner for real bids.'];
        }
        [$cpc, $cr] = self::US_AVG[$cat['name']] ?? self::US_ALL;
        $rate = (self::PER_INR[$currency] ?? self::PER_INR['USD']) / self::PER_INR['USD'];
        return ['cpcLow' => $round($cpc * 0.5 * $rate), 'cpcHigh' => $round($cpc * 1.5 * $rate), 'convRateLowPct' => round($cr * 0.5, 1), 'convRateHighPct' => round($cr * 1.25, 1),
            'assumptions' => 'A range around the US average for ' . (isset(self::US_AVG[$cat['name']]) ? mb_strtolower($cat['name']) : 'all industries') . ' (WordStream benchmarks 2026), not live auction data. Clicks often cost less outside the US. Check Google Keyword Planner for your own country.'];
    }

    public static function strategy(array $b, array $s, ?array $snap): array
    {
        $cat = self::catByName($b['category']);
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
            else $issues[] = ['issue' => 'No chat option', 'fix' => 'If your customers use WhatsApp or another chat app, add a button for it. Many prefer it to forms.', 'impact' => 'low'];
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
            'estimates' => self::estimates($cat, $s['currency'], $b['locations'] ?? []),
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
                'headlineSuggestion' => self::clip(self::T($b['seedKeywords'][0] ?? $b['category']) . ($loc0 && in_array(self::T($loc0), self::CITIES) ? " in $loc0" : '') . ': ' . ($usps[0] ?? $b['offering']), 90),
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
        $v = self::fit([$t, "Explore $t", "$t: Learn More", "$t. Enquire Now", "Ask About $t", $brand ? "$t at $brand" : '', "See $t Details", "Looking for $t?"], $limit);
        return array_slice(self::pad(array_values(array_filter($v, fn($x) => $x !== $t)), self::fit(self::FILLERS['service'], $limit), 5), 0, 5);
    }
}

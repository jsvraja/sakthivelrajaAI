<?php
// GEO / AEO analyzer: how ready a page is to be found, read, quoted and cited by AI answer
// engines (ChatGPT, Claude, Perplexity, Gemini / Google AI Overviews, Copilot).
// Five pillars: access, answers (AEO), citations (GEO), entities, discovery.

final class Geo
{
    /** [robots.txt token, who runs it, what it does, kind: search = used to answer / cite live, train = model training only] */
    const BOTS = [
        ['OAI-SearchBot', 'OpenAI', 'ChatGPT search results', 'search'],
        ['ChatGPT-User', 'OpenAI', 'Opens pages when a ChatGPT user asks', 'search'],
        ['GPTBot', 'OpenAI', 'Training data for GPT models', 'train'],
        ['Claude-SearchBot', 'Anthropic', 'Claude search results', 'search'],
        ['Claude-User', 'Anthropic', 'Opens pages when a Claude user asks', 'search'],
        ['ClaudeBot', 'Anthropic', 'Training data for Claude models', 'train'],
        ['PerplexityBot', 'Perplexity', 'Perplexity answers and citations', 'search'],
        ['Perplexity-User', 'Perplexity', 'Opens pages when a Perplexity user asks', 'search'],
        ['Googlebot', 'Google', 'Google Search and AI Overviews / AI Mode', 'search'],
        ['Google-Extended', 'Google', 'Gemini model training and grounding', 'train'],
        ['Bingbot', 'Microsoft', 'Bing, Copilot, and the index ChatGPT search also uses', 'search'],
        ['Applebot-Extended', 'Apple', 'Apple Intelligence training', 'train'],
        ['Meta-ExternalAgent', 'Meta', 'Meta AI training', 'train'],
        ['Amazonbot', 'Amazon', 'Alexa and Amazon AI answers', 'search'],
        ['DuckAssistBot', 'DuckDuckGo', 'DuckDuckGo AI answers', 'search'],
        ['CCBot', 'Common Crawl', 'Open dataset many AI models train on', 'train'],
    ];

    /** Which pillar each check belongs to (checks may come from other categories). */
    const PILLARS = [
        'access' => ['label' => 'AI crawler access', 'weight' => 25, 'ids' => ['ai-crawlers', 'ai-snippet', 'ai-render', 'indexable', 'robots-blocked']],
        'answers' => ['label' => 'Answer-ready (AEO)', 'weight' => 25, 'ids' => ['aeo-intro', 'aeo-answers', 'faq-schema', 'aeo-structure']],
        'citations' => ['label' => 'Worth citing (GEO)', 'weight' => 20, 'ids' => ['geo-facts', 'geo-sources', 'geo-proof', 'eeat', 'geo-updated']],
        'entities' => ['label' => 'Clear entity', 'weight' => 15, 'ids' => ['entity-org', 'entity-offer', 'entity-density', 'entity-brand']],
        'discovery' => ['label' => 'Discoverable', 'weight' => 15, 'ids' => ['llms-txt', 'geo-bing', 'sitemap', 'canonical']],
    ];

    /** Runs the GEO/AEO checks. Returns the details shown in the analyzer card. */
    public static function run(Checks $C, Dom $d, array $ctx): array
    {
        $robotsTxt = $ctx['robotsTxt'];
        $path = $ctx['path'];
        $mainText = $ctx['mainText'];
        $headings = $ctx['headings'];
        $types = $ctx['types'];
        $ld = $ctx['ld'];

        // ── Access: every AI crawler, one by one.
        $bots = [];
        foreach (self::BOTS as [$ua, $owner, $what, $kind]) {
            $bots[] = ['bot' => $ua, 'owner' => $owner, 'purpose' => $what, 'kind' => $kind, 'allowed' => $robotsTxt === '' || Audit::robotsAllows($robotsTxt, $path, $ua)];
        }
        $blockedSearch = array_values(array_filter($bots, fn($b) => !$b['allowed'] && $b['kind'] === 'search'));
        $blockedTrain = array_values(array_filter($bots, fn($b) => !$b['allowed'] && $b['kind'] === 'train'));
        $names = fn($l) => implode(', ', array_column($l, 'bot'));
        if ($blockedSearch) $C->fail('ai', 'ai-crawlers', 'AI answer engines are blocked', 'high', 'robots.txt blocks ' . $names($blockedSearch) . '. These bots fetch pages to answer and cite live questions, so this page cannot appear in those answers.', 'Remove the Disallow rules for these user-agents in robots.txt. Blocking training bots (GPTBot, ClaudeBot, Google-Extended, CCBot) is a separate choice and does not stop AI search citations.', $bots);
        elseif ($blockedTrain) $C->pass('ai', 'ai-crawlers', 'AI search bots allowed (training bots blocked)', 'All answer and search bots can read this page. ' . $names($blockedTrain) . ' (model training only) are blocked, which is a fair business choice.', $bots);
        else $C->pass('ai', 'ai-crawlers', 'All AI crawlers allowed', count($bots) . ' AI and search bots checked against robots.txt.', $bots);

        $robots = strtolower(($d->attr('//meta[@name="robots"]', 'content') ?? '') . ',' . ($d->attr('//meta[@name="googlebot"]', 'content') ?? '') . ',' . ($ctx['xRobots'] ?? ''));
        $maxSnip = preg_match('/max-snippet\s*:\s*(-?\d+)/', $robots, $m) ? (int) $m[1] : null;
        $noSnipEls = count($d->all('//*[@data-nosnippet]'));
        if (str_contains($robots, 'nosnippet') || $maxSnip === 0) $C->fail('ai', 'ai-snippet', 'Snippets are switched off', 'high', 'A nosnippet / max-snippet:0 rule stops Google from quoting this page in results and AI Overviews.', 'Remove nosnippet (and max-snippet:0) from the robots meta tag or X-Robots-Tag header.');
        elseif ($maxSnip !== null && $maxSnip > 0 && $maxSnip < 160) $C->warn('ai', 'ai-snippet', 'Snippet length is limited', 'medium', "max-snippet:$maxSnip lets Google quote only $maxSnip characters, too short for most AI answers.", 'Use max-snippet:-1 (no limit) in the robots meta tag.');
        else $C->pass('ai', 'ai-snippet', 'Page can be quoted', $noSnipEls ? "$noSnipEls sections are marked data-nosnippet; everything else can be quoted." : 'No nosnippet or max-snippet limits.');

        // AI crawlers do not run JavaScript: content must be in the HTML.
        $wc = count(Text::words($mainText));
        $shell = (bool) $d->all('//div[@id="root" or @id="app" or @id="__next" or @id="__nuxt"][not(normalize-space())]') || preg_match('/enable javascript|requires javascript|need to enable javascript/i', implode(' ', array_map([Dom::class, 'text'], $d->all('//noscript'))));
        if ($wc < 80 && $shell) $C->fail('ai', 'ai-render', 'Content needs JavaScript to show', 'high', "Only about $wc words are in the HTML; the rest is drawn by JavaScript. GPTBot, ClaudeBot and PerplexityBot don't run JavaScript, so to them this page is almost empty.", 'Turn on server-side rendering or pre-rendering (Next.js/Nuxt SSR, a prerender plugin), so the main text is in the HTML.');
        elseif ($wc < 80) $C->warn('ai', 'ai-render', 'Very little text in the HTML', 'medium', "About $wc words are readable without JavaScript. AI crawlers see only this.", 'Make sure the main content is in the HTML, not loaded later by scripts.');
        else $C->pass('ai', 'ai-render', 'Content is readable without JavaScript', "About $wc words are in the HTML that AI crawlers read.");

        // ── Answers (AEO).
        $paras = array_values(array_filter(array_map(fn($p) => Dom::text($p), $d->all('//main//p | //article//p | //body//p')), fn($t) => count(Text::words($t)) >= 12));
        $paras = array_values(array_unique($paras));
        $first = $paras[0] ?? '';
        $fw = count(Text::words($first));
        $defines = (bool) preg_match('/\b(is|are|offers?|provides?|helps?|makes?|sells?|builds?|serves?|specialis|specializ|we are|we help|founded)\b/i', $first);
        $intro = ['text' => mb_substr($first, 0, 400), 'words' => $fw];
        if ($first === '') $C->warn('ai', 'aeo-intro', 'No clear opening paragraph', 'medium', "There's no paragraph near the top that sums up the page. AI engines lift the first clear summary they find.", 'Right under the H1, add a 40–60 word paragraph saying who you are, what you offer, where, and for whom.');
        elseif ($fw > 120) $C->warn('ai', 'aeo-intro', 'Opening paragraph is too long to quote', 'medium', "The first paragraph is $fw words. AI answers quote 40–60 word chunks.", 'Start with a short 40–60 word summary, then add detail in later paragraphs.', $intro);
        elseif (!$defines) $C->warn('ai', 'aeo-intro', "Opening doesn't say what you do", 'low', 'The first paragraph does not directly state what the business or page offers.', 'Begin with a plain answer, e.g. "[Brand] is a [what] in [city] that helps [who] [do what]."', $intro);
        else $C->pass('ai', 'aeo-intro', 'Direct answer up front', "The first paragraph ($fw words) states what this page offers.", $intro);

        $qs = [];
        foreach ($d->all('//h2|//h3|//h4|//summary|//dt') as $h) {
            $q = Dom::text($h);
            if (!preg_match('/\?$|^(how|what|why|when|where|which|who|can|is|are|does|do|should|will)\b|^(எப்படி|என்ன|ஏன்|எப்போது|எங்கே|யார்)/iu', $q)) continue;
            // The answer is the next block of text after the heading.
            $ans = '';
            // Headings inside a wrapper (div > h3) answer from the wrapper's next block too.
            $start = $h->nextSibling ?? null;
            if (!$start && $h->parentNode && $h->parentNode->nodeName !== 'body') $start = $h->parentNode->nextSibling;
            for ($n = $start; $n; $n = $n->nextSibling) {
                if ($n instanceof DOMElement && preg_match('/^h[1-6]$/', $n->nodeName)) break;
                $t = trim($n->textContent);
                if ($t === '') continue;
                $ans = $t; // the first block right after the question is the answer
                break;
            }
            if ($h->nodeName === 'summary' && $h->parentNode) $ans = trim(str_replace($q, '', Dom::text($h->parentNode)));
            if ($h->nodeName === 'dt') {
                $dd = $d->x->query('following-sibling::dd[1]', $h)->item(0);
                $ans = $dd ? Dom::text($dd) : '';
            }
            $aw = count(Text::words(trim(preg_replace('/\s+/u', ' ', $ans))));
            $qs[] = ['q' => mb_substr($q, 0, 140), 'words' => $aw, 'good' => $aw >= 15 && $aw <= 90];
            if (count($qs) >= 20) break;
        }
        $good = count(array_filter($qs, fn($q) => $q['good']));
        if (!$qs) $C->warn('ai', 'aeo-answers', 'No question-and-answer blocks', 'medium', 'People ask AI full questions. Pages with "question heading + short answer" blocks get quoted far more often.', 'Add 4–8 real customer questions as H2/H3 headings, each followed by a 40–80 word direct answer.');
        elseif ($good < max(1, (int) ceil(count($qs) / 2))) $C->warn('ai', 'aeo-answers', 'Questions without short answers', 'medium', "$good of " . count($qs) . ' question headings are followed by a quotable 15–90 word answer.', 'Under each question, put the direct answer first in one short paragraph, then the details.', $qs);
        else $C->pass('ai', 'aeo-answers', 'Quotable answer blocks', "$good of " . count($qs) . ' questions have a short, direct answer right below them.', $qs);

        $hasFaqText = (bool) array_filter($headings, fn($h) => preg_match('/faq|frequently asked|questions/i', $h['text'])) || count($qs) >= 3;
        if ($hasFaqText && !array_intersect($types, ['FAQPage', 'QAPage'])) $C->warn('ai', 'faq-schema', 'FAQ has no FAQPage schema', 'low', 'The questions are on the page but not marked up, so engines have to guess which text answers which question.', 'Wrap the FAQ in FAQPage JSON-LD (the fix plan can write it for you).');
        elseif (array_intersect($types, ['FAQPage', 'QAPage'])) $C->pass('ai', 'faq-schema', 'FAQ schema present', 'Questions and answers are machine-readable.');

        $lists = count(array_filter($d->all('//main//ul|//main//ol|//article//ul|//article//ol|//body//ol'), fn($l) => $d->x->query('./li', $l)->length >= 3 && $d->x->query('ancestor::nav|ancestor::header|ancestor::footer', $l)->length === 0));
        $tables = count($d->all('//table[.//th]'));
        if ($wc > 300 && !$lists && !$tables) $C->warn('ai', 'aeo-structure', 'No lists or tables', 'low', 'AI answers often reuse steps, bullet lists and comparison tables, and this page has none.', 'Turn features, steps, prices or comparisons into bullet lists or a simple table.');
        elseif ($lists || $tables) $C->pass('ai', 'aeo-structure', 'Lists and tables to reuse', "$lists content lists and $tables tables.");

        // ── Citations (GEO): specific, verifiable, attributable content.
        preg_match_all('/(₹|rs\.?|\$|€|£)\s?\d[\d,.]*|\d[\d,.]*\s?(%|percent|\+)|\b\d[\d,.]*\s+(years?|yrs|customers|clients|students|projects|patients|orders|reviews|branches|cities|countries|members|downloads|users)\b|\b(19|20)\d{2}\b/iu', $mainText, $m);
        $facts = count($m[0]);
        if ($facts >= 5) $C->pass('ai', 'geo-facts', 'Specific facts and numbers', "$facts numbers, prices, dates or statistics. Specific claims get cited more than vague ones.", $facts);
        else $C->warn('ai', 'geo-facts', 'Few specific facts', 'medium', "Only $facts numbers, prices or statistics. AI engines prefer to cite pages with concrete, checkable facts.", 'Add real numbers: years in business, customers served, prices, delivery times, ratings, results with dates.', $facts);

        $authority = 0;
        foreach ($ctx['external'] as $l) if (preg_match('/\.(gov|gov\.in|nic\.in|edu|ac\.in|ac\.uk|int)$|wikipedia\.org$|who\.int$|un\.org$|rbi\.org\.in$|nature\.com$|ncbi\.nlm\.nih\.gov$/i', (string) parse_url($l['abs'], PHP_URL_HOST))) $authority++;
        $cites = count($d->all('//cite|//blockquote[@cite]|//sup/a[starts-with(@href,"#")]'));
        if ($authority || $cites) $C->pass('ai', 'geo-sources', 'Cites sources', "$authority links to official or reference sites" . ($cites ? ", $cites citations" : '') . '.');
        else $C->warn('ai', 'geo-sources', 'No sources cited', 'low', 'Claims without sources are less likely to be trusted and quoted.', 'Back key claims with links to official or reference sources (government sites, standards bodies, research, Wikipedia).');

        $reviewSchema = (bool) array_intersect($types, ['Review', 'AggregateRating']);
        $proofText = preg_match('/testimonial|reviews?|rated\s+\d|\d(\.\d)?\s?(\/\s?5|stars?|★)|what (our )?(customers|clients) say|case stud/i', $mainText);
        if ($reviewSchema) $C->pass('ai', 'geo-proof', 'Reviews marked up', 'Review / AggregateRating schema gives AI engines third-party proof.');
        elseif ($proofText || $d->all('//blockquote')) $C->warn('ai', 'geo-proof', 'Reviews not marked up', 'low', 'The page shows reviews or testimonials, but without Review / AggregateRating schema.', 'Add AggregateRating (rating and count) to your LocalBusiness / Product JSON-LD, using your real Google rating.');
        else $C->warn('ai', 'geo-proof', 'No reviews or proof', 'medium', 'No testimonials, ratings or case studies. AI engines look for third-party proof before recommending a business.', 'Show 3–5 real customer reviews with names, your Google rating, and a short case study with numbers.');

        $modified = null;
        $walk = function ($o) use (&$walk, &$modified) {
            if (!is_array($o)) return;
            if (!$modified && isset($o['dateModified']) && is_string($o['dateModified'])) $modified = $o['dateModified'];
            foreach ($o as $v) $walk($v);
        };
        $walk($ld);
        $modified = $modified ?: $d->attr('//meta[@property="article:modified_time"]', 'content');
        $ts = $modified ? strtotime($modified) : false;
        if ($ts) {
            $days = (int) floor((time() - $ts) / 86400);
            if ($days > 365) $C->warn('ai', 'geo-updated', 'Content looks old', 'low', 'Last updated ' . gmdate('j M Y', $ts) . " ($days days ago). AI engines favour fresh pages for anything time-sensitive.", 'Review and refresh the page, and set dateModified in the schema when you do.', $modified);
            else $C->pass('ai', 'geo-updated', 'Recently updated', 'Last updated ' . gmdate('j M Y', $ts) . '.', $modified);
        } elseif ($d->all('//time[@datetime]') || preg_match('/(updated|last modified|published)[^.]{0,30}\b(19|20)\d{2}\b/i', $mainText)) {
            $C->pass('ai', 'geo-updated', 'Dates shown on the page', 'The page shows when it was published or updated.');
        } else {
            $C->info('ai', 'geo-updated', 'No "last updated" date', 'Add dateModified to the page schema (or a visible "Updated on" line) so engines know the content is current.');
        }

        // ── Discovery: ChatGPT search and Copilot lean on Bing's index.
        $bing = $d->attr('//meta[@name="msvalidate.01"]', 'content') || !empty($ctx['bingAuth']);
        if ($bing) $C->pass('ai', 'geo-bing', 'Verified in Bing Webmaster Tools', 'Bing powers Copilot and much of ChatGPT search.');
        else $C->warn('ai', 'geo-bing', 'Not verified with Bing', 'medium', 'No Bing Webmaster Tools verification found. Bing powers Copilot and a large part of ChatGPT search, so it matters for AI visibility.', 'Sign up at bing.com/webmasters (you can import from Google Search Console in one click), submit your sitemap, and turn on IndexNow.');

        return ['bots' => $bots, 'intro' => $intro, 'questions' => $qs, 'facts' => $facts];
    }

    /** GEO score and pillar scores from the audit's checks. */
    public static function score(array $checks): array
    {
        $pts = ['high' => 10, 'medium' => 5, 'low' => 2];
        $byId = [];
        foreach ($checks as $c) if (in_array($c['category'], ['ai', 'technical', 'schema'], true)) $byId[$c['id']] = $c;
        $pillars = [];
        $total = 0;
        $w = 0;
        foreach (self::PILLARS as $k => $p) {
            $max = 0;
            $got = 0;
            $issues = [];
            foreach ($p['ids'] as $id) {
                $c = $byId[$id] ?? null;
                if (!$c || $c['status'] === 'info') continue;
                $v = $pts[$c['status'] === 'pass' && $c['impact'] === 'low' ? 'medium' : $c['impact']] ?? 5;
                $max += $v;
                $got += $c['status'] === 'pass' ? $v : ($c['status'] === 'warn' ? $v * 0.5 : 0);
                if ($c['status'] !== 'pass') $issues[] = $id;
            }
            $s = $max ? (int) round($got / $max * 100) : null;
            $pillars[$k] = ['label' => $p['label'], 'score' => $s, 'issues' => $issues];
            if ($s !== null) {
                $total += $s * $p['weight'];
                $w += $p['weight'];
            }
        }
        return ['score' => $w ? (int) round($total / $w) : 0, 'pillars' => $pillars];
    }

    /** Hostnames of AI assistants, for the referral-traffic tool and GA4 regex. */
    const AI_SOURCES = 'chatgpt\.com|chat\.openai\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|bard\.google\.com|copilot\.microsoft\.com|copilot\.cloud\.microsoft|edgeservices\.bing\.com|deepseek\.com|meta\.ai|grok\.com|you\.com|phind\.com|poe\.com|chat\.mistral\.ai|duckduckgo\.com/\?.*ia=chat';
}

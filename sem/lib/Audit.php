<?php
// Deterministic SEO audit: fetches the page, robots.txt, sitemap, llms.txt and a sample of links,
// then runs ~55 checks grouped into categories. PageSpeed is added by a separate request
// (addPageSpeed) so no single request runs long on shared hosting.

final class Dom
{
    public DOMDocument $doc;
    public DOMXPath $x;

    public function __construct(string $html)
    {
        $this->doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $this->doc->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT | LIBXML_NONET);
        libxml_clear_errors();
        $this->x = new DOMXPath($this->doc);
    }

    public function all(string $xp): array
    {
        $r = $this->x->query($xp);
        return $r ? iterator_to_array($r) : [];
    }

    public function attr(string $xp, string $name): ?string
    {
        $n = $this->all($xp)[0] ?? null;
        return $n instanceof DOMElement && $n->hasAttribute($name) ? $n->getAttribute($name) : null;
    }

    public static function text(DOMNode $n): string
    {
        return trim(preg_replace('/\s+/u', ' ', $n->textContent));
    }

    /** Visible text with spaces between blocks (scripts, styles, code removed). */
    public function visibleText(): string
    {
        $root = $this->all('//main')[0] ?? $this->all('//body')[0] ?? null;
        if (!$root) return '';
        $clone = $root->cloneNode(true);
        $tmp = new DOMDocument();
        $tmp->appendChild($tmp->importNode($clone, true));
        $tx = new DOMXPath($tmp);
        foreach (iterator_to_array($tx->query('//script|//style|//noscript|//svg|//template|//iframe|//pre|//code')) as $n) $n->parentNode->removeChild($n);
        $parts = [];
        foreach ($tx->query('//text()') as $t) $parts[] = $t->nodeValue;
        return trim(preg_replace('/\s+/u', ' ', implode(' ', $parts)));
    }
}

final class Checks
{
    public array $list = [];
    public function add($c, $id, $title, $status, $impact, $detail, $fix = '', $value = null)
    {
        $this->list[] = ['category' => $c, 'id' => $id, 'title' => $title, 'status' => $status, 'impact' => $impact, 'detail' => $detail, 'fix' => $fix, 'value' => $value];
    }
    public function pass($c, $id, $t, $d, $v = null) { $this->add($c, $id, $t, 'pass', 'low', $d, '', $v); }
    public function warn($c, $id, $t, $i, $d, $f, $v = null) { $this->add($c, $id, $t, 'warn', $i, $d, $f, $v); }
    public function fail($c, $id, $t, $i, $d, $f, $v = null) { $this->add($c, $id, $t, 'fail', $i, $d, $f, $v); }
    public function info($c, $id, $t, $d, $v = null) { $this->add($c, $id, $t, 'info', 'low', $d, '', $v); }
}

final class Audit
{
    const CATEGORIES = [
        'technical' => ['label' => 'Technical & crawl', 'weight' => 22],
        'onpage' => ['label' => 'On-page & meta', 'weight' => 22],
        'content' => ['label' => 'Content quality', 'weight' => 16],
        'performance' => ['label' => 'Speed & Core Web Vitals', 'weight' => 18],
        'schema' => ['label' => 'Structured data', 'weight' => 8],
        'social' => ['label' => 'Social sharing', 'weight' => 5],
        'ai' => ['label' => 'AI search readiness', 'weight' => 9],
        'local' => ['label' => 'Local & Maps', 'weight' => 10],
        'a11y' => ['label' => 'Accessibility', 'weight' => 10],
    ];
    const POINTS = ['high' => 10, 'medium' => 5, 'low' => 2];

    public static function score(array &$audit): void
    {
        $by = array_fill_keys(array_keys(self::CATEGORIES), ['max' => 0, 'got' => 0]);
        $counts = ['pass' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0];
        foreach ($audit['checks'] as $c) {
            $counts[$c['status']]++;
            if ($c['status'] === 'info') continue;
            $pts = self::POINTS[$c['impact'] === 'low' && $c['status'] === 'pass' ? 'medium' : $c['impact']] ?? 5;
            $by[$c['category']]['max'] += $pts;
            $by[$c['category']]['got'] += $c['status'] === 'pass' ? $pts : ($c['status'] === 'warn' ? $pts * 0.5 : 0);
        }
        $cats = [];
        $total = 0;
        $w = 0;
        foreach (self::CATEGORIES as $k => $meta) {
            $s = $by[$k]['max'] ? (int) round($by[$k]['got'] / $by[$k]['max'] * 100) : null;
            $cats[$k] = $meta + ['score' => $s];
            if ($s !== null) {
                $total += $s * $meta['weight'];
                $w += $meta['weight'];
            }
        }
        $audit['score'] = $w ? (int) round($total / $w) : 0;
        $audit['grade'] = $audit['score'] >= 90 ? 'A' : ($audit['score'] >= 80 ? 'B' : ($audit['score'] >= 65 ? 'C' : ($audit['score'] >= 50 ? 'D' : 'E')));
        $audit['categories'] = $cats;
        $audit['counts'] = $counts;
    }

    public static function robotsAllows(string $txt, string $path): bool
    {
        $groups = [];
        $cur = null;
        foreach (preg_split('/\r?\n/', $txt) as $l) {
            $l = trim(preg_replace('/#.*/', '', $l));
            if (!preg_match('/^([a-z-]+)\s*:\s*(.*)$/i', $l, $m)) continue;
            $k = strtolower($m[1]);
            if ($k === 'user-agent') {
                if (!$cur || $groups[$cur]['rules']) {
                    $groups[] = ['agents' => [], 'rules' => []];
                    $cur = count($groups) - 1;
                }
                $groups[$cur]['agents'][] = strtolower($m[2]);
            } elseif (($k === 'allow' || $k === 'disallow') && $cur !== null) {
                $groups[$cur]['rules'][] = ['allow' => $k === 'allow', 'path' => $m[2]];
            }
        }
        $pick = null;
        foreach ($groups as $g) if (in_array('googlebot', $g['agents'])) $pick = $g;
        if (!$pick) foreach ($groups as $g) if (in_array('*', $g['agents'])) $pick = $g;
        if (!$pick) return true;
        $best = ['len' => -1, 'allow' => true];
        foreach ($pick['rules'] as $r) {
            if ($r['path'] === '') continue;
            $re = '~^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($r['path'], '~')) . '~';
            if (preg_match($re, $path) && strlen($r['path']) > $best['len']) $best = ['len' => strlen($r['path']), 'allow' => $r['allow']];
        }
        return $best['allow'];
    }

    public static function run(string $rawUrl, string $keyword = ''): array
    {
        $startUrl = Http::normalizeUrl($rawUrl);
        $page = Http::get($startUrl);
        if ($page['status'] >= 400) throw new UserError("The page returned HTTP {$page['status']}. Check the URL and try again.", 422);
        $ctype = $page['headers']['content-type'] ?? '';
        if (!preg_match('/html/i', $ctype) && !preg_match('/<html/i', substr($page['body'], 0, 2000))) {
            throw new UserError("That URL isn't an HTML page (content-type: " . ($ctype ?: 'unknown') . ').', 422);
        }
        $final = $page['finalUrl'];
        $fp = parse_url($final);
        $host = $fp['host'] . (isset($fp['port']) ? ':' . $fp['port'] : '');
        $origin = $fp['scheme'] . '://' . $host;
        $path = ($fp['path'] ?? '/') . (isset($fp['query']) ? '?' . $fp['query'] : '');
        $d = new Dom($page['body']);
        $C = new Checks();

        // Links (needed before the parallel batch).
        $links = [];
        foreach ($d->all('//a[@href]') as $a) $links[] = ['href' => $a->getAttribute('href'), 'text' => Dom::text($a) ?: trim($a->getAttribute('aria-label')), 'rel' => $a->getAttribute('rel'), 'blank' => strtolower($a->getAttribute('target')) === '_blank'];
        $internal = [];
        $external = [];
        foreach ($links as $l) {
            $abs = Http::resolve($l['href'], $final);
            if (!$abs) continue;
            $h = parse_url($abs, PHP_URL_HOST);
            if ($h === $fp['host']) $internal[] = $l + ['abs' => $abs];
            else $external[] = $l + ['abs' => $abs];
        }
        $sample = [];
        foreach ($internal as $l) {
            $u = preg_replace('/#.*/', '', $l['abs']);
            if ($u !== $final && !isset($sample[$u])) $sample[$u] = $u;
            if (count($sample) >= 12) break;
        }

        // One parallel batch for everything else.
        $batch = ['robots' => "$origin/robots.txt", 'llms' => "$origin/llms.txt", 'sm1' => "$origin/sitemap.xml", 'sm2' => "$origin/sitemap_index.xml"];
        if ($fp['scheme'] === 'https') $batch['http'] = "http://$host" . ($fp['path'] ?? '/');
        $i = 0;
        foreach ($sample as $u) $batch['link' . $i++] = ['url' => $u, 'readBody' => false];
        if (isset($batch['http'])) $batch['http'] = ['url' => $batch['http'], 'readBody' => false];
        $res = Http::many($batch, ['timeout' => 8]);
        if (isset($batch['http'])) $batch['http'] = $batch['http']['url'];

        // ── Technical
        if ($fp['scheme'] === 'https') $C->pass('technical', 'https', 'Served over HTTPS', 'The page uses a secure connection.');
        else $C->fail('technical', 'https', 'Not served over HTTPS', 'high', "Google prefers secure pages and browsers flag HTTP as 'Not secure'.", "Install a free SSL certificate (Let's Encrypt) and redirect all HTTP traffic to HTTPS.");

        if (isset($batch['http'])) {
            $hv = $res['http'];
            $loc = $hv['headers']['location'] ?? '';
            if ($hv && $hv['status'] >= 300 && $hv['status'] < 400 && str_starts_with((string) Http::resolve($loc, $batch['http']), 'https:')) $C->pass('technical', 'http-redirect', 'HTTP redirects to HTTPS', "http:// → $loc");
            elseif ($hv) $C->warn('technical', 'http-redirect', "HTTP version doesn't redirect to HTTPS", 'medium', 'Visitors and crawlers hitting http:// may see a duplicate, insecure copy.', 'Add a permanent (301) redirect from http:// to https:// at the server or host level.');
        }

        $rc = count($page['redirects']);
        if ($rc === 0) $C->pass('technical', 'redirects', 'No redirect chain', 'The URL loads directly.');
        elseif ($rc === 1) $C->info('technical', 'redirects', 'One redirect', "{$page['redirects'][0]['from']} → {$page['redirects'][0]['to']} ({$page['redirects'][0]['status']})", $page['redirects']);
        else $C->warn('technical', 'redirects', "Redirect chain of $rc hops", 'medium', 'Each hop slows the page and wastes crawl budget.', 'Link straight to the final URL and collapse redirects into one hop.', $page['redirects']);

        $ttfb = $page['ttfbMs'];
        if ($ttfb < 600) $C->pass('technical', 'ttfb', 'Fast server response', "Server answered in $ttfb ms.", $ttfb);
        elseif ($ttfb < 1500) $C->warn('technical', 'ttfb', 'Server response is a bit slow', 'medium', "Server answered in $ttfb ms (aim for under 600 ms).", 'Enable server caching or a CDN (Cloudflare free plan works), and check hosting resources.', $ttfb);
        else $C->fail('technical', 'ttfb', 'Slow server response', 'high', "Server answered in $ttfb ms.", 'Move to faster hosting or add a CDN with full-page caching.', $ttfb);

        $enc = $page['headers']['content-encoding'] ?? '';
        if ($enc) $C->pass('technical', 'compression', 'Compression enabled', "Using $enc.");
        else $C->warn('technical', 'compression', 'No text compression', 'medium', 'HTML is sent uncompressed, so pages take longer to download.', 'Turn on gzip or Brotli on the server (most hosts have a one-click option).');

        $htmlKb = (int) round($page['bytes'] / 1024);
        if ($htmlKb > 500) $C->warn('technical', 'html-size', 'Large HTML document', 'medium', "HTML is $htmlKb KB.", 'Move inline CSS/JS and large SVGs into cached files; remove unused markup.', $htmlKb);
        else $C->pass('technical', 'html-size', 'HTML size is fine', "HTML is $htmlKb KB.", $htmlKb);

        $robotsMeta = ($d->attr('//meta[@name="robots"]', 'content') ?? '') . ',' . ($d->attr('//meta[@name="googlebot"]', 'content') ?? '') . ',' . ($page['headers']['x-robots-tag'] ?? '');
        if (stripos($robotsMeta, 'noindex') !== false) $C->fail('technical', 'indexable', 'Page is set to noindex', 'high', 'Google is told NOT to show this page in search results.', "Remove 'noindex' from the robots meta tag / X-Robots-Tag header if this page should rank.");
        else $C->pass('technical', 'indexable', 'Page can be indexed', 'No noindex directive found.');

        $robotsTxt = '';
        $rr = $res['robots'];
        if ($rr && $rr['status'] === 200 && !preg_match('/<html/i', substr($rr['body'], 0, 500))) {
            $robotsTxt = $rr['body'];
            $C->pass('technical', 'robots-txt', 'robots.txt found', "$origin/robots.txt");
            if (!self::robotsAllows($robotsTxt, $path)) $C->fail('technical', 'robots-blocked', 'Blocked by robots.txt', 'high', 'robots.txt disallows crawling this URL.', "Edit robots.txt so this path isn't under a Disallow rule.");
        } else {
            $C->warn('technical', 'robots-txt', 'No robots.txt', 'low', 'Search engines expect /robots.txt to exist.', 'Add a robots.txt at the site root that allows crawling and lists your sitemap.');
        }

        preg_match_all('/^\s*sitemap:\s*(\S+)/im', $robotsTxt, $sm);
        $sitemapUrls = $sm[1];
        $found = null;
        $isSitemap = fn($r) => $r && $r['status'] === 200 && preg_match('/<(urlset|sitemapindex)/i', $r['body']);
        foreach (['sm1', 'sm2'] as $k) {
            if ($isSitemap($res[$k]) && (!$sitemapUrls || in_array($batch[$k], $sitemapUrls))) {
                $found = ['url' => $batch[$k], 'urls' => substr_count(strtolower($res[$k]['body']), '<loc>')];
                break;
            }
        }
        if (!$found && $sitemapUrls) {
            $more = Http::many(array_slice($sitemapUrls, 0, 2), ['timeout' => 8]);
            foreach ($more as $k => $r) if ($isSitemap($r)) {
                $found = ['url' => $sitemapUrls[$k], 'urls' => substr_count(strtolower($r['body']), '<loc>')];
                break;
            }
        }
        if ($found) {
            $C->pass('technical', 'sitemap', 'XML sitemap found', "{$found['url']} lists {$found['urls']} URLs.", $found);
            if (!$sitemapUrls) $C->warn('technical', 'sitemap-in-robots', 'Sitemap not referenced in robots.txt', 'low', 'Crawlers find sitemaps faster when robots.txt points to them.', "Add a line to robots.txt:  Sitemap: {$found['url']}");
        } else {
            $C->fail('technical', 'sitemap', 'No XML sitemap found', 'medium', 'A sitemap helps Google find and refresh all your pages.', 'Generate sitemap.xml (most CMSs have a plugin) and submit it in Google Search Console.');
        }

        $canonical = $d->attr('//link[@rel="canonical"]', 'href');
        if (!$canonical) $C->warn('technical', 'canonical', 'No canonical tag', 'medium', 'Without a canonical, duplicate URLs (with ?utm=, trailing slashes) can split ranking signals.', "Add <link rel=\"canonical\" href=\"$final\"> in the <head>.");
        else {
            $can = Http::resolve($canonical, $final);
            if (rtrim((string) $can, '/') === rtrim($final, '/')) $C->pass('technical', 'canonical', 'Self-referencing canonical', $can);
            else $C->warn('technical', 'canonical', 'Canonical points to a different URL', 'high', "Canonical is $can. Google may index that URL instead of this one.", "Make sure this is intentional; otherwise point the canonical to this page's own URL.", $can);
        }

        $lang = $d->attr('//html', 'lang');
        if ($lang) $C->pass('technical', 'lang', 'Language declared', "<html lang=\"$lang\">");
        else $C->warn('technical', 'lang', 'No language attribute', 'low', "The page doesn't declare its language.", 'Add lang to the html tag, e.g. <html lang="en"> or lang="ta" for Tamil.');

        $hreflangs = array_map(fn($e) => ['lang' => $e->getAttribute('hreflang'), 'href' => $e->getAttribute('href')], $d->all('//link[@rel="alternate"][@hreflang]'));
        if ($hreflangs) $C->info('technical', 'hreflang', count($hreflangs) . ' hreflang alternates', implode(', ', array_column($hreflangs, 'lang')), $hreflangs);

        $vp = $d->attr('//meta[@name="viewport"]', 'content');
        if ($vp !== null) $C->pass('technical', 'viewport', 'Mobile viewport set', $vp);
        else $C->fail('technical', 'viewport', 'No mobile viewport', 'high', 'Without a viewport tag the page renders like desktop on phones. Google indexes mobile-first.', '<meta name="viewport" content="width=device-width, initial-scale=1">');

        if (!empty($page['headers']['strict-transport-security'])) $C->pass('technical', 'hsts', 'HSTS header set', 'Browsers will always use HTTPS.');
        elseif ($fp['scheme'] === 'https') $C->info('technical', 'hsts', 'No HSTS header', 'Optional hardening: add Strict-Transport-Security.');

        $mixed = count($d->all('//img[starts-with(@src,"http:")]|//script[starts-with(@src,"http:")]|//link[@rel="stylesheet"][starts-with(@href,"http:")]|//iframe[starts-with(@src,"http:")]'));
        if ($fp['scheme'] === 'https' && $mixed) $C->fail('technical', 'mixed', 'Mixed content', 'medium', "$mixed resources load over insecure http://.", 'Change those resource URLs to https://.');

        // ── On-page
        $titles = $d->all('//head/title');
        $title = $titles ? Dom::text($titles[0]) : '';
        $tl = mb_strlen($title);
        if ($title === '') $C->fail('onpage', 'title', 'Missing title tag', 'high', 'The title is the blue headline in Google results.', 'Add a unique <title> of 30–60 characters with your main keyword near the start.');
        elseif ($tl < 30) $C->warn('onpage', 'title', 'Title is short', 'medium', "\"$title\" ($tl chars).", 'Expand to 30–60 characters: main keyword + benefit + brand.', $title);
        elseif ($tl > 60) $C->warn('onpage', 'title', 'Title may be cut off', 'medium', "\"$title\" ($tl chars). Google shows about 60.", 'Shorten to under 60 characters, keeping the keyword first.', $title);
        else $C->pass('onpage', 'title', 'Title length is good', "\"$title\" ($tl chars).", $title);
        if (count($titles) > 1) $C->warn('onpage', 'title-dup', 'Multiple title tags', 'medium', 'Found ' . count($titles) . ' <title> tags.', 'Keep only one <title>.');

        $desc = trim((string) $d->attr('//meta[@name="description"]', 'content'));
        $dl = mb_strlen($desc);
        if ($desc === '') $C->fail('onpage', 'description', 'Missing meta description', 'high', 'Google will pick random text for your snippet, which hurts click-through rate.', 'Write a 120–160 character description that sells the click and includes the keyword.');
        elseif ($dl < 70) $C->warn('onpage', 'description', 'Meta description is short', 'medium', "\"$desc\" ($dl chars).", 'Aim for 120–160 characters with a clear benefit and call to action.', $desc);
        elseif ($dl > 160) $C->warn('onpage', 'description', 'Meta description may be truncated', 'low', "$dl characters (Google shows about 155–160).", 'Trim to 160 characters, front-load the key message.', $desc);
        else $C->pass('onpage', 'description', 'Meta description length is good', "\"$desc\" ($dl chars).", $desc);

        $h1s = array_map([Dom::class, 'text'], $d->all('//h1'));
        if (!$h1s) $C->fail('onpage', 'h1', 'No H1 heading', 'high', 'The H1 tells Google and visitors what the page is about.', 'Add one clear H1 with the main keyword.');
        elseif (count($h1s) > 1) $C->warn('onpage', 'h1', count($h1s) . ' H1 headings', 'low', implode(' | ', array_slice($h1s, 0, 4)), 'Use one H1 and turn the rest into H2s.', $h1s);
        else $C->pass('onpage', 'h1', 'One H1 heading', "\"{$h1s[0]}\"", $h1s);

        $headings = array_map(fn($e) => ['level' => (int) substr($e->nodeName, 1), 'text' => mb_substr(Dom::text($e), 0, 120)], $d->all('//h1|//h2|//h3|//h4|//h5|//h6'));
        $skipped = 0;
        foreach ($headings as $i => $h) if ($i && $h['level'] > $headings[$i - 1]['level'] + 1) $skipped++;
        $h2 = count(array_filter($headings, fn($h) => $h['level'] === 2));
        if ($h2 === 0) $C->warn('onpage', 'h2', 'No H2 subheadings', 'medium', 'Subheadings help scanning and let Google understand sections.', 'Break content into sections with descriptive H2s.');
        elseif ($skipped) $C->warn('onpage', 'heading-order', 'Heading levels skip', 'low', "$skipped jumps (e.g. H2 → H4).", 'Keep heading levels in order for accessibility.');
        else $C->pass('onpage', 'heading-order', 'Heading structure is logical', count($headings) . " headings, $h2 H2s.");

        $imgs = $d->all('//img');
        $noAlt = count(array_filter($imgs, fn($e) => !$e->hasAttribute('alt')));
        if (!$imgs) $C->info('onpage', 'img-alt', 'No images', 'The page has no <img> elements.');
        elseif ($noAlt === 0) $C->pass('onpage', 'img-alt', 'All images have alt text', count($imgs) . ' images checked.');
        else $C->warn('onpage', 'img-alt', 'Images missing alt text', $noAlt / count($imgs) > 0.3 ? 'medium' : 'low', "$noAlt of " . count($imgs) . ' images have no alt attribute.', 'Describe each meaningful image in alt text (use alt="" for decorative ones).', $noAlt);
        $noDims = count(array_filter($imgs, fn($e) => !$e->getAttribute('width') || !$e->getAttribute('height')));
        if ($imgs && $noDims) $C->warn('performance', 'img-dims', 'Images without width/height', 'low', "$noDims images can cause layout shift (CLS).", 'Set width and height attributes (or CSS aspect-ratio) on images.');
        $lazy = count(array_filter($imgs, fn($e) => $e->getAttribute('loading') === 'lazy'));
        if (count($imgs) > 4 && !$lazy) $C->warn('performance', 'lazy', 'No lazy-loaded images', 'low', count($imgs) . ' images all load immediately.', 'Add loading="lazy" to below-the-fold images.');
        $legacy = count(array_filter($imgs, fn($e) => preg_match('/\.(png|jpe?g|gif)(\?|$)/i', $e->getAttribute('src'))));
        if ($legacy > 3) $C->warn('performance', 'img-format', 'Images not in modern formats', 'low', "$legacy JPG/PNG/GIF images.", 'Serve WebP or AVIF versions for smaller files.');

        if (count($internal) >= 3) $C->pass('onpage', 'internal-links', 'Internal links present', count($internal) . ' internal, ' . count($external) . ' external links.');
        else $C->warn('onpage', 'internal-links', 'Few internal links', 'medium', 'Only ' . count($internal) . ' internal links.', 'Link to related pages so visitors and Google can discover them.');
        $vague = count(array_filter($links, fn($l) => preg_match('/^(click here|here|read more|more|learn more|link)$/i', $l['text'])));
        if ($vague) $C->warn('onpage', 'anchor-text', 'Vague link text', 'low', "$vague links say things like \"click here\".", 'Use descriptive anchor text that says where the link goes.');

        $urlPath = rawurldecode($fp['path'] ?? '/');
        if (mb_strlen($urlPath) > 100 || preg_match('/[A-Z_]/', $urlPath) || preg_match('/\.(php|aspx?)\?/', $final)) $C->warn('onpage', 'url', 'URL could be cleaner', 'low', $urlPath, 'Use short, lowercase, hyphenated URLs with the keyword.');
        else $C->pass('onpage', 'url', 'Clean URL', $urlPath);

        $fav = $d->attr('//link[contains(concat(" ",@rel," ")," icon ")]', 'href') ?? $d->attr('//link[@rel="shortcut icon"]', 'href');
        if ($fav) $C->pass('onpage', 'favicon', 'Favicon set', 'Shows next to your result on mobile Google.');
        else $C->warn('onpage', 'favicon', 'No favicon', 'low', 'Google shows a favicon beside mobile results.', 'Add <link rel="icon" href="/favicon.ico">.');

        // ── Content
        $mainText = $d->visibleText();
        $wc = count(Text::words($mainText));
        if ($wc < 300) $C->warn('content', 'word-count', 'Thin content', $wc < 150 ? 'high' : 'medium', "About $wc words of visible text.", "Add useful detail: what you offer, who it's for, pricing, FAQs, proof. 500+ words is a good target for key pages.", $wc);
        else $C->pass('content', 'word-count', 'Enough content', "About $wc words.", $wc);
        $ratio = $page['bytes'] ? (int) round(strlen($mainText) / $page['bytes'] * 100) : 0;
        if ($ratio < 10) $C->warn('content', 'text-ratio', 'Low text-to-code ratio', 'low', "$ratio% of the HTML is visible text.", 'Trim heavy markup and inline scripts.', $ratio);
        else $C->pass('content', 'text-ratio', 'Healthy text-to-code ratio', "$ratio% visible text.", $ratio);
        $ease = Text::readingEase($mainText);
        if ($ease === null) $C->info('content', 'readability', 'Readability not scored', 'Not enough English text to score (Tamil and mixed-language pages are skipped).');
        elseif ($ease >= 50) $C->pass('content', 'readability', 'Easy to read', "Flesch reading ease $ease/100.", $ease);
        else $C->warn('content', 'readability', 'Hard to read', 'low', "Flesch reading ease $ease/100.", 'Use shorter sentences and simpler words.', $ease);

        $terms = Text::topTerms($mainText);
        if ($keyword !== '') {
            $kw = mb_strtolower($keyword);
            $inT = str_contains(mb_strtolower($title), $kw);
            $inD = str_contains(mb_strtolower($desc), $kw);
            $inH = (bool) array_filter($h1s, fn($h) => str_contains(mb_strtolower($h), $kw));
            $cnt = substr_count(mb_strtolower($mainText), $kw);
            $where = ['title' => $inT, 'description' => $inD, 'h1' => $inH, 'bodyMentions' => $cnt];
            if ($inT && $inD && $inH && $cnt >= 2) $C->pass('content', 'focus-keyword', "\"$keyword\" is well placed", "In title, description and H1; $cnt body mentions.", $where);
            else $C->warn('content', 'focus-keyword', "\"$keyword\" needs better placement", 'high', 'Title: ' . ($inT ? 'yes' : 'no') . ' · Description: ' . ($inD ? 'yes' : 'no') . ' · H1: ' . ($inH ? 'yes' : 'no') . " · Body mentions: $cnt", 'Put the focus keyword in the title, meta description, H1 and naturally 2–4 times in the copy.', $where);
        }
        $paras = count($d->all('//p'));
        if ($wc > 300 && $paras < 3) $C->warn('content', 'structure', "Text isn't broken into paragraphs", 'low', "$paras paragraphs.", 'Use short paragraphs and bullet lists.');
        $contact = preg_match('/(\+?\d[\d\s-]{8,}\d)|(@[a-z0-9-]+\.[a-z]{2,})|contact/i', $mainText) || $d->all('//a[starts-with(@href,"tel:") or starts-with(@href,"mailto:")]');
        if ($contact) $C->pass('content', 'contact', 'Contact details visible', 'Phone, email or contact link found.');
        else $C->warn('content', 'contact', 'No contact details found', 'medium', 'Trust signals matter for rankings and conversions.', 'Show a phone number, email or contact page link.');

        // ── Performance (static signals)
        $blocking = count(array_filter($d->all('//head/script[@src]'), fn($e) => !$e->hasAttribute('async') && !$e->hasAttribute('defer') && $e->getAttribute('type') !== 'module'));
        if ($blocking) $C->warn('performance', 'render-blocking', 'Render-blocking scripts', 'medium', "$blocking scripts in <head> without async/defer.", 'Add defer (or async) to scripts, or move them to the end of <body>.');
        else $C->pass('performance', 'render-blocking', 'No render-blocking scripts', 'Head scripts are async/deferred.');
        $css = count($d->all('//link[@rel="stylesheet"]'));
        if ($css > 5) $C->warn('performance', 'css-files', 'Many CSS files', 'low', "$css stylesheets.", 'Combine CSS files and inline critical CSS.');
        $scripts = $d->all('//script[@src]');
        if (count($scripts) > 15) $C->warn('performance', 'scripts', 'Many script files', 'low', count($scripts) . ' external scripts.', 'Remove unused plugins and trackers.');
        $third = Text::uniq(array_filter(array_map(fn($e) => parse_url((string) Http::resolve($e->getAttribute('src'), $final), PHP_URL_HOST), $scripts), fn($h) => $h && $h !== $fp['host']));
        if ($third) $C->info('performance', 'third-party', count($third) . ' third-party script hosts', implode(', ', $third), $third);
        if (empty($page['headers']['cache-control'])) $C->info('performance', 'cache', 'No Cache-Control on HTML', 'Consider short HTML caching at a CDN.');

        // ── Structured data
        $ld = [];
        $ldErr = 0;
        foreach ($d->all('//script[@type="application/ld+json"]') as $s) {
            $j = json_decode($s->textContent, true);
            if ($j === null) $ldErr++;
            else $ld[] = $j;
        }
        $types = [];
        $walk = function ($o) use (&$walk, &$types) {
            if (!is_array($o)) return;
            if (isset($o['@type'])) foreach ((array) $o['@type'] as $t) $types[(string) $t] = 1;
            foreach ($o as $v) $walk($v);
        };
        $walk($ld);
        foreach ($d->all('//*[@itemscope][@itemtype]') as $e) $types[basename($e->getAttribute('itemtype'))] = 1;
        $types = array_keys($types);
        if ($ldErr) $C->fail('schema', 'ld-parse', 'Broken JSON-LD', 'high', "$ldErr JSON-LD block(s) have invalid JSON and are ignored by Google.", "Validate with Google's Rich Results Test and fix the syntax.");
        if (!$types) $C->fail('schema', 'schema', 'No structured data', 'medium', 'Schema markup unlocks rich results (stars, FAQs, prices) and helps AI search understand you.', 'Add JSON-LD for Organization/LocalBusiness plus the page type (Product, Article, Service, FAQPage).');
        else $C->pass('schema', 'schema', 'Structured data found', implode(', ', $types), $types);
        $hasOrg = (bool) array_filter($types, fn($t) => preg_match('/Organization|LocalBusiness|Person|Store|Restaurant|Corporation/i', $t));
        if (!$hasOrg) $C->warn('schema', 'org', 'No Organization / LocalBusiness schema', 'medium', 'Google uses this for your knowledge panel, logo and contact info.', 'Add Organization (or LocalBusiness with address, phone, opening hours) JSON-LD.');
        $depth = count(array_filter(explode('/', $fp['path'] ?? '/')));
        if (!in_array('BreadcrumbList', $types) && $depth > 0) $C->warn('schema', 'breadcrumb', 'No breadcrumb schema', 'low', 'Breadcrumbs replace the URL in Google results.', 'Add BreadcrumbList JSON-LD.');
        if (!in_array('WebSite', $types) && ($fp['path'] ?? '/') === '/') $C->warn('schema', 'website', 'No WebSite schema on home page', 'low', 'Helps Google show your site name correctly.', 'Add WebSite JSON-LD with name and url.');

        // ── Local & Maps (website side; the Maps listing itself is checked by Local::maps)
        Local::siteChecks($C, $d, $ld, $links, $mainText);

        // ── Social
        $og = fn($p) => $d->attr("//meta[@property=\"og:$p\"]", 'content');
        $missing = array_values(array_filter(['title', 'description', 'image', 'url'], fn($p) => !$og($p)));
        if (!$missing) $C->pass('social', 'og', 'Open Graph tags complete', 'Links look good when shared on WhatsApp, Facebook and LinkedIn.');
        else $C->warn('social', 'og', 'Open Graph tags missing', in_array('image', $missing) ? 'medium' : 'low', 'Missing og:' . implode(', og:', $missing) . '.', 'Add og:title, og:description, og:image (1200×630) and og:url.', $missing);
        $tw = $d->attr('//meta[@name="twitter:card"]', 'content');
        if ($tw) $C->pass('social', 'twitter', 'Twitter/X card set', $tw);
        else $C->warn('social', 'twitter', 'No Twitter/X card', 'low', 'Shares on X will show a plain link.', '<meta name="twitter:card" content="summary_large_image">');

        // ── Accessibility, entities, tech stack, link security (lib/Inspect.php)
        Inspect::a11y($C, $d);
        $entities = Inspect::entities($C, $d, $ld, $types, $headings, $internal, $mainText, $title, $og('site_name'));
        $tech = Inspect::tech($page['body'], $page['headers']);
        Inspect::techChecks($C, $tech);
        $linkList = Inspect::linkList($internal, $external, $links, $final);
        Inspect::linkSecurity($C, $linkList);
        $imageList = Inspect::imageList($d, $final);
        $inlineCss = implode("\n", array_map(fn($e) => $e->textContent, $d->all('//style'))) . "\n" . implode(";", array_map(fn($e) => $e->getAttribute('style'), $d->all('//*[@style]')));
        $motion = Inspect::motion($inlineCss);
        if (preg_match('/\b(animate__|aos-|data-aos|wow\b|gsap)/i', $page['body'])) $motion['anim'] = true;

        // ── AI search readiness
        $lr = $res['llms'];
        if ($lr && $lr['status'] === 200 && !preg_match('/<html/i', substr($lr['body'], 0, 300))) $C->pass('ai', 'llms-txt', 'llms.txt present', 'AI assistants get a clean summary of your site.');
        else $C->warn('ai', 'llms-txt', 'No llms.txt', 'low', 'llms.txt is an emerging standard that gives ChatGPT, Claude and Perplexity a plain-text map of your site.', 'Add /llms.txt with a short description and links to your key pages.');
        $blocked = array_values(array_filter(['GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'CCBot'], fn($b) => preg_match("/user-agent:\s*$b\s*[\r\n]+(?:[^\r\n]*[\r\n]+)*?\s*disallow:\s*\/\s*$/im", $robotsTxt)));
        if ($blocked) $C->warn('ai', 'ai-bots', 'AI crawlers blocked', 'medium', 'robots.txt blocks ' . implode(', ', $blocked) . '.', 'If you want to appear in AI answers, allow these crawlers.', $blocked);
        else $C->pass('ai', 'ai-bots', 'AI crawlers allowed', 'No AI bots are blocked in robots.txt.');
        $htext = implode(' ', array_column($headings, 'text'));
        if (in_array('FAQPage', $types) || preg_match('/faq|frequently asked/i', $htext)) $C->pass('ai', 'faq', 'Has FAQ content', 'Question-and-answer content is often quoted by AI answers.');
        else $C->warn('ai', 'faq', 'No FAQ section', 'medium', 'AI search engines love concise Q&A they can quote.', 'Add an FAQ section answering real customer questions, with FAQPage schema.');
        $qh = count(array_filter($headings, fn($h) => preg_match('/\?$|^(how|what|why|when|where|which|who|can|is|does)\b/i', $h['text'])));
        if ($qh) $C->pass('ai', 'question-headings', 'Question-style headings', "$qh headings phrased as questions.");
        else $C->warn('ai', 'question-headings', 'No question-style headings', 'low', 'Headings that match how people ask help AI and voice search.', 'Rephrase some H2s as questions customers ask.');
        $author = $d->all('//meta[@name="author"]') || array_filter($types, fn($t) => preg_match('/Person|author/i', $t)) || preg_match('/\b(about us|our team|founder)\b/i', $mainText);
        if ($author) $C->pass('ai', 'eeat', 'Authorship / about signals', "Who's behind the site is visible (E-E-A-T).");
        else $C->warn('ai', 'eeat', 'Weak authorship signals', 'medium', 'Google and AI engines weigh Experience, Expertise, Authority and Trust.', 'Show who you are: an About section, author name, credentials, reviews.');
        if (preg_match('/\b(19|20)\d{2}\b/', $mainText) || $d->all('//time[@datetime]')) $C->pass('ai', 'freshness', 'Dates / freshness signals', 'Content shows dates.');
        else $C->info('ai', 'freshness', 'No freshness signals', "Consider showing 'Last updated' dates on articles.");

        // ── Link sample
        $broken = [];
        $i = 0;
        foreach ($sample as $u) {
            $r = $res['link' . $i++] ?? null;
            if (!$r || $r['status'] >= 400 || $r['status'] === 0) $broken[] = ['url' => $u, 'status' => $r['status'] ?? 0];
        }
        if (!$sample) $C->info('technical', 'broken-links', 'No internal links to check', '');
        elseif ($broken) $C->fail('technical', 'broken-links', 'Broken internal links', 'high', count($broken) . ' of ' . count($sample) . ' sampled links failed.', 'Fix or remove these links, or redirect the old URLs.', $broken);
        else $C->pass('technical', 'broken-links', 'Sampled links work', count($sample) . ' internal links checked.');

        $favAbs = $fav ? Http::resolve($fav, $final) : "$origin/favicon.ico";
        $audit = [
            'url' => $startUrl,
            'finalUrl' => $final,
            'fetchedAt' => gmdate('c'),
            'checks' => $C->list,
            'page' => [
                'title' => $title,
                'siteName' => $og('site_name'),
                'description' => $desc,
                'h1' => $h1s,
                'headings' => array_slice($headings, 0, 60),
                'lang' => $lang,
                'canonical' => $canonical,
                'wordCount' => $wc,
                'images' => count($imgs),
                'internalLinks' => count($internal),
                'externalLinks' => count($external),
                'schemaTypes' => $types,
                'og' => ['title' => $og('title'), 'description' => $og('description'), 'image' => $og('image'), 'type' => $og('type')],
                'twitter' => ['card' => $tw, 'title' => $d->attr('//meta[@name="twitter:title"]', 'content'), 'description' => $d->attr('//meta[@name="twitter:description"]', 'content'), 'image' => $d->attr('//meta[@name="twitter:image"]', 'content') ?? $d->attr('//meta[@property="twitter:image"]', 'content')],
                'entities' => $entities,
                'tech' => $tech,
                'links' => $linkList,
                'imageList' => $imageList,
                'resources' => Inspect::resources($d, $final, $imageList),
                'motion' => $motion,
                'favicon' => $favAbs,
                'host' => $host,
                'breadcrumb' => implode(' › ', array_merge([$host], array_values(array_filter(explode('/', $fp['path'] ?? '/'))))),
                'topTerms' => $terms,
                'textSample' => mb_substr($mainText, 0, 6000),
                'ttfbMs' => $ttfb,
                'htmlKb' => $htmlKb,
            ],
            'pagespeed' => ['mobile' => null, 'desktop' => null],
            'keyword' => $keyword !== '' ? $keyword : null,
        ];
        self::score($audit);
        return $audit;
    }

    /** Adds PageSpeed and page-weight results (run separately) to an audit and re-scores it. */
    public static function addPageSpeed(array $audit, ?array $m, ?array $dsk, ?array $weight = null): array
    {
        $late = ['ps-mobile', 'cwv', 'lcp-lab', 'cls-lab', 'a11y', 'a11y-contrast', 'a11y-lighthouse', 'a11y-motion', 'page-weight', 'img-heavy', 'broken-resources'];
        $audit['checks'] = array_values(array_filter($audit['checks'], fn($c) => !in_array($c['id'], $late)));
        $audit['pagespeed'] = ['mobile' => $m, 'desktop' => $dsk];
        $audit['weight'] = $weight;
        $C = new Checks();
        Inspect::weightChecks($C, $audit, $weight);
        Inspect::a11yLighthouse($C, $m);
        if ($m && !empty($m['ok'])) {
            $perf = $m['scores']['performance'] ?? 0;
            if ($perf >= 90) $C->pass('performance', 'ps-mobile', 'Mobile performance score', "$perf/100 (Lighthouse).", $perf);
            elseif ($perf >= 50) $C->warn('performance', 'ps-mobile', 'Mobile performance needs work', 'high', "$perf/100 on Lighthouse mobile.", 'See the speed opportunities below; images, JS and fonts are the usual culprits.', $perf);
            else $C->fail('performance', 'ps-mobile', 'Poor mobile performance', 'high', "$perf/100 on Lighthouse mobile.", 'Fix the top speed opportunities below first.', $perf);
            $f = $m['field'];
            if (!empty($f['overall'])) {
                $st = $f['overall'] === 'fast' ? 'pass' : ($f['overall'] === 'average' ? 'warn' : 'fail');
                $lcp = $f['lcp'] ? round($f['lcp']['value'] / 1000, 1) . 's' : 'n/a';
                $inp = $f['inp'] ? $f['inp']['value'] . 'ms' : 'n/a';
                $cls = $f['cls'] ? number_format($f['cls']['value'] / 100, 2) : 'n/a';
                $C->add('performance', 'cwv', 'Core Web Vitals (real users)', $st, 'high', "Real Chrome users: {$f['overall']}. LCP $lcp, INP $inp, CLS $cls.", $st === 'pass' ? '' : 'Target LCP < 2.5s, INP < 200ms, CLS < 0.1.', $f);
            } else {
                $C->info('performance', 'cwv', 'No real-user Core Web Vitals yet', 'Chrome UX Report has no field data for this URL (common for smaller sites). Lab data is used instead.');
                $lcp = $m['lab']['lcp']['value'] ?? null;
                if ($lcp !== null) {
                    $st = $lcp <= 2500 ? 'pass' : ($lcp <= 4000 ? 'warn' : 'fail');
                    $C->add('performance', 'lcp-lab', 'Largest Contentful Paint (lab)', $st, 'high', round($lcp / 1000, 1) . 's on simulated mobile.', $st === 'pass' ? '' : 'Optimise the hero image (WebP, preload, correct size) and reduce render-blocking resources.', $lcp);
                }
                $cls = $m['lab']['cls']['value'] ?? null;
                if ($cls !== null) {
                    $st = $cls <= 0.1 ? 'pass' : ($cls <= 0.25 ? 'warn' : 'fail');
                    $C->add('performance', 'cls-lab', 'Layout shift (lab CLS)', $st, 'medium', 'CLS ' . number_format($cls, 3) . '.', $st === 'pass' ? '' : 'Reserve space for images, ads and embeds; avoid inserting content above existing content.', $cls);
                }
            }
        } elseif ($m) {
            $C->info('performance', 'ps-mobile', 'PageSpeed data unavailable', $m['error'] ?? 'Skipped.');
        }
        $audit['checks'] = array_merge($audit['checks'], $C->list);
        self::score($audit);
        return $audit;
    }
}

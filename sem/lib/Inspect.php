<?php
// Extra inspections added to SEO Doctor: accessibility, entities, tech stack, link security,
// image and link inventories, and page weight (resource sizes, fetched in a separate request).

final class Inspect
{
    const ROLES = ['alert', 'alertdialog', 'application', 'article', 'banner', 'blockquote', 'button', 'caption', 'cell', 'checkbox', 'code', 'columnheader', 'combobox', 'complementary', 'contentinfo', 'definition', 'deletion', 'dialog', 'directory', 'document', 'emphasis', 'feed', 'figure', 'form', 'generic', 'grid', 'gridcell', 'group', 'heading', 'img', 'image', 'insertion', 'link', 'list', 'listbox', 'listitem', 'log', 'main', 'marquee', 'math', 'menu', 'menubar', 'menuitem', 'menuitemcheckbox', 'menuitemradio', 'meter', 'navigation', 'none', 'note', 'option', 'paragraph', 'presentation', 'progressbar', 'radio', 'radiogroup', 'region', 'row', 'rowgroup', 'rowheader', 'scrollbar', 'search', 'searchbox', 'separator', 'slider', 'spinbutton', 'status', 'strong', 'subscript', 'superscript', 'switch', 'tab', 'table', 'tablist', 'tabpanel', 'term', 'textbox', 'time', 'timer', 'toolbar', 'tooltip', 'tree', 'treegrid', 'treeitem', 'doc-abstract', 'doc-chapter', 'doc-footnote', 'doc-noteref', 'doc-toc'];
    const SHORTENERS = '/^(bit\.ly|tinyurl\.com|t\.co|goo\.gl|ow\.ly|is\.gd|buff\.ly|cutt\.ly|rb\.gy|shorturl\.at|tiny\.cc)$/i';

    /** Short description of an element for issue lists, e.g. `button.menu-toggle` or `input#email`. */
    private static function label(DOMElement $e): string
    {
        $s = $e->nodeName;
        if ($e->getAttribute('id')) $s .= '#' . $e->getAttribute('id');
        elseif ($e->getAttribute('class')) $s .= '.' . implode('.', array_slice(preg_split('/\s+/', trim($e->getAttribute('class'))), 0, 2));
        if ($e->nodeName === 'input') $s .= '[type=' . ($e->getAttribute('type') ?: 'text') . ']';
        if ($e->getAttribute('name')) $s .= ' name="' . mb_substr($e->getAttribute('name'), 0, 30) . '"';
        if ($e->nodeName === 'a' && $e->getAttribute('href')) $s .= ' → ' . mb_substr($e->getAttribute('href'), 0, 80);
        return $s;
    }

    private static function items(array $els, int $max = 12): array
    {
        return array_map(fn($e) => ['text' => self::label($e)], array_slice($els, 0, $max));
    }

    /** Accessible name from text, aria-label, aria-labelledby, title, or alt of an image inside. */
    private static function hasName(Dom $d, DOMElement $e): bool
    {
        if (trim($e->getAttribute('aria-label')) !== '' || trim($e->getAttribute('title')) !== '') return true;
        if ($ids = trim($e->getAttribute('aria-labelledby'))) {
            foreach (preg_split('/\s+/', $ids) as $id) if ($d->all('//*[@id="' . str_replace('"', '', $id) . '"]')) return true;
        }
        if (Dom::text($e) !== '') return true;
        foreach ($d->x->query('.//img[@alt!=""]|.//svg[title]|.//*[@aria-label!=""]', $e) as $_) return true;
        if ($e->nodeName === 'input') return trim($e->getAttribute('value')) !== '' || $e->getAttribute('alt') !== '';
        return false;
    }

    /** Signals for the reduced-motion check, from any CSS text. */
    public static function motion(string $css): array
    {
        return [
            'anim' => (bool) preg_match('/@keyframes|animation\s*:|animation-name\s*:|transition\s*:[^;}]*(transform|opacity|all)/i', $css),
            'reduced' => stripos($css, 'prefers-reduced-motion') !== false,
        ];
    }

    /* ═════════ Accessibility ═════════ */
    public static function a11y(Checks $C, Dom $d): void
    {
        // Form fields need a label.
        $fields = array_filter($d->all('//input|//select|//textarea'), fn($e) => !in_array(strtolower($e->getAttribute('type')), ['hidden', 'submit', 'button', 'image', 'reset'], true));
        $noLabel = [];
        $placeholderOnly = 0;
        foreach ($fields as $e) {
            $id = $e->getAttribute('id');
            $ok = trim($e->getAttribute('aria-label')) !== '' || trim($e->getAttribute('aria-labelledby')) !== '' || trim($e->getAttribute('title')) !== ''
                || ($id !== '' && $d->all('//label[@for="' . str_replace('"', '', $id) . '"]'))
                || $d->x->query('ancestor::label', $e)->length > 0;
            if (!$ok) {
                $noLabel[] = $e;
                if (trim($e->getAttribute('placeholder')) !== '') $placeholderOnly++;
            }
        }
        if (!$fields) $C->info('a11y', 'a11y-forms', 'No form fields', 'Nothing to label on this page.');
        elseif ($noLabel) $C->fail('a11y', 'a11y-forms', 'Form fields without labels', 'high', count($noLabel) . ' of ' . count($fields) . ' fields have no label' . ($placeholderOnly ? " ($placeholderOnly rely on placeholder text only, which disappears while typing)" : '') . '. Screen readers just say "edit text".', 'Give every field a visible <label for="id">, or at least an aria-label.', self::items($noLabel));
        else $C->pass('a11y', 'a11y-forms', 'Form fields are labelled', count($fields) . ' fields checked.');

        // Buttons need a name.
        $btns = $d->all('//button|//*[@role="button"]|//input[@type="submit" or @type="button" or @type="reset" or @type="image"]');
        $bad = array_values(array_filter($btns, fn($e) => !self::hasName($d, $e)));
        if (!$btns) $C->info('a11y', 'a11y-buttons', 'No buttons', 'The page has no buttons.');
        elseif ($bad) $C->fail('a11y', 'a11y-buttons', 'Buttons without a name', count($bad) > 3 ? 'high' : 'medium', count($bad) . ' of ' . count($btns) . ' buttons have no text or aria-label (icon-only buttons are the usual cause).', 'Add visible text or aria-label="What it does" to each icon button (menu, close, search, slider arrows).', self::items($bad));
        else $C->pass('a11y', 'a11y-buttons', 'Buttons have names', count($btns) . ' buttons checked.');

        // Links need a name.
        $links = $d->all('//a[@href]');
        $bad = array_values(array_filter($links, fn($e) => !self::hasName($d, $e)));
        if ($bad) $C->warn('a11y', 'a11y-links', 'Links without text', 'medium', count($bad) . ' links are empty or image-only without alt text (often social icons).', 'Add aria-label to icon links, e.g. aria-label="Instagram", or alt text on the image inside.', self::items($bad));
        elseif ($links) $C->pass('a11y', 'a11y-links', 'Links have readable text', count($links) . ' links checked.');

        // Zoom must not be blocked.
        $vp = strtolower((string) $d->attr('//meta[@name="viewport"]', 'content'));
        $max = preg_match('/maximum-scale\s*=\s*([\d.]+)/', $vp, $m) ? (float) $m[1] : null;
        if (preg_match('/user-scalable\s*=\s*(no|0)/', $vp) || ($max !== null && $max < 2)) $C->fail('a11y', 'a11y-zoom', 'Pinch-zoom is blocked', 'high', "The viewport tag ($vp) stops people with low vision from zooming in on phones.", 'Remove user-scalable=no and maximum-scale from the viewport tag: <meta name="viewport" content="width=device-width, initial-scale=1">');
        elseif ($vp !== '') $C->pass('a11y', 'a11y-zoom', 'Zoom is allowed', 'Visitors can pinch-zoom on mobile.');

        // Skip link.
        $first = array_slice($links, 0, 6);
        $skip = array_filter($first, fn($e) => str_starts_with($e->getAttribute('href'), '#') && preg_match('/skip|main content|content|உள்ளடக்க/iu', Dom::text($e) . ' ' . $e->getAttribute('aria-label')));
        $nav = count($d->all('//nav|//*[@role="navigation"]|//header//a'));
        if ($skip) $C->pass('a11y', 'a11y-skip', 'Skip-to-content link', 'Keyboard users can jump past the menu.');
        elseif ($nav) $C->warn('a11y', 'a11y-skip', 'No "skip to content" link', 'low', 'Keyboard and screen-reader users must tab through the whole menu on every page.', 'Add <a class="skip" href="#main">Skip to content</a> as the first link in <body>, shown on focus, and put id="main" on <main>.');

        // Landmarks / semantic HTML.
        $main = (bool) $d->all('//main|//*[@role="main"]');
        $have = array_filter(['main' => $main, 'nav' => (bool) $d->all('//nav|//*[@role="navigation"]'), 'header' => (bool) $d->all('//header|//*[@role="banner"]'), 'footer' => (bool) $d->all('//footer|//*[@role="contentinfo"]')]);
        $miss = array_diff(['main', 'nav', 'header', 'footer'], array_keys($have));
        if (!$miss) $C->pass('a11y', 'a11y-landmarks', 'Semantic page regions', 'Uses <header>, <nav>, <main> and <footer>.');
        else $C->warn('a11y', 'a11y-landmarks', 'Missing page regions', $main ? 'low' : 'medium', 'No <' . implode('>, <', $miss) . '> found. Screen readers use these to jump around the page.', 'Wrap the layout in semantic tags: <header>, <nav>, <main>, <footer> instead of plain <div>s.', array_values($miss));

        // ARIA validity.
        $aria = [];
        foreach ($d->all('//*[@role]') as $e) {
            foreach (preg_split('/\s+/', strtolower(trim($e->getAttribute('role')))) as $r) if ($r !== '' && !in_array($r, self::ROLES, true)) $aria[] = ['text' => self::label($e) . " has unknown role=\"$r\""];
        }
        foreach ($d->all('//*[@aria-hidden="true"][self::a[@href] or self::button or self::input or self::select or self::textarea]|//*[@aria-hidden="true"]//*[self::a[@href] or self::button or self::input][not(@tabindex="-1")]') as $e) $aria[] = ['text' => self::label($e) . ' can be focused but is hidden from screen readers (aria-hidden)'];
        foreach ($d->all('//*[@aria-labelledby or @aria-describedby or @aria-controls]') as $e) {
            foreach (['aria-labelledby', 'aria-describedby', 'aria-controls'] as $att) {
                foreach (preg_split('/\s+/', trim($e->getAttribute($att))) as $id) if ($id !== '' && !$d->all('//*[@id="' . str_replace('"', '', $id) . '"]')) $aria[] = ['text' => self::label($e) . " $att points to missing id \"$id\""];
            }
        }
        if ($aria) $C->warn('a11y', 'a11y-aria', 'ARIA mistakes', count($aria) > 3 ? 'medium' : 'low', count($aria) . ' ARIA attributes are invalid or point to nothing. Wrong ARIA is worse than none.', 'Fix or remove the attributes listed below.', array_slice($aria, 0, 12));
        elseif ($d->all('//*[@role or @*[starts-with(name(),"aria-")]]')) $C->pass('a11y', 'a11y-aria', 'ARIA looks valid', 'Roles and ARIA references check out.');

        // Duplicate ids break labels and ARIA references.
        $ids = array_count_values(array_filter(array_map(fn($e) => $e->getAttribute('id'), $d->all('//*[@id]'))));
        $dups = array_keys(array_filter($ids, fn($n) => $n > 1));
        if ($dups) $C->warn('a11y', 'a11y-ids', 'Duplicate element ids', 'low', count($dups) . ' ids are used more than once: ' . implode(', ', array_slice($dups, 0, 8)) . '.', 'Make every id unique so labels and ARIA point to the right element.', $dups);

        // Keyboard order.
        $pos = array_values(array_filter($d->all('//*[@tabindex]'), fn($e) => (int) $e->getAttribute('tabindex') > 0));
        $clickDivs = array_values(array_filter($d->all('//div[@onclick]|//span[@onclick]'), fn($e) => !$e->hasAttribute('tabindex') && !$e->hasAttribute('role')));
        if ($pos || $clickDivs) $C->warn('a11y', 'a11y-keyboard', 'Keyboard navigation problems', 'medium', trim(($pos ? count($pos) . ' elements force a custom tab order (tabindex > 0). ' : '') . ($clickDivs ? count($clickDivs) . ' clickable <div>/<span> elements cannot be reached with the keyboard.' : '')), 'Use tabindex="0" (never above 0), and use real <button> or <a> elements for things people click.', self::items(array_merge($pos, $clickDivs)));
        else $C->pass('a11y', 'a11y-keyboard', 'Keyboard friendly markup', 'No positive tabindex or click-only divs.');

        // Frames, media, tables.
        $fr = array_values(array_filter($d->all('//iframe'), fn($e) => trim($e->getAttribute('title')) === '' && trim($e->getAttribute('aria-label')) === ''));
        if ($fr) $C->warn('a11y', 'a11y-iframe', 'Embeds without a title', 'low', count($fr) . ' iframes (maps, videos) have no title.', 'Add title="Google Map of our shop" (or similar) to each iframe.', self::items($fr));
        $auto = $d->all('//video[@autoplay][not(@muted)]|//audio[@autoplay]');
        if ($auto) $C->warn('a11y', 'a11y-media', 'Media plays sound automatically', 'medium', count($auto) . ' video/audio elements autoplay with sound.', 'Add muted to autoplay videos, or let visitors press play.');
        $tables = array_filter($d->all('//table'), fn($t) => $d->x->query('.//tr', $t)->length > 2 && $d->x->query('.//th', $t)->length === 0 && !$t->hasAttribute('role'));
        if ($tables) $C->warn('a11y', 'a11y-tables', 'Data tables without headers', 'low', count($tables) . ' tables have no <th> header cells.', 'Mark the header row with <th scope="col">.');
    }

    /** Lighthouse accessibility results (colour contrast, focus, names) from PageSpeed. */
    public static function a11yLighthouse(Checks $C, ?array $m): void
    {
        if (!$m || empty($m['ok'])) return;
        $score = $m['scores']['accessibility'] ?? null;
        $fails = $m['a11yFails'] ?? [];
        $contrast = array_values(array_filter($fails, fn($f) => $f['id'] === 'color-contrast'));
        if ($contrast) $C->fail('a11y', 'a11y-contrast', 'Low colour contrast', 'medium', "{$contrast[0]['count']} text elements are hard to read against their background (Google Lighthouse).", 'Darken light-grey text or lighten dark backgrounds. Aim for a contrast ratio of at least 4.5:1 (3:1 for large text).', $contrast[0]['items'] ?? []);
        elseif (isset($m['a11yFails'])) $C->pass('a11y', 'a11y-contrast', 'Colour contrast is fine', 'Lighthouse found no low-contrast text.');
        if ($score === null) return;
        $rest = array_values(array_filter($fails, fn($f) => $f['id'] !== 'color-contrast'));
        $list = array_map(fn($f) => ['text' => $f['title'] . ($f['count'] ? " ({$f['count']})" : '')], $rest);
        if ($score >= 90) $C->pass('a11y', 'a11y-lighthouse', 'Lighthouse accessibility score', "$score/100 (Google's automated axe-core check).", $list ?: $score);
        else $C->warn('a11y', 'a11y-lighthouse', 'Lighthouse accessibility issues', $score < 70 ? 'high' : 'medium', "$score/100 on Google's automated check." . ($rest ? ' ' . count($rest) . ' rule(s) failed.' : ''), 'Work through the failed rules listed below.', $list ?: $score);
    }

    /* ═════════ Entities ═════════ */
    public static function entities(Checks $C, Dom $d, array $ld, array $types, array $headings, array $internal, string $mainText, string $title, ?string $siteName): array
    {
        $stop = '/^(the|a|an|and|or|of|for|to|in|on|at|by|with|our|your|we|you|us|is|are|be|it|this|that|how|what|why|when|where|who|home|about|contact|menu|more|read|learn|click|here|get|see|view|all|new|top|best|login|sign|search|faq|faqs|next|prev|previous|back|close|open|skip)$/i';
        // A single capitalised word only counts when it is a proper noun: it has inner capitals, digits
        // or dots (PyPI, Node.js), or the body text always writes it with a capital letter.
        $proper = function (string $w) use ($mainText) {
            if (preg_match('/\p{Lu}.*\p{Lu}|\d|\./u', mb_substr($w, 1)) || preg_match('/[\d.]/', $w)) return true;
            $q = preg_quote($w, '/');
            $caps = preg_match_all('/(?<![\p{L}\p{N}])' . $q . '(?![\p{L}\p{N}])/u', $mainText);
            $low = preg_match_all('/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($w), '/') . '(?![\p{L}\p{N}])/u', $mainText);
            return $caps >= 2 && $low === 0;
        };
        $grab = function (array $texts) use ($stop, $proper) {
            $out = [];
            foreach ($texts as $t) {
                preg_match_all("/\b\p{Lu}[\p{L}\p{N}&'’.-]*(?:\s+(?:of|&|de|la|the)?\s*\p{Lu}[\p{L}\p{N}&'’.-]*)*/u", $t, $m);
                foreach ($m[0] as $e) {
                    $e = trim(preg_replace('/\s+/u', ' ', $e), " .-'’");
                    $words = explode(' ', $e);
                    if (mb_strlen($e) < 3 || count($words) > 5) continue;
                    if (count(array_filter($words, fn($w) => !preg_match($stop, $w))) === 0) continue;
                    if (count($words) === 1 && !$proper($e)) continue;
                    if (mb_strtoupper($e) === $e && mb_strlen($e) > 6) $e = Text::title(mb_strtolower($e));
                    $out[mb_strtolower($e)] ??= $e;
                }
            }
            return array_values($out);
        };
        $fromHeadings = array_slice($grab(array_merge([$title], array_column($headings, 'text'))), 0, 24);
        $fromLinks = array_slice($grab(array_column($internal, 'text')), 0, 16);

        // Named things from structured data.
        $schemaEnt = [];
        $sameAs = [];
        $walk = function ($o) use (&$walk, &$schemaEnt, &$sameAs) {
            if (!is_array($o)) return;
            if (isset($o['@type'], $o['name']) && is_string($o['name'])) $schemaEnt[] = ['type' => implode('/', (array) $o['@type']), 'name' => mb_substr($o['name'], 0, 80)];
            if (isset($o['sameAs'])) foreach ((array) $o['sameAs'] as $s) if (is_string($s)) $sameAs[] = $s;
            foreach ($o as $v) $walk($v);
        };
        $walk($ld);
        $schemaEnt = array_slice(array_values(array_unique($schemaEnt, SORT_REGULAR)), 0, 20);
        $sameAs = array_values(array_unique($sameAs));

        // Density: share of words that belong to entity mentions.
        $lower = mb_strtolower($mainText);
        $total = max(1, count(Text::words($mainText)));
        $hit = 0;
        $counts = [];
        $ents = array_unique(array_merge($fromHeadings, $fromLinks));
        usort($ents, fn($a, $b) => mb_strlen($b) <=> mb_strlen($a)); // longest first, so words aren't counted twice
        $rest = $lower;
        foreach ($ents as $e) {
            $re = '/(?<![\p{L}\p{N}])' . preg_quote(mb_strtolower($e), '/') . '(?![\p{L}\p{N}])/u';
            $n = preg_match_all($re, $lower);
            if ($n) $counts[$e] = $n;
            $rest = preg_replace_callback($re, function () use (&$hit, $e) {
                $hit += count(explode(' ', $e));
                return ' ';
            }, $rest);
        }
        arsort($counts);
        $density = round(min(100, $hit / $total * 100), 2);

        $orgSchema = array_values(array_filter($schemaEnt, fn($s) => preg_match('/Organization|Business|Person|Store|Shop|Restaurant|Bakery|Cafe|Corporation|Clinic|Dentist|Physician|Hospital|School|College|Hotel|Salon|Agency|Brand|Attorney|Contractor/i', $s['type'])));
        if ($orgSchema && $sameAs) $C->pass('ai', 'entity-org', 'Brand is a clear entity', "\"{$orgSchema[0]['name']}\" is described in schema with " . count($sameAs) . ' sameAs profile links.', $sameAs);
        elseif ($orgSchema) $C->warn('ai', 'entity-org', 'Brand entity has no sameAs links', 'medium', "\"{$orgSchema[0]['name']}\" is in schema, but it doesn't link to your other profiles, so Google and AI tools can't be sure they are the same business.", 'Add "sameAs": [your Google Business Profile, Facebook, Instagram, LinkedIn, YouTube, Wikipedia URLs] to the Organization / LocalBusiness JSON-LD.');
        else $C->warn('ai', 'entity-org', 'No brand entity', 'medium', 'Nothing on the page tells search engines, in a machine-readable way, which business this is.', 'Add Organization or LocalBusiness JSON-LD with name, logo, url, address, phone and sameAs links to your social profiles.');

        $sells = preg_match('/(₹|\brs\.?\s?\d|\binr\b|\$\s?\d|\bprices?\b|\bpricing\b|\bfees?\b|per month|\/month|buy now|add to cart|book now|our services|services we offer)/i', $mainText);
        $offer = array_filter($types, fn($t) => preg_match('/Product|Service|Offer|Course|Event|Menu|Recipe|SoftwareApplication/i', $t));
        if ($offer) $C->pass('ai', 'entity-offer', 'Products / services marked up', implode(', ', array_values($offer)) . ' schema found.');
        elseif ($sells) $C->warn('ai', 'entity-offer', 'Products or services not marked up', 'medium', 'The page talks about prices, services or packages, but no Product / Service / Offer schema describes them.', 'Add Product (with offers and price) or Service JSON-LD for each main thing you sell, so it can show in rich results and AI answers.');

        if ($density >= 1.5) $C->pass('ai', 'entity-density', 'Entity density is healthy', "$density% of the words name specific things (brands, places, products).", $density);
        else $C->warn('ai', 'entity-density', 'Low entity density', 'low', "Only $density% of the words name specific things. Vague copy is harder for Google and AI to connect to searches.", 'Name your brand, city, products, services and brands you work with in headings and body text instead of generic words like "our solutions".', $density);

        $brand = trim((string) ($siteName ?: (preg_split('/\s[|\-–—:·]\s/u', $title)[1] ?? '')));
        if ($brand !== '' && mb_strlen($brand) < 60 && !str_contains($lower, mb_strtolower($brand))) $C->warn('ai', 'entity-brand', 'Brand name missing from page text', 'low', "\"$brand\" appears in the title but not in the visible text.", 'Mention the business name in the H1 or the first paragraph, and in the footer with address and phone.');

        return [
            'headings' => $fromHeadings,
            'links' => $fromLinks,
            'schema' => $schemaEnt,
            'sameAs' => array_slice($sameAs, 0, 20),
            'mentions' => array_slice(array_map(fn($k, $v) => ['term' => $k, 'count' => $v], array_keys($counts), $counts), 0, 15),
            'density' => $density,
        ];
    }

    /* ═════════ Tech stack ═════════ */
    const TECH = [
        ['WordPress', 'CMS', '/wp-content\/|wp-includes\/|<meta[^>]+generator[^>]+wordpress/i'],
        ['WooCommerce', 'E-commerce', '/woocommerce/i'],
        ['Elementor', 'Page builder', '/elementor/i'],
        ['Divi', 'Page builder', '/et_pb_|divi/i'],
        ['Shopify', 'E-commerce', '/cdn\.shopify\.com|Shopify\.theme/i'],
        ['Wix', 'Website builder', '/static\.wixstatic\.com|wix\.com/i'],
        ['Squarespace', 'Website builder', '/squarespace/i'],
        ['Webflow', 'Website builder', '/webflow/i'],
        ['Blogger', 'CMS', '/blogger\.com|blogspot/i'],
        ['Joomla', 'CMS', '/joomla/i'],
        ['Drupal', 'CMS', '/drupal/i'],
        ['Next.js', 'Framework', '/__NEXT_DATA__|\/_next\//'],
        ['Nuxt', 'Framework', '/__NUXT__|\/_nuxt\//'],
        ['Gatsby', 'Framework', '/___gatsby/'],
        ['React', 'JS library', '/react(-dom)?(\.production)?(\.min)?\.js|data-reactroot/i'],
        ['Vue.js', 'JS library', '/vue(\.min)?\.js|data-v-[0-9a-f]{6}/i'],
        ['Angular', 'Framework', '/ng-version=|angular(\.min)?\.js/i'],
        ['jQuery', 'JS library', '/jquery[.-]?[\d.]*(\.min)?\.js/i'],
        ['Bootstrap', 'CSS framework', '/bootstrap(\.bundle)?(\.min)?\.(css|js)/i'],
        ['Tailwind CSS', 'CSS framework', '/tailwind/i'],
        ['Font Awesome', 'Icons', '/font-?awesome|fa-solid|fa-brands/i'],
        ['Google Fonts', 'Fonts', '/fonts\.googleapis\.com/i'],
        ['Google Analytics 4', 'Analytics', '/gtag\/js\?id=G-|gtag\(\s*[\'"]config[\'"]\s*,\s*[\'"]G-/i'],
        ['Google Tag Manager', 'Analytics', '/googletagmanager\.com\/gtm\.js|GTM-[A-Z0-9]+/'],
        ['Google Ads tag', 'Advertising', '/AW-\d{6,}|googleadservices\.com/i'],
        ['Meta Pixel', 'Advertising', '/connect\.facebook\.net\/[^"\']*\/fbevents\.js|fbq\(/i'],
        ['Microsoft Clarity', 'Analytics', '/clarity\.ms/i'],
        ['Hotjar', 'Analytics', '/hotjar/i'],
        ['LinkedIn Insight', 'Advertising', '/snap\.licdn\.com/i'],
        ['Google reCAPTCHA', 'Security', '/recaptcha/i'],
        ['Razorpay', 'Payments', '/razorpay/i'],
        ['Stripe', 'Payments', '/js\.stripe\.com/i'],
        ['WhatsApp chat', 'Chat', '/wa\.me\/|api\.whatsapp\.com/i'],
        ['Tawk.to', 'Chat', '/tawk\.to/i'],
        ['Google Maps embed', 'Maps', '/google\.com\/maps\/embed|maps\.googleapis\.com/i'],
        ['YouTube embed', 'Video', '/youtube\.com\/embed|youtube-nocookie/i'],
        ['Cloudflare', 'CDN', '/cdnjs\.cloudflare\.com|cdn-cgi\//i'],
    ];

    public static function tech(string $html, array $headers): array
    {
        $found = [];
        foreach (self::TECH as [$name, $cat, $re]) if (preg_match($re, $html)) $found[$name] = ['name' => $name, 'cat' => $cat];
        $srv = strtolower(($headers['server'] ?? '') . ' ' . ($headers['x-powered-by'] ?? ''));
        foreach (['cloudflare' => ['Cloudflare', 'CDN'], 'litespeed' => ['LiteSpeed', 'Web server'], 'nginx' => ['Nginx', 'Web server'], 'apache' => ['Apache', 'Web server'], 'php' => ['PHP', 'Language'], 'express' => ['Express', 'Framework'], 'vercel' => ['Vercel', 'Hosting'], 'netlify' => ['Netlify', 'Hosting'], 'iis' => ['IIS', 'Web server']] as $k => [$n, $c]) {
            if (str_contains($srv, $k)) $found[$n] = ['name' => $n, 'cat' => $c];
        }
        if (isset($headers['cf-ray'])) $found['Cloudflare'] = ['name' => 'Cloudflare', 'cat' => 'CDN'];
        if (isset($headers['x-vercel-id'])) $found['Vercel'] = ['name' => 'Vercel', 'cat' => 'Hosting'];
        if (preg_match('/<meta[^>]+name=["\']generator["\'][^>]+content=["\']([^"\']{2,40})/i', $html, $m) && !array_filter($found, fn($f) => stripos($m[1], $f['name']) !== false)) {
            $found[$m[1]] = ['name' => trim($m[1]), 'cat' => 'Generator'];
        }
        return array_values($found);
    }

    public static function techChecks(Checks $C, array $tech): void
    {
        $names = array_column($tech, 'name');
        $analytics = array_values(array_intersect($names, ['Google Analytics 4', 'Google Tag Manager', 'Microsoft Clarity', 'Hotjar']));
        if ($analytics) $C->pass('technical', 'analytics', 'Analytics installed', implode(', ', $analytics) . ' found.');
        else $C->warn('technical', 'analytics', 'No analytics found', 'medium', "No Google Analytics, Tag Manager or Clarity tag on this page, so you can't measure visitors, SEO or ad results.", 'Install Google Analytics 4 (free) through Google Tag Manager, and link it to Search Console and Google Ads.');
        $ads = array_values(array_intersect($names, ['Meta Pixel', 'Google Ads tag', 'LinkedIn Insight']));
        if ($ads) $C->info('technical', 'ad-tags', 'Ad tracking tags', implode(', ', $ads) . ' installed.', $ads);
        else $C->info('technical', 'ad-tags', 'No ad tracking tags', 'Add the Meta Pixel and Google Ads conversion tag before running ads, so campaigns can optimise for real enquiries.');
    }

    /* ═════════ Links and images ═════════ */
    public static function linkList(array $internal, array $external, array $raw, string $final): array
    {
        $https = str_starts_with($final, 'https:');
        $out = [];
        $seen = [];
        foreach ([[$internal, true], [$external, false]] as [$set, $isInt]) {
            foreach ($set as $l) {
                $flags = [];
                $u = parse_url($l['abs']);
                $sch = $u['scheme'] ?? '';
                $rel = strtolower((string) $l['rel']);
                if (!empty($l['blank']) && !$isInt && !str_contains($rel, 'noopener') && !str_contains($rel, 'noreferrer')) $flags[] = 'target=_blank without rel=noopener';
                if ($https && $sch === 'http') $flags[] = 'insecure http:// link';
                if (preg_match(self::SHORTENERS, $u['host'] ?? '')) $flags[] = 'URL shortener (hides where it goes)';
                if (filter_var($u['host'] ?? '', FILTER_VALIDATE_IP)) $flags[] = 'links to a bare IP address';
                $key = $l['abs'];
                if (isset($seen[$key])) continue;
                $seen[$key] = 1;
                if (!in_array($sch, ['http', 'https'], true)) continue;
                $out[] = ['url' => $l['abs'], 'text' => mb_substr($l['text'], 0, 80), 'internal' => $isInt, 'rel' => $l['rel'], 'flags' => $flags];
                if (count($out) >= 200) break 2;
            }
        }
        foreach ($raw as $l) {
            if (preg_match('/^\s*javascript:/i', $l['href'])) $out[] = ['url' => mb_substr($l['href'], 0, 80), 'text' => mb_substr($l['text'], 0, 80), 'internal' => true, 'rel' => '', 'flags' => ['javascript: link (not crawlable)']];
        }
        return $out;
    }

    public static function linkSecurity(Checks $C, array $list): void
    {
        $bad = array_values(array_filter($list, fn($l) => $l['flags']));
        if (!$list) return;
        if (!$bad) {
            $C->pass('technical', 'link-security', 'Links are safe', count($list) . ' links checked for insecure, hidden or unsafe targets.');
            return;
        }
        $serious = array_filter($bad, fn($l) => array_filter($l['flags'], fn($f) => str_starts_with($f, 'insecure') || str_starts_with($f, 'links to a bare')));
        $C->warn('technical', 'link-security', 'Link security issues', $serious ? 'medium' : 'low', count($bad) . ' links are insecure (http://), hide their destination, or open new tabs without rel="noopener".', 'Switch links to https://, replace shortened links with the real URL, and add rel="noopener" to links that open in a new tab.', array_map(fn($l) => ['url' => $l['url'], 'status' => implode('; ', $l['flags'])], array_slice($bad, 0, 15)));
    }

    public static function imageList(Dom $d, string $final): array
    {
        $out = [];
        foreach ($d->all('//img') as $e) {
            $src = $e->getAttribute('src') ?: $e->getAttribute('data-src') ?: $e->getAttribute('data-lazy-src');
            if ($src === '' && $e->getAttribute('srcset')) $src = trim(explode(' ', trim(explode(',', $e->getAttribute('srcset'))[0]))[0]);
            if (str_starts_with($src, 'data:')) continue;
            $abs = Http::resolve($src, $final);
            if (!$abs) continue;
            $fmt = preg_match('/\.(avif|webp|png|jpe?g|gif|svg)(\?|#|$)/i', $abs, $m) ? strtolower(str_replace('jpeg', 'jpg', $m[1])) : '';
            $out[] = [
                'src' => $abs,
                'alt' => $e->hasAttribute('alt') ? mb_substr($e->getAttribute('alt'), 0, 120) : null,
                'width' => $e->getAttribute('width') ?: null,
                'height' => $e->getAttribute('height') ?: null,
                'lazy' => $e->getAttribute('loading') === 'lazy' || $e->hasAttribute('data-src'),
                'format' => $fmt,
            ];
            if (count($out) >= 60) break;
        }
        return $out;
    }

    /** Resource URLs the page loads, for the page-weight request. */
    public static function resources(Dom $d, string $final, array $images): array
    {
        $res = fn($xp, $att) => array_values(array_unique(array_filter(array_map(fn($e) => Http::resolve($e->getAttribute($att), $final), $d->all($xp)))));
        return [
            'css' => array_slice($res('//link[contains(concat(" ",@rel," ")," stylesheet ")][@href]', 'href'), 0, 12),
            'js' => array_slice($res('//script[@src]', 'src'), 0, 25),
            'img' => array_slice(array_values(array_unique(array_column($images, 'src'))), 0, 30),
            'font' => array_slice($res('//link[@rel="preload"][@as="font"][@href]', 'href'), 0, 6),
        ];
    }

    /* ═════════ Page weight (separate request) ═════════ */
    public static function weight(array $resources): array
    {
        $clean = function ($list, $n) {
            $out = [];
            foreach ((array) $list as $u) if (is_string($u) && preg_match('~^https?://~i', $u) && strlen($u) < 2000) $out[] = $u;
            return array_slice(array_values(array_unique($out)), 0, $n);
        };
        $css = $clean($resources['css'] ?? [], 12);
        $js = $clean($resources['js'] ?? [], 25);
        $img = $clean($resources['img'] ?? [], 30);
        $font = $clean($resources['font'] ?? [], 6);

        $items = [];
        $motion = ['anim' => false, 'reduced' => false];
        $size = fn($r) => $r ? ($r['bytes'] ?: (int) ($r['headers']['content-length'] ?? 0)) : 0;

        // CSS bodies are read (needed for fonts and the reduced-motion check).
        $cr = Http::many($css, ['timeout' => 8]);
        foreach ($css as $i => $u) {
            $r = $cr[$i] ?? null;
            $items[] = ['url' => $u, 'type' => 'css', 'bytes' => $size($r), 'status' => $r['status'] ?? 0];
            if ($r && $r['status'] === 200) {
                $mo = self::motion($r['body']);
                $motion['anim'] = $motion['anim'] || $mo['anim'];
                $motion['reduced'] = $motion['reduced'] || $mo['reduced'];
                if (count($font) < 6 && preg_match_all('/@font-face\s*{[^}]*?url\(\s*[\'"]?([^\'")]+\.(?:woff2?|ttf|otf))/i', $r['body'], $m)) {
                    foreach ($m[1] as $f) if (count($font) < 6 && ($abs = Http::resolve($f, $u))) $font[] = $abs;
                    $font = array_values(array_unique($font));
                }
            }
        }
        // Everything else: headers only (Content-Length), so big images aren't downloaded.
        $batch = [];
        foreach (['js' => $js, 'img' => $img, 'font' => $font] as $t => $list) foreach ($list as $u) $batch[] = ['url' => $u, 'type' => $t];
        $rr = Http::many(array_map(fn($b) => ['url' => $b['url'], 'readBody' => false], $batch), ['timeout' => 8]);
        $unknown = [];
        foreach ($batch as $i => $b) {
            $r = $rr[$i] ?? null;
            $len = isset($r['headers']['content-length']) ? (int) $r['headers']['content-length'] : null;
            $row = ['url' => $b['url'], 'type' => $b['type'], 'bytes' => $len ?? 0, 'status' => $r['status'] ?? 0];
            if ($r && $r['status'] < 400 && $len === null) $unknown[] = count($items);
            $items[] = $row;
        }
        // No Content-Length (chunked): read those bodies, up to 10.
        if ($unknown) {
            $unknown = array_slice($unknown, 0, 10);
            $more = Http::many(array_map(fn($k) => $items[$k]['url'], $unknown), ['timeout' => 8]);
            foreach ($unknown as $j => $k) if (!empty($more[$j])) $items[$k]['bytes'] = $more[$j]['bytes'];
        }
        $totals = ['css' => 0, 'js' => 0, 'img' => 0, 'font' => 0];
        $counts = $totals;
        foreach ($items as $it) {
            $totals[$it['type']] += $it['bytes'];
            $counts[$it['type']]++;
        }
        return ['ok' => true, 'items' => $items, 'totals' => $totals, 'counts' => $counts, 'motion' => $motion, 'capped' => count($resources['img'] ?? []) > 30 || count($resources['js'] ?? []) > 25];
    }

    /** Checks that need the page-weight result. */
    public static function weightChecks(Checks $C, array $audit, ?array $w): void
    {
        $inline = $audit['page']['motion'] ?? ['anim' => false, 'reduced' => false];
        if (!$w || empty($w['ok'])) {
            if ($inline['anim'] && !$inline['reduced']) $C->warn('a11y', 'a11y-motion', 'Animations ignore "reduce motion"', 'low', 'The page animates but has no prefers-reduced-motion rule, which can make some visitors feel sick.', 'Add @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; } }');
            return;
        }
        $anim = $inline['anim'] || $w['motion']['anim'];
        $red = $inline['reduced'] || $w['motion']['reduced'];
        if ($anim && !$red) $C->warn('a11y', 'a11y-motion', 'Animations ignore "reduce motion"', 'low', 'The page uses CSS animations or transitions but never checks prefers-reduced-motion, which can make some visitors feel sick or dizzy.', 'Add @media (prefers-reduced-motion: reduce) { *, *::before, *::after { animation: none !important; transition: none !important; scroll-behavior: auto !important; } }');
        elseif ($anim) $C->pass('a11y', 'a11y-motion', 'Respects "reduce motion"', 'Animations are turned off for visitors who ask for less motion.');

        $html = (int) (($audit['page']['htmlKb'] ?? 0) * 1024);
        $total = $html + array_sum($w['totals']);
        $mb = round($total / 1048576, 2);
        $parts = sprintf('HTML %s · Images %s · JS %s · CSS %s · Fonts %s', self::kb($html), self::kb($w['totals']['img']), self::kb($w['totals']['js']), self::kb($w['totals']['css']), self::kb($w['totals']['font']));
        if ($total > 3 * 1048576) $C->fail('performance', 'page-weight', 'Heavy page', 'high', "About $mb MB to download. $parts.", 'Compress images (WebP, under 200 KB each), remove unused plugins and scripts, and lazy-load below-the-fold images. Aim for under 1.5 MB on mobile.', $total);
        elseif ($total > 1.5 * 1048576) $C->warn('performance', 'page-weight', 'Page is a bit heavy', 'medium', "About $mb MB to download. $parts.", 'Compress the biggest images and drop scripts you do not need. Aim for under 1.5 MB.', $total);
        else $C->pass('performance', 'page-weight', 'Page weight is light', "About $mb MB. $parts.", $total);

        $heavy = array_values(array_filter($w['items'], fn($i) => $i['type'] === 'img' && $i['bytes'] > 200 * 1024));
        usort($heavy, fn($a, $b) => $b['bytes'] <=> $a['bytes']);
        if ($heavy) $C->warn('performance', 'img-heavy', 'Oversized images', count($heavy) > 2 ? 'medium' : 'low', count($heavy) . ' images are over 200 KB.', 'Resize to the size they are shown at and save as WebP (squoosh.app is free). Most photos can be under 150 KB.', array_map(fn($i) => ['url' => $i['url'], 'status' => self::kb($i['bytes'])], array_slice($heavy, 0, 10)));

        // 401/403/405/429 are usually bot protection, and no response can be a slow CDN, so neither counts.
        $broken = array_values(array_filter($w['items'], fn($i) => $i['status'] >= 400 && !in_array($i['status'], [401, 403, 405, 429], true)));
        if ($broken) $C->warn('technical', 'broken-resources', 'Files that fail to load', 'medium', count($broken) . ' images, scripts or stylesheets returned an error.', 'Fix or remove the references to these files.', array_map(fn($i) => ['url' => $i['url'], 'status' => $i['status']], array_slice($broken, 0, 10)));
    }

    public static function kb(int $b): string
    {
        return $b >= 1048576 ? round($b / 1048576, 1) . ' MB' : round($b / 1024) . ' KB';
    }

    /* ═════════ Bulk URL status (tool) ═════════ */
    public static function status(array $urls): array
    {
        $list = [];
        foreach ($urls as $u) {
            $u = trim((string) $u);
            if ($u === '') continue;
            try {
                $list[] = Http::normalizeUrl($u);
            } catch (Throwable $e) {
                $list[] = ['bad' => $u];
            }
            if (count($list) >= 50) break;
        }
        $ok = array_filter($list, 'is_string');
        $res = Http::many(array_map(fn($u) => ['url' => $u, 'readBody' => false], $ok), ['timeout' => 10]);
        $out = [];
        foreach ($list as $i => $u) {
            if (is_array($u)) {
                $out[] = ['url' => $u['bad'], 'status' => 0, 'note' => 'Not a valid public URL'];
                continue;
            }
            $r = $res[$i] ?? null;
            $out[] = [
                'url' => $u,
                'status' => $r['status'] ?? 0,
                'location' => isset($r['headers']['location']) ? Http::resolve($r['headers']['location'], $u) : null,
                'ms' => $r['ttfbMs'] ?? null,
                'note' => $r ? '' : 'No response',
            ];
        }
        return ['results' => $out];
    }
}

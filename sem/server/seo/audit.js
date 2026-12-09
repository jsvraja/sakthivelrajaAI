// Deterministic SEO audit: fetches the page, robots.txt, sitemap, llms.txt and a sample of
// links, then runs ~50 checks grouped into categories. No AI here, so results are repeatable;
// the AI layer (server/ai) turns these findings into prioritised fixes.
import * as cheerio from "cheerio";
import { safeFetch, normalizeUrl, UserError } from "../lib/safeFetch.js";
import { topTerms, readingEase, words } from "./text.js";
import { pageSpeed } from "./pagespeed.js";

export const CATEGORIES = {
  technical: { label: "Technical & crawl", weight: 22 },
  onpage: { label: "On-page & meta", weight: 22 },
  content: { label: "Content quality", weight: 16 },
  performance: { label: "Speed & Core Web Vitals", weight: 18 },
  schema: { label: "Structured data", weight: 8 },
  social: { label: "Social sharing", weight: 5 },
  ai: { label: "AI search readiness", weight: 9 },
};

const IMPACT_POINTS = { high: 10, medium: 5, low: 2 };

class Checks {
  list = [];
  add(category, id, title, status, impact, detail, fix = "", value = undefined) {
    this.list.push({ category, id, title, status, impact, detail, fix, value });
  }
  pass(c, id, title, detail, value) { this.add(c, id, title, "pass", "low", detail, "", value); }
  warn(c, id, title, impact, detail, fix, value) { this.add(c, id, title, "warn", impact, detail, fix, value); }
  fail(c, id, title, impact, detail, fix, value) { this.add(c, id, title, "fail", impact, detail, fix, value); }
  info(c, id, title, detail, value) { this.add(c, id, title, "info", "low", detail, "", value); }
}

function score(checks) {
  const byCat = {};
  for (const key of Object.keys(CATEGORIES)) byCat[key] = { max: 0, got: 0 };
  for (const c of checks) {
    if (c.status === "info" || c.status === "skip") continue;
    const pts = IMPACT_POINTS[c.impact === "low" && c.status === "pass" ? "medium" : c.impact] || 5;
    byCat[c.category].max += pts;
    byCat[c.category].got += c.status === "pass" ? pts : c.status === "warn" ? pts * 0.5 : 0;
  }
  const categories = {};
  let total = 0;
  let weights = 0;
  for (const [key, meta] of Object.entries(CATEGORIES)) {
    const { max, got } = byCat[key];
    const s = max ? Math.round((got / max) * 100) : null;
    categories[key] = { ...meta, score: s };
    if (s !== null) {
      total += s * meta.weight;
      weights += meta.weight;
    }
  }
  return { overall: weights ? Math.round(total / weights) : 0, categories };
}

function grade(s) {
  return s >= 90 ? "A" : s >= 80 ? "B" : s >= 65 ? "C" : s >= 50 ? "D" : "E";
}

// Minimal robots.txt matcher for User-agent: * (and Googlebot) groups.
function robotsAllows(robotsTxt, path) {
  const lines = robotsTxt.split(/\r?\n/).map((l) => l.replace(/#.*/, "").trim());
  const groups = [];
  let cur = null;
  for (const l of lines) {
    const m = l.match(/^([a-z-]+)\s*:\s*(.*)$/i);
    if (!m) continue;
    const [, k, v] = m;
    const key = k.toLowerCase();
    if (key === "user-agent") {
      if (!cur || cur.rules.length) groups.push((cur = { agents: [], rules: [] }));
      cur.agents.push(v.toLowerCase());
    } else if ((key === "allow" || key === "disallow") && cur) {
      cur.rules.push({ allow: key === "allow", path: v });
    }
  }
  const pick =
    groups.find((g) => g.agents.includes("googlebot")) || groups.find((g) => g.agents.includes("*"));
  if (!pick) return true;
  let best = { len: -1, allow: true };
  for (const r of pick.rules) {
    if (!r.path) continue;
    const re = new RegExp(
      "^" + r.path.replace(/[.+?^${}()|[\]\\]/g, "\\$&").replace(/\*/g, ".*").replace(/\\\$$/, "$")
    );
    if (re.test(path) && r.path.length > best.len) best = { len: r.path.length, allow: r.allow };
  }
  return best.allow;
}

async function tryFetch(url, opts) {
  try {
    return await safeFetch(url, { timeoutMs: 8000, ...opts });
  } catch {
    return null;
  }
}

export async function runAudit(rawUrl, { withPageSpeed = true, keyword = "" } = {}) {
  const startUrl = normalizeUrl(rawUrl);
  const psPromise = withPageSpeed
    ? Promise.all([pageSpeed(startUrl.href, "mobile"), pageSpeed(startUrl.href, "desktop")])
    : Promise.resolve([null, null]);

  const page = await safeFetch(startUrl);
  if (page.status >= 400) {
    throw new UserError(`The page returned HTTP ${page.status}. Check the URL and try again.`, 422);
  }
  const ctype = page.headers["content-type"] || "";
  if (!/html/i.test(ctype) && !/<html/i.test(page.body.slice(0, 2000))) {
    throw new UserError(`That URL isn't an HTML page (content-type: ${ctype || "unknown"}).`, 422);
  }
  const final = new URL(page.finalUrl);
  const origin = final.origin;
  const $ = cheerio.load(page.body);
  const C = new Checks();

  const [robotsRes, llmsRes, httpVariant] = await Promise.all([
    tryFetch(`${origin}/robots.txt`),
    tryFetch(`${origin}/llms.txt`),
    final.protocol === "https:" ? tryFetch(`http://${final.host}${final.pathname}`, { readBody: false, maxRedirects: 0 }) : null,
  ]);

  // ───────────── Technical ─────────────
  if (final.protocol === "https:") C.pass("technical", "https", "Served over HTTPS", "The page uses a secure connection.");
  else C.fail("technical", "https", "Not served over HTTPS", "high", "Google prefers secure pages and browsers flag HTTP as 'Not secure'.", "Install a free SSL certificate (Let's Encrypt) and redirect all HTTP traffic to HTTPS.");

  if (httpVariant) {
    const loc = httpVariant.redirects[0]?.to || "";
    if (httpVariant.redirects.length && loc.startsWith("https:")) C.pass("technical", "http-redirect", "HTTP redirects to HTTPS", `http:// → ${loc}`);
    else C.warn("technical", "http-redirect", "HTTP version doesn't redirect to HTTPS", "medium", "Visitors and crawlers hitting http:// may see a duplicate, insecure copy.", "Add a permanent (301) redirect from http:// to https:// at the server or host level.");
  }

  if (page.redirects.length === 0) C.pass("technical", "redirects", "No redirect chain", "The URL loads directly.");
  else if (page.redirects.length === 1) C.info("technical", "redirects", "One redirect", `${page.redirects[0].from} → ${page.redirects[0].to} (${page.redirects[0].status})`, page.redirects);
  else C.warn("technical", "redirects", `Redirect chain of ${page.redirects.length} hops`, "medium", "Each hop slows the page and wastes crawl budget.", "Link straight to the final URL and collapse redirects into one hop.", page.redirects);

  const ttfb = page.ttfbMs;
  if (ttfb < 600) C.pass("technical", "ttfb", "Fast server response", `Server answered in ${ttfb} ms.`, ttfb);
  else if (ttfb < 1500) C.warn("technical", "ttfb", "Server response is a bit slow", "medium", `Server answered in ${ttfb} ms (aim for under 600 ms).`, "Enable server caching or a CDN (Cloudflare free plan works), and check hosting resources.", ttfb);
  else C.fail("technical", "ttfb", "Slow server response", "high", `Server answered in ${ttfb} ms.`, "Move to faster hosting or add a CDN with full-page caching.", ttfb);

  const enc = page.headers["content-encoding"];
  if (enc) C.pass("technical", "compression", "Compression enabled", `Using ${enc}.`);
  else C.warn("technical", "compression", "No text compression", "medium", "HTML is sent uncompressed, so pages take longer to download.", "Turn on gzip or Brotli on the server (most hosts have a one-click option).");

  const htmlKb = Math.round(page.bytes / 1024);
  if (htmlKb > 500) C.warn("technical", "html-size", "Large HTML document", "medium", `HTML is ${htmlKb} KB.`, "Move inline CSS/JS and large SVGs into cached files; remove unused markup.", htmlKb);
  else C.pass("technical", "html-size", "HTML size is fine", `HTML is ${htmlKb} KB.`, htmlKb);

  const robotsMeta = ($('meta[name="robots"]').attr("content") || "") + "," + ($('meta[name="googlebot"]').attr("content") || "");
  const xRobots = page.headers["x-robots-tag"] || "";
  if (/noindex/i.test(robotsMeta + xRobots)) C.fail("technical", "indexable", "Page is set to noindex", "high", "Google is told NOT to show this page in search results.", "Remove 'noindex' from the robots meta tag / X-Robots-Tag header if this page should rank.");
  else C.pass("technical", "indexable", "Page can be indexed", "No noindex directive found.");

  let robotsTxt = "";
  if (robotsRes && robotsRes.status === 200 && !/<html/i.test(robotsRes.body.slice(0, 500))) {
    robotsTxt = robotsRes.body;
    C.pass("technical", "robots-txt", "robots.txt found", `${origin}/robots.txt`);
    if (!robotsAllows(robotsTxt, final.pathname + final.search))
      C.fail("technical", "robots-blocked", "Blocked by robots.txt", "high", "robots.txt disallows crawling this URL.", "Edit robots.txt so this path isn't under a Disallow rule.");
  } else {
    C.warn("technical", "robots-txt", "No robots.txt", "low", "Search engines expect /robots.txt to exist.", "Add a robots.txt at the site root that allows crawling and lists your sitemap.");
  }

  const sitemapUrls = [...robotsTxt.matchAll(/^\s*sitemap:\s*(\S+)/gim)].map((m) => m[1]);
  let sitemapFound = null;
  for (const sm of sitemapUrls.length ? sitemapUrls.slice(0, 2) : [`${origin}/sitemap.xml`, `${origin}/sitemap_index.xml`]) {
    const r = await tryFetch(sm);
    if (r && r.status === 200 && /<(urlset|sitemapindex)/i.test(r.body)) {
      sitemapFound = { url: sm, urls: (r.body.match(/<loc>/gi) || []).length };
      break;
    }
  }
  if (sitemapFound) {
    C.pass("technical", "sitemap", "XML sitemap found", `${sitemapFound.url} lists ${sitemapFound.urls} URLs.`, sitemapFound);
    if (!sitemapUrls.length) C.warn("technical", "sitemap-in-robots", "Sitemap not referenced in robots.txt", "low", "Crawlers find sitemaps faster when robots.txt points to them.", `Add a line to robots.txt:  Sitemap: ${sitemapFound.url}`);
  } else C.fail("technical", "sitemap", "No XML sitemap found", "medium", "A sitemap helps Google find and refresh all your pages.", "Generate sitemap.xml (most CMSs have a plugin) and submit it in Google Search Console.");

  const canonical = $('link[rel="canonical"]').attr("href");
  if (!canonical) C.warn("technical", "canonical", "No canonical tag", "medium", "Without a canonical, duplicate URLs (with ?utm=, trailing slashes) can split ranking signals.", `Add <link rel="canonical" href="${final.href}"> in the <head>.`);
  else {
    const canAbs = new URL(canonical, final).href;
    if (canAbs.replace(/\/$/, "") === final.href.replace(/\/$/, "")) C.pass("technical", "canonical", "Self-referencing canonical", canAbs);
    else C.warn("technical", "canonical", "Canonical points to a different URL", "high", `Canonical is ${canAbs}. Google may index that URL instead of this one.`, "Make sure this is intentional; otherwise point the canonical to this page's own URL.", canAbs);
  }

  const lang = $("html").attr("lang");
  if (lang) C.pass("technical", "lang", "Language declared", `<html lang="${lang}">`);
  else C.warn("technical", "lang", "No language attribute", "low", "The page doesn't declare its language.", 'Add lang to the html tag, e.g. <html lang="en"> or lang="ta" for Tamil.');

  const hreflangs = $('link[rel="alternate"][hreflang]').map((_, e) => ({ lang: $(e).attr("hreflang"), href: $(e).attr("href") })).get();
  if (hreflangs.length) C.info("technical", "hreflang", `${hreflangs.length} hreflang alternates`, hreflangs.map((h) => h.lang).join(", "), hreflangs);

  if ($('meta[name="viewport"]').length) C.pass("technical", "viewport", "Mobile viewport set", $('meta[name="viewport"]').attr("content"));
  else C.fail("technical", "viewport", "No mobile viewport", "high", "Without a viewport tag the page renders like desktop on phones. Google indexes mobile-first.", '<meta name="viewport" content="width=device-width, initial-scale=1">');

  if (page.headers["strict-transport-security"]) C.pass("technical", "hsts", "HSTS header set", "Browsers will always use HTTPS.");
  else if (final.protocol === "https:") C.info("technical", "hsts", "No HSTS header", "Optional hardening: add Strict-Transport-Security.");

  const mixed = $('img[src^="http:"],script[src^="http:"],link[rel="stylesheet"][href^="http:"],iframe[src^="http:"]').length;
  if (final.protocol === "https:" && mixed) C.fail("technical", "mixed", "Mixed content", "medium", `${mixed} resources load over insecure http://.`, "Change those resource URLs to https://.");

  // ───────────── On-page ─────────────
  const title = $("head title").first().text().trim();
  const tLen = [...title].length;
  if (!title) C.fail("onpage", "title", "Missing title tag", "high", "The title is the blue headline in Google results.", "Add a unique <title> of 30–60 characters with your main keyword near the start.");
  else if (tLen < 30) C.warn("onpage", "title", "Title is short", "medium", `"${title}" (${tLen} chars).`, "Expand to 30–60 characters: main keyword + benefit + brand.", title);
  else if (tLen > 60) C.warn("onpage", "title", "Title may be cut off", "medium", `"${title}" (${tLen} chars). Google shows about 60.`, "Shorten to under 60 characters, keeping the keyword first.", title);
  else C.pass("onpage", "title", "Title length is good", `"${title}" (${tLen} chars).`, title);
  if ($("head title").length > 1) C.warn("onpage", "title-dup", "Multiple title tags", "medium", `Found ${$("head title").length} <title> tags.`, "Keep only one <title>.");

  const desc = ($('meta[name="description"]').attr("content") || "").trim();
  const dLen = [...desc].length;
  if (!desc) C.fail("onpage", "description", "Missing meta description", "high", "Google will pick random text for your snippet, which hurts click-through rate.", "Write a 120–160 character description that sells the click and includes the keyword.");
  else if (dLen < 70) C.warn("onpage", "description", "Meta description is short", "medium", `"${desc}" (${dLen} chars).`, "Aim for 120–160 characters with a clear benefit and call to action.", desc);
  else if (dLen > 160) C.warn("onpage", "description", "Meta description may be truncated", "low", `${dLen} characters (Google shows about 155–160).`, "Trim to 160 characters, front-load the key message.", desc);
  else C.pass("onpage", "description", "Meta description length is good", `"${desc}" (${dLen} chars).`, desc);

  const h1s = $("h1").map((_, e) => $(e).text().replace(/\s+/g, " ").trim()).get();
  if (!h1s.length) C.fail("onpage", "h1", "No H1 heading", "high", "The H1 tells Google and visitors what the page is about.", "Add one clear H1 with the main keyword.");
  else if (h1s.length > 1) C.warn("onpage", "h1", `${h1s.length} H1 headings`, "low", h1s.slice(0, 4).join(" | "), "Use one H1 and turn the rest into H2s.", h1s);
  else C.pass("onpage", "h1", "One H1 heading", `"${h1s[0]}"`, h1s);

  const headings = $("h1,h2,h3,h4,h5,h6").map((_, e) => ({ level: +e.tagName[1], text: $(e).text().replace(/\s+/g, " ").trim().slice(0, 120) })).get();
  let skipped = 0;
  headings.forEach((h, i) => { if (i && h.level > headings[i - 1].level + 1) skipped++; });
  const h2count = headings.filter((h) => h.level === 2).length;
  if (h2count === 0) C.warn("onpage", "h2", "No H2 subheadings", "medium", "Subheadings help scanning and let Google understand sections.", "Break content into sections with descriptive H2s.");
  else if (skipped) C.warn("onpage", "heading-order", "Heading levels skip", "low", `${skipped} jumps (e.g. H2 → H4).`, "Keep heading levels in order for accessibility.", headings);
  else C.pass("onpage", "heading-order", "Heading structure is logical", `${headings.length} headings, ${h2count} H2s.`, headings);

  const imgs = $("img");
  const noAlt = imgs.filter((_, e) => $(e).attr("alt") === undefined).length;
  if (!imgs.length) C.info("onpage", "img-alt", "No images", "The page has no <img> elements.");
  else if (noAlt === 0) C.pass("onpage", "img-alt", "All images have alt text", `${imgs.length} images checked.`);
  else C.warn("onpage", "img-alt", "Images missing alt text", noAlt / imgs.length > 0.3 ? "medium" : "low", `${noAlt} of ${imgs.length} images have no alt attribute.`, "Describe each meaningful image in alt text (use alt=\"\" for decorative ones).", noAlt);

  const noDims = imgs.filter((_, e) => !$(e).attr("width") || !$(e).attr("height")).length;
  if (imgs.length && noDims) C.warn("performance", "img-dims", "Images without width/height", "low", `${noDims} images can cause layout shift (CLS).`, "Set width and height attributes (or CSS aspect-ratio) on images.");
  const lazy = imgs.filter((_, e) => $(e).attr("loading") === "lazy").length;
  if (imgs.length > 4 && !lazy) C.warn("performance", "lazy", "No lazy-loaded images", "low", `${imgs.length} images all load immediately.`, 'Add loading="lazy" to below-the-fold images.');
  const legacyImgs = imgs.filter((_, e) => /\.(png|jpe?g|gif)(\?|$)/i.test($(e).attr("src") || "")).length;
  if (legacyImgs > 3) C.warn("performance", "img-format", "Images not in modern formats", "low", `${legacyImgs} JPG/PNG/GIF images.`, "Serve WebP or AVIF versions for smaller files.");

  const links = $("a[href]").map((_, e) => ({ href: $(e).attr("href"), text: $(e).text().replace(/\s+/g, " ").trim(), rel: $(e).attr("rel") || "" })).get();
  const internal = [];
  const external = [];
  for (const l of links) {
    if (/^(mailto:|tel:|javascript:|#)/i.test(l.href)) continue;
    try {
      const u = new URL(l.href, final);
      (u.host === final.host ? internal : external).push({ ...l, abs: u.href });
    } catch {}
  }
  if (internal.length >= 3) C.pass("onpage", "internal-links", "Internal links present", `${internal.length} internal, ${external.length} external links.`);
  else C.warn("onpage", "internal-links", "Few internal links", "medium", `Only ${internal.length} internal links.`, "Link to related pages so visitors and Google can discover them.");
  const vague = links.filter((l) => /^(click here|here|read more|more|learn more|link)$/i.test(l.text)).length;
  if (vague) C.warn("onpage", "anchor-text", "Vague link text", "low", `${vague} links say things like "click here".`, "Use descriptive anchor text that says where the link goes.");

  const urlPath = decodeURIComponent(final.pathname);
  if (urlPath.length > 100 || /[A-Z_]/.test(urlPath) || /\.(php|aspx?)\?/.test(final.href)) C.warn("onpage", "url", "URL could be cleaner", "low", urlPath, "Use short, lowercase, hyphenated URLs with the keyword.");
  else C.pass("onpage", "url", "Clean URL", urlPath || "/");

  if ($('link[rel~="icon"],link[rel="shortcut icon"]').length) C.pass("onpage", "favicon", "Favicon set", "Shows next to your result on mobile Google.");
  else C.warn("onpage", "favicon", "No favicon", "low", "Google shows a favicon beside mobile results.", 'Add <link rel="icon" href="/favicon.ico">.');

  // ───────────── Content ─────────────
  const $c = cheerio.load(page.body);
  $c("script,style,noscript,svg,template,iframe,pre,code").remove();
  $c("br,p,div,li,h1,h2,h3,h4,h5,h6,td,th,section,article,header,footer,nav,a,button,span,label").append(" ");
  const mainText = ($c("main").text() || $c("body").text()).replace(/\s+/g, " ").trim();
  const wordCount = words(mainText).length;
  if (wordCount < 300) C.warn("content", "word-count", "Thin content", wordCount < 150 ? "high" : "medium", `About ${wordCount} words of visible text.`, "Add useful detail: what you offer, who it's for, pricing, FAQs, proof. 500+ words is a good target for key pages.", wordCount);
  else C.pass("content", "word-count", "Enough content", `About ${wordCount} words.`, wordCount);

  const ratio = page.bytes ? Math.round((Buffer.byteLength(mainText) / page.bytes) * 100) : 0;
  if (ratio < 10) C.warn("content", "text-ratio", "Low text-to-code ratio", "low", `${ratio}% of the HTML is visible text.`, "Trim heavy markup and inline scripts.", ratio);
  else C.pass("content", "text-ratio", "Healthy text-to-code ratio", `${ratio}% visible text.`, ratio);

  const ease = readingEase(mainText);
  if (ease === null) C.info("content", "readability", "Readability not scored", "Not enough English text to score (Tamil and mixed-language pages are skipped).");
  else if (ease >= 50) C.pass("content", "readability", "Easy to read", `Flesch reading ease ${ease}/100.`, ease);
  else C.warn("content", "readability", "Hard to read", "low", `Flesch reading ease ${ease}/100.`, "Use shorter sentences and simpler words.", ease);

  const terms = topTerms(mainText);
  if (keyword) {
    const kw = keyword.toLowerCase();
    const inTitle = title.toLowerCase().includes(kw);
    const inDesc = desc.toLowerCase().includes(kw);
    const inH1 = h1s.some((h) => h.toLowerCase().includes(kw));
    const inUrl = final.href.toLowerCase().includes(kw.replace(/\s+/g, "-"));
    const count = mainText.toLowerCase().split(kw).length - 1;
    const where = { title: inTitle, description: inDesc, h1: inH1, url: inUrl, bodyMentions: count };
    const hits = [inTitle, inDesc, inH1].filter(Boolean).length;
    if (hits === 3 && count >= 2) C.pass("content", "focus-keyword", `"${keyword}" is well placed`, `In title, description and H1; ${count} body mentions.`, where);
    else C.warn("content", "focus-keyword", `"${keyword}" needs better placement`, "high", `Title: ${inTitle ? "yes" : "no"} · Description: ${inDesc ? "yes" : "no"} · H1: ${inH1 ? "yes" : "no"} · Body mentions: ${count}`, "Put the focus keyword in the title, meta description, H1 and naturally 2–4 times in the copy.", where);
  }

  const paras = $c("p").length;
  const lists = $c("ul,ol").length;
  if (wordCount > 300 && paras < 3) C.warn("content", "structure", "Text isn't broken into paragraphs", "low", `${paras} paragraphs.`, "Use short paragraphs and bullet lists.");

  const contact = /(\+?\d[\d\s-]{8,}\d)|(@[a-z0-9-]+\.[a-z]{2,})|contact/i.test(mainText) || $('a[href^="tel:"],a[href^="mailto:"]').length;
  if (contact) C.pass("content", "contact", "Contact details visible", "Phone, email or contact link found.");
  else C.warn("content", "contact", "No contact details found", "medium", "Trust signals matter for rankings and conversions.", "Show a phone number, email or contact page link.");

  // ───────────── Performance (static signals) ─────────────
  const headScripts = $("head script[src]").filter((_, e) => $(e).attr("async") === undefined && $(e).attr("defer") === undefined && $(e).attr("type") !== "module").length;
  if (headScripts) C.warn("performance", "render-blocking", "Render-blocking scripts", "medium", `${headScripts} scripts in <head> without async/defer.`, "Add defer (or async) to scripts, or move them to the end of <body>.");
  else C.pass("performance", "render-blocking", "No render-blocking scripts", "Head scripts are async/deferred.");
  const cssFiles = $('link[rel="stylesheet"]').length;
  if (cssFiles > 5) C.warn("performance", "css-files", "Many CSS files", "low", `${cssFiles} stylesheets.`, "Combine CSS files and inline critical CSS.");
  const scriptCount = $("script[src]").length;
  if (scriptCount > 15) C.warn("performance", "scripts", "Many script files", "low", `${scriptCount} external scripts.`, "Remove unused plugins and trackers.");
  const thirdParty = [...new Set($("script[src]").map((_, e) => { try { return new URL($(e).attr("src"), final).host; } catch { return null; } }).get().filter((h) => h && h !== final.host))];
  if (thirdParty.length) C.info("performance", "third-party", `${thirdParty.length} third-party script hosts`, thirdParty.join(", "), thirdParty);
  const cache = page.headers["cache-control"] || "";
  if (!cache) C.info("performance", "cache", "No Cache-Control on HTML", "Consider short HTML caching at a CDN.");

  // ───────────── Structured data ─────────────
  const ldBlocks = [];
  let ldErrors = 0;
  $('script[type="application/ld+json"]').each((_, e) => {
    try {
      const j = JSON.parse($(e).contents().text());
      ldBlocks.push(j);
    } catch {
      ldErrors++;
    }
  });
  const types = new Set();
  const walk = (o) => {
    if (Array.isArray(o)) return o.forEach(walk);
    if (o && typeof o === "object") {
      if (o["@type"]) [].concat(o["@type"]).forEach((t) => types.add(t));
      Object.values(o).forEach(walk);
    }
  };
  walk(ldBlocks);
  const microdata = $("[itemscope][itemtype]").map((_, e) => $(e).attr("itemtype").split("/").pop()).get();
  microdata.forEach((t) => types.add(t));
  if (ldErrors) C.fail("schema", "ld-parse", "Broken JSON-LD", "high", `${ldErrors} JSON-LD block(s) have invalid JSON and are ignored by Google.`, "Validate with Google's Rich Results Test and fix the syntax.");
  if (!types.size) C.fail("schema", "schema", "No structured data", "medium", "Schema markup unlocks rich results (stars, FAQs, prices) and helps AI search understand you.", "Add JSON-LD for Organization/LocalBusiness plus the page type (Product, Article, Service, FAQPage).");
  else C.pass("schema", "schema", "Structured data found", [...types].join(", "), [...types]);
  const hasOrg = [...types].some((t) => /Organization|LocalBusiness|Person|Store|Restaurant|Corporation/i.test(t));
  if (!hasOrg) C.warn("schema", "org", "No Organization / LocalBusiness schema", "medium", "Google uses this for your knowledge panel, logo and contact info.", "Add Organization (or LocalBusiness with address, phone, opening hours) JSON-LD.");
  if (!types.has("BreadcrumbList") && final.pathname.split("/").filter(Boolean).length > 0) C.warn("schema", "breadcrumb", "No breadcrumb schema", "low", "Breadcrumbs replace the URL in Google results.", "Add BreadcrumbList JSON-LD.");
  if (!types.has("WebSite") && final.pathname === "/") C.warn("schema", "website", "No WebSite schema on home page", "low", "Helps Google show your site name correctly.", "Add WebSite JSON-LD with name and url.");

  // ───────────── Social ─────────────
  const og = (p) => $(`meta[property="og:${p}"]`).attr("content");
  const missingOg = ["title", "description", "image", "url"].filter((p) => !og(p));
  if (!missingOg.length) C.pass("social", "og", "Open Graph tags complete", "Links look good when shared on WhatsApp, Facebook and LinkedIn.");
  else C.warn("social", "og", "Open Graph tags missing", missingOg.includes("image") ? "medium" : "low", `Missing og:${missingOg.join(", og:")}.`, "Add og:title, og:description, og:image (1200×630) and og:url.", missingOg);
  if ($('meta[name="twitter:card"]').length) C.pass("social", "twitter", "Twitter/X card set", $('meta[name="twitter:card"]').attr("content"));
  else C.warn("social", "twitter", "No Twitter/X card", "low", "Shares on X will show a plain link.", '<meta name="twitter:card" content="summary_large_image">');

  // ───────────── AI search readiness (GEO) ─────────────
  const llmsOk = llmsRes && llmsRes.status === 200 && !/<html/i.test(llmsRes.body.slice(0, 300));
  if (llmsOk) C.pass("ai", "llms-txt", "llms.txt present", "AI assistants get a clean summary of your site.");
  else C.warn("ai", "llms-txt", "No llms.txt", "low", "llms.txt is an emerging standard that gives ChatGPT, Claude and Perplexity a plain-text map of your site.", "Add /llms.txt with a short description and links to your key pages.");
  const aiBots = ["GPTBot", "ClaudeBot", "PerplexityBot", "Google-Extended", "CCBot"];
  const blockedBots = aiBots.filter((b) => new RegExp(`user-agent:\\s*${b}[\\s\\S]*?disallow:\\s*/\\s*$`, "im").test(robotsTxt));
  if (blockedBots.length) C.warn("ai", "ai-bots", "AI crawlers blocked", "medium", `robots.txt blocks ${blockedBots.join(", ")}.`, "If you want to appear in AI answers, allow these crawlers.", blockedBots);
  else C.pass("ai", "ai-bots", "AI crawlers allowed", "No AI bots are blocked in robots.txt.");
  const faq = types.has("FAQPage") || /faq|frequently asked/i.test(headings.map((h) => h.text).join(" "));
  if (faq) C.pass("ai", "faq", "Has FAQ content", "Question-and-answer content is often quoted by AI answers.");
  else C.warn("ai", "faq", "No FAQ section", "medium", "AI search engines love concise Q&A they can quote.", "Add an FAQ section answering real customer questions, with FAQPage schema.");
  const questionHeadings = headings.filter((h) => /\?$|^(how|what|why|when|where|which|who|can|is|does)\b/i.test(h.text)).length;
  if (questionHeadings) C.pass("ai", "question-headings", "Question-style headings", `${questionHeadings} headings phrased as questions.`);
  else C.warn("ai", "question-headings", "No question-style headings", "low", "Headings that match how people ask help AI and voice search.", "Rephrase some H2s as questions customers ask.");
  const author = $('meta[name="author"]').length || [...types].some((t) => /Person|author/i.test(t)) || /\b(about us|our team|founder)\b/i.test(mainText);
  if (author) C.pass("ai", "eeat", "Authorship / about signals", "Who's behind the site is visible (E-E-A-T).");
  else C.warn("ai", "eeat", "Weak authorship signals", "medium", "Google and AI engines weigh Experience, Expertise, Authority and Trust.", "Show who you are: an About section, author name, credentials, reviews.");
  if (/\b(19|20)\d{2}\b/.test(mainText) || $("time[datetime]").length || $('meta[property="article:modified_time"]').length) C.pass("ai", "freshness", "Dates / freshness signals", "Content shows dates.");
  else C.info("ai", "freshness", "No freshness signals", "Consider showing 'Last updated' dates on articles.");

  // ───────────── Link sample check ─────────────
  const sample = [...new Map(internal.map((l) => [l.abs.split("#")[0], l])).values()].slice(0, 12);
  const linkResults = await Promise.all(
    sample.map(async (l) => {
      const r = await tryFetch(l.abs.split("#")[0], { method: "GET", readBody: false, timeoutMs: 6000 });
      return { url: l.abs, status: r ? r.status : 0 };
    })
  );
  const broken = linkResults.filter((r) => r.status === 0 || r.status >= 400);
  if (!sample.length) C.info("technical", "broken-links", "No internal links to check", "");
  else if (broken.length) C.fail("technical", "broken-links", "Broken internal links", "high", `${broken.length} of ${sample.length} sampled links failed.`, "Fix or remove these links, or redirect the old URLs.", broken);
  else C.pass("technical", "broken-links", "Sampled links work", `${sample.length} internal links checked.`);

  // ───────────── PageSpeed ─────────────
  const [psMobile, psDesktop] = await psPromise;
  if (psMobile?.ok) {
    const perf = psMobile.scores.performance;
    if (perf >= 90) C.pass("performance", "ps-mobile", "Mobile performance score", `${perf}/100 (Lighthouse).`, perf);
    else if (perf >= 50) C.warn("performance", "ps-mobile", "Mobile performance needs work", "high", `${perf}/100 on Lighthouse mobile.`, "See the speed opportunities below; images, JS and fonts are the usual culprits.", perf);
    else C.fail("performance", "ps-mobile", "Poor mobile performance", "high", `${perf}/100 on Lighthouse mobile.`, "Fix the top speed opportunities below first.", perf);
    const f = psMobile.field;
    if (f.overall) {
      const st = f.overall === "fast" ? "pass" : f.overall === "average" ? "warn" : "fail";
      C.add("performance", "cwv", "Core Web Vitals (real users)", st, "high", `Real Chrome users: ${f.overall}. LCP ${f.lcp ? (f.lcp.value / 1000).toFixed(1) + "s" : "n/a"}, INP ${f.inp ? f.inp.value + "ms" : "n/a"}, CLS ${f.cls ? (f.cls.value / 100).toFixed(2) : "n/a"}.`, st === "pass" ? "" : "Target LCP < 2.5s, INP < 200ms, CLS < 0.1.", f);
    } else {
      C.info("performance", "cwv", "No real-user Core Web Vitals yet", "Chrome UX Report has no field data for this URL (common for smaller sites). Lab data is used instead.");
      const lcp = psMobile.lab.lcp?.value;
      if (lcp != null) {
        const st = lcp <= 2500 ? "pass" : lcp <= 4000 ? "warn" : "fail";
        C.add("performance", "lcp-lab", "Largest Contentful Paint (lab)", st, "high", `${(lcp / 1000).toFixed(1)}s on simulated mobile.`, st === "pass" ? "" : "Optimise the hero image (WebP, preload, correct size) and reduce render-blocking resources.", lcp);
      }
      const cls = psMobile.lab.cls?.value;
      if (cls != null) {
        const st = cls <= 0.1 ? "pass" : cls <= 0.25 ? "warn" : "fail";
        C.add("performance", "cls-lab", "Layout shift (lab CLS)", st, "medium", `CLS ${cls.toFixed(3)}.`, st === "pass" ? "" : "Reserve space for images, ads and embeds; avoid inserting content above existing content.", cls);
      }
    }
    if (psMobile.scores.accessibility != null && psMobile.scores.accessibility < 80) C.warn("onpage", "a11y", "Accessibility issues", "low", `Lighthouse accessibility ${psMobile.scores.accessibility}/100.`, "Fix contrast, labels and alt text; accessible sites tend to rank and convert better.");
  } else if (withPageSpeed) {
    C.info("performance", "ps-mobile", "PageSpeed data unavailable", /quota/i.test(psMobile?.error || "") ? "Google's free PageSpeed quota is used up. Add a free PAGESPEED_API_KEY on the server for reliable speed data." : psMobile?.error || "Skipped.");
  }

  const checks = C.list;
  const scores = score(checks);
  const counts = { pass: 0, warn: 0, fail: 0, info: 0 };
  checks.forEach((c) => counts[c.status]++);

  return {
    url: startUrl.href,
    finalUrl: final.href,
    fetchedAt: new Date().toISOString(),
    score: scores.overall,
    grade: grade(scores.overall),
    categories: scores.categories,
    counts,
    checks,
    page: {
      title,
      description: desc,
      h1: h1s,
      headings: headings.slice(0, 60),
      lang: lang || null,
      canonical: canonical || null,
      wordCount,
      images: imgs.length,
      internalLinks: internal.length,
      externalLinks: external.length,
      schemaTypes: [...types],
      og: { title: og("title") || null, description: og("description") || null, image: og("image") || null },
      favicon: $('link[rel~="icon"]').attr("href") ? new URL($('link[rel~="icon"]').attr("href"), final).href : `${origin}/favicon.ico`,
      host: final.host,
      breadcrumb: [final.host, ...final.pathname.split("/").filter(Boolean)].join(" › "),
      topTerms: terms,
      textSample: mainText.slice(0, 6000),
      ttfbMs: ttfb,
      htmlKb,
    },
    pagespeed: { mobile: psMobile, desktop: psDesktop },
    keyword: keyword || null,
  };
}

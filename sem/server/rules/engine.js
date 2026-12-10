// "Smart templates" mode: everything the AI does, done with rules and templates, so the tool
// works with no API key. Output has the same shape as the AI schemas, so the UI and exports
// don't care which mode produced it. Quality is lower than AI mode (and English only),
// which the UI says clearly.
import { topTerms } from "../seo/text.js";
import { LIMITS, fits } from "../sem/limits.js";

/* ───────── helpers ───────── */
const uniq = (a) => [...new Map(a.filter(Boolean).map((x) => [String(x).toLowerCase().trim(), String(x).trim()])).values()];
const title = (s) => String(s).replace(/\s+/g, " ").trim().replace(/\b\p{Ll}/gu, (c) => c.toUpperCase());
const fit = (list, limit) => uniq(list.map((x) => String(x).replace(/\s+/g, " ").trim())).filter((x) => x && fits(x, limit));
const clip = (s, n) => {
  s = String(s || "").replace(/\s+/g, " ").trim();
  if ([...s].length <= n) return s;
  const cut = [...s].slice(0, n - 1).join("");
  return cut.slice(0, Math.max(cut.lastIndexOf(" "), n * 0.6)).replace(/[,;:\-–|]+$/, "") + "…";
};
const pad = (list, fillers, n) => uniq([...list, ...fillers]).slice(0, n);

const CITIES = ["Chennai", "Coimbatore", "Madurai", "Tiruchirappalli", "Trichy", "Salem", "Tirunelveli", "Erode", "Vellore", "Thoothukudi", "Tiruppur", "Pondicherry", "Puducherry", "Kanchipuram", "Thanjavur", "Nagercoil", "Hosur", "Bengaluru", "Bangalore", "Hyderabad", "Mumbai", "Delhi", "New Delhi", "Pune", "Kolkata", "Kochi", "Ahmedabad", "Jaipur", "Dubai", "Singapore", "London", "Kuala Lumpur", "Colombo"];

// Category guess → interests, typical INR CPC range, conversion range.
const CATEGORIES = [
  { re: /restaurant|food|biryani|cafe|bakery|cake|catering|menu|dine/i, name: "Food & restaurants", interests: ["Food", "Restaurants", "Fast food", "Cooking"], cpc: [5, 20], cr: [4, 10] },
  { re: /clinic|hospital|doctor|dental|health|physio|ayurved|skin|hair/i, name: "Healthcare", interests: ["Health and wellness", "Physical fitness", "Medicine"], cpc: [15, 60], cr: [3, 8] },
  { re: /school|course|class|training|academy|tuition|coaching|learn|institute/i, name: "Education & training", interests: ["Education", "Online learning", "Higher education"], cpc: [10, 40], cr: [3, 9] },
  { re: /real estate|property|plots?|villa|apartment|flat|builder|construction/i, name: "Real estate", interests: ["Real estate", "Property", "Home improvement"], cpc: [20, 80], cr: [1, 4] },
  { re: /software|saas|app|platform|crm|erp|cloud|ai\b|automation|developer/i, name: "Software & technology", interests: ["Technology", "Software", "Small business", "Entrepreneurship"], cpc: [25, 120], cr: [2, 6] },
  { re: /shop|store|buy|cart|fashion|saree|jewell?ery|clothing|product|price/i, name: "E-commerce & retail", interests: ["Online shopping", "Shopping", "Fashion"], cpc: [5, 25], cr: [1.5, 4] },
  { re: /travel|tour|holiday|hotel|resort|trip|package/i, name: "Travel & hospitality", interests: ["Travel", "Vacations", "Hotels"], cpc: [10, 45], cr: [1.5, 5] },
  { re: /insurance|loan|finance|bank|tax|account|invest|mutual fund/i, name: "Finance & insurance", interests: ["Personal finance", "Investment", "Insurance"], cpc: [30, 150], cr: [2, 6] },
  { re: /salon|spa|beauty|makeup|bridal|wedding|photograph|event/i, name: "Beauty & events", interests: ["Beauty", "Weddings", "Photography"], cpc: [8, 30], cr: [3, 8] },
  { re: /farm|agri|seed|fertili[sz]er|organic|tractor|crop/i, name: "Agriculture", interests: ["Agriculture", "Organic farming", "Gardening"], cpc: [4, 18], cr: [2, 6] },
];
const DEFAULT_CAT = { name: "Local services", interests: ["Small business", "Shopping", "Family"], cpc: [10, 40], cr: [2, 6] };
// Rough INR conversion so estimates make sense in other currencies.
const PER_INR = { INR: 1, USD: 1 / 85, AED: 1 / 23, GBP: 1 / 108, EUR: 1 / 92, SGD: 1 / 64, MYR: 1 / 19, LKR: 3.5 };

// Pick the category with the most keyword hits (a "cake baking course" is education, not a restaurant).
function category(text) {
  let best = DEFAULT_CAT;
  let bestN = 0;
  for (const c of CATEGORIES) {
    const n = (String(text).match(new RegExp(c.re.source, "gi")) || []).length;
    if (n > bestN) [best, bestN] = [c, n];
  }
  return best;
}
function cities(text) {
  return uniq(CITIES.filter((c) => new RegExp(`\\b${c}\\b`, "i").test(text)));
}
function brandFrom(snap) {
  if (snap.siteName) return snap.siteName;
  const parts = String(snap.title || "").split(/\s[|\-–—:·]\s/).map((s) => s.trim()).filter(Boolean);
  const short = parts.filter((p) => p.split(" ").length <= 4);
  if (short.length) return short[short.length - 1];
  try {
    const h = new URL(snap.url).hostname.replace(/^www\./, "").split(".")[0];
    return title(h.replace(/[-_]/g, " "));
  } catch {
    return "Our business";
  }
}
// Sentences that sound like selling points.
function uspsFrom(text) {
  const sentences = String(text).split(/(?<=[.!?])\s+|\s{2,}|\s[•|·]\s/).map((s) => s.trim()).filter((s) => s.length > 8 && s.length < 90);
  const hits = sentences.filter((s) => /\b(free|\d+\s?%|\d+\+?\s?(years?|yrs|customers|clients|students|projects)|certified|guarantee|warranty|award|trusted|same[- ]day|24\s?[x/]\s?7|delivery|eco|organic|handmade|expert|licensed|no hidden|affordable|lowest|fast)\b/i.test(s));
  return uniq(hits.map((s) => s.replace(/[.!]+$/, ""))).slice(0, 6);
}
// Boilerplate words from footers and menus that make useless keywords.
const JUNK = /\b(trademarks?|copyright|rights|reserved|privacy|cookies?|policy|terms|login|sign in|menu|footer|subscribe|newsletter|sitemap|powered|foundation|partners?|supported|proudly|skip|toggle|click|read more)\b/i;

function seedKeywords(snap, extra = []) {
  const brandWords = new Set(brandFrom(snap).toLowerCase().split(/\s+/));
  const clean = (list) => list.filter((p) => !JUNK.test(p) && !p.split(" ").every((w) => brandWords.has(w)) && p.length > 3);
  // Title, H1 and headings say what the page is about; count them twice so they outrank body text.
  const strong = [snap.title, ...(snap.h1 || []), ...(snap.headings || []).slice(0, 12)].join(". ");
  const t = topTerms(`${strong}. ${strong}. ${snap.description || ""}`, 20);
  t.phrases = t.phrases.filter((x) => x.count >= 2 && strong.toLowerCase().includes(x.term));
  const body = topTerms((snap.text || "").slice(0, 4000), 20);
  const strongWords = new Set(t.single.map((x) => x.term));
  const bodyPhrases = body.phrases.filter((x) => x.count >= 3 && x.term.split(" ").some((w) => strongWords.has(w))).map((x) => x.term);
  return uniq([...extra, ...clean(t.phrases.map((x) => x.term)), ...clean(bodyPhrases), ...clean(t.single.map((x) => x.term))]).slice(0, 12);
}

/* ═════════ SEO fix plan ═════════ */
export function seoAdvice(audit) {
  const p = audit.page;
  const brand = p.siteName || p.og?.title?.split(/[|\-–]/).pop()?.trim() || p.host.replace(/^www\./, "");
  const kw = audit.keyword || p.topTerms.phrases[0]?.term || p.topTerms.single[0]?.term || p.h1[0] || brand;
  const city = cities(p.textSample)[0];
  const issues = audit.checks.filter((c) => c.status === "fail" || c.status === "warn");
  const rank = { high: 0, medium: 1, low: 2 };
  issues.sort((a, b) => (a.status === "fail" ? 0 : 1) - (b.status === "fail" ? 0 : 1) || rank[a.impact] - rank[b.impact]);

  const titleOptions = fit([
    `${title(kw)}${city ? " in " + city : ""} | ${brand}`,
    `${title(kw)}: ${p.h1[0] && p.h1[0].length < 40 ? p.h1[0] : "Trusted Experts"} | ${brand}`,
    `Best ${title(kw)}${city ? " in " + city : ""} – ${brand}`,
    `${brand} | ${title(kw)}`,
    `${title(kw)} | ${brand}`,
  ], 60).slice(0, 3);
  const descBase = p.description || p.og?.description || p.textSample.slice(0, 200);
  const descriptionOptions = fit([
    clip(`${title(kw)}${city ? " in " + city : ""} from ${brand}. ${clip(descBase, 90)} Contact us today.`, 158),
    clip(`Looking for ${kw}? ${brand} ${city ? "in " + city + " " : ""}helps you get it done right. ${clip(descBase, 70)} Call or WhatsApp now.`, 158),
    clip(`${clip(descBase, 110)} Explore ${brand} and get started today.`, 158),
  ], 158);

  const snippets = {
    title: `<title>${titleOptions[0] || clip(kw + " | " + brand, 60)}</title>`,
    description: `<meta name="description" content="${descriptionOptions[0] || ""}">`,
    canonical: `<link rel="canonical" href="${audit.finalUrl}">`,
    viewport: '<meta name="viewport" content="width=device-width, initial-scale=1">',
    og: `<meta property="og:title" content="${titleOptions[0] || brand}">\n<meta property="og:description" content="${descriptionOptions[0] || ""}">\n<meta property="og:image" content="https://${p.host}/og-image.jpg">\n<meta property="og:url" content="${audit.finalUrl}">`,
    twitter: '<meta name="twitter:card" content="summary_large_image">',
    lang: '<html lang="en">',
    h1: `<h1>${title(kw)}${city ? " in " + city : ""}</h1>`,
    favicon: '<link rel="icon" href="/favicon.ico">',
  };
  const codeFor = (c) => snippets[{ title: "title", description: "description", canonical: "canonical", viewport: "viewport", og: "og", twitter: "twitter", lang: "lang", h1: "h1", favicon: "favicon" }[c.id]] || "";
  const effortFor = (c) => (["title", "description", "canonical", "viewport", "og", "twitter", "lang", "favicon", "h1", "sitemap-in-robots", "robots-txt", "llms-txt", "website", "org"].includes(c.id) ? "quick" : ["word-count", "faq", "eeat", "ps-mobile", "cwv", "lcp-lab", "ttfb"].includes(c.id) ? "big" : "medium");

  const jsonLd = {
    "@context": "https://schema.org",
    "@type": /clinic|shop|store|restaurant|salon|school|academy/i.test(p.textSample) ? "LocalBusiness" : "Organization",
    name: brand,
    url: `https://${p.host}/`,
    ...(p.og?.image ? { image: p.og.image } : {}),
    ...(p.description ? { description: p.description } : {}),
    ...(city ? { address: { "@type": "PostalAddress", addressLocality: city, addressCountry: "IN" } } : {}),
  };

  const mods = ["best", "near me", "price", "online", city ? "in " + city.toLowerCase() : "services"];
  const bases = uniq([kw, ...p.topTerms.phrases.slice(0, 4).map((t) => t.term)]).slice(0, 4);
  const keywordOpportunities = uniq(bases.flatMap((b) => mods.slice(0, 3).map((m) => (m === "near me" || m.startsWith("in ") ? `${b} ${m}` : `${m} ${b}`)))).slice(0, 10).map((k) => ({
    keyword: k,
    intent: /near me|\bin [a-z]/.test(k) ? "local" : /price|online/.test(k) ? "transactional" : "commercial",
    why: "Built from the main phrases on your page plus common buyer modifiers. Check volume in Google Keyword Planner.",
  }));

  return {
    summary: `Score ${audit.score}/100 (grade ${audit.grade}). ${audit.counts.fail} critical problems and ${audit.counts.warn} warnings were found. ${issues[0] ? `Start with "${issues[0].title.toLowerCase()}"` : "Nothing urgent"}${issues[1] ? `, then "${issues[1].title.toLowerCase()}"` : ""}. This plan was made with built-in rules (no AI key yet), so the wording is generic: edit it to sound like you.`,
    priorityActions: issues.slice(0, 10).map((c) => ({ title: c.title, why: c.detail, how: c.fix || "See the finding below for details.", impact: c.impact === "low" && c.status === "fail" ? "medium" : c.impact, effort: effortFor(c), code: codeFor(c) })),
    titleOptions: titleOptions.length ? titleOptions : [clip(`${brand} | ${kw}`, 60)],
    descriptionOptions: descriptionOptions.length ? descriptionOptions : [clip(descBase, 158)],
    h1Suggestion: `${title(kw)}${city ? " in " + city : ""}`,
    jsonLd: `<script type="application/ld+json">\n${JSON.stringify(jsonLd, null, 2)}\n</script>`,
    keywordOpportunities,
    contentIdeas: bases.slice(0, 5).map((b, i) => [
      { title: `${title(b)}: a complete beginner's guide`, targetKeyword: b, format: "Long-form guide" },
      { title: `How much does ${b} cost in ${city || "India"}?`, targetKeyword: `${b} price`, format: "Pricing page / blog" },
      { title: `${title(b)}: 7 mistakes to avoid`, targetKeyword: `${b} tips`, format: "Blog + short video" },
      { title: `${brand} vs alternatives for ${b}`, targetKeyword: `best ${b}`, format: "Comparison page" },
      { title: `${title(b)} FAQ: your questions answered`, targetKeyword: `${b} questions`, format: "FAQ page" },
    ][i]),
    faq: [
      { q: `What does ${brand} offer?`, a: clip(p.description || p.textSample, 200) },
      { q: `How much does ${kw} cost?`, a: "Add your price range or starting price here. Clear pricing builds trust and gets quoted by AI answers." },
      { q: `Do you serve ${city || "my area"}?`, a: `Add the areas you serve${city ? ", e.g. " + city + " and nearby" : ""}.` },
      { q: `How do I get started with ${brand}?`, a: "Explain the first step: call, WhatsApp, book online or visit." },
    ],
  };
}

/* ═════════ Ad brief ═════════ */
export function brief(snap, { notes = "", country = "India" } = {}) {
  const all = [snap.title, snap.description, ...(snap.h1 || []), ...(snap.headings || []), snap.text, notes].join(" ");
  const cat = category(all);
  const brand = brandFrom(snap);
  const locs = uniq([...cities(notes), ...cities(all)]).slice(0, 4);
  const goal = /add to cart|buy now|shop now|checkout|cart/i.test(all) ? "sales" : snap.forms > 0 ? "leads" : snap.phone || snap.whatsapp ? "calls" : "leads";
  const price = uniq(all.match(/(₹|\brs\.?|\binr|\$|\baed|£|€)\s?\d[\d,]*(\.\d+)?(\s?(\/-|per \w+|onwards))?/gi) || []).slice(0, 3);
  return {
    businessName: brand,
    offering: clip(snap.description || (snap.h1 || [])[0] || snap.title, 160),
    category: cat.name,
    usps: uspsFrom(snap.text).length ? uspsFrom(snap.text) : ["Add your top selling point", "Add what makes you different"],
    targetAudience: `People ${locs.length ? "in " + locs.join(", ") : "in " + country} looking for ${cat.name.toLowerCase()}`,
    locations: locs.length ? locs : [country],
    tone: "Friendly and trustworthy",
    primaryGoal: goal,
    competitors: [],
    priceSignals: price.join(", "),
    seedKeywords: seedKeywords(snap),
  };
}

/* ═════════ Google Search plan ═════════ */
const GENERIC_HEADLINES = ["Call Us Today", "Get a Free Quote", "Enquire Now", "Book Online Today", "Trusted Local Experts", "Fast & Friendly Service", "Quality You Can Trust", "Talk to Our Team", "Affordable Pricing", "Visit Our Website", "Get Started Today", "Message Us on WhatsApp", "Serving Customers Daily", "Honest, Clear Pricing"];
const GOAL_CTA = { leads: "Get a Free Quote", sales: "Shop Now", calls: "Call Us Today", store_visits: "Visit Us Today", app_installs: "Download the App", awareness: "Learn More", traffic: "Learn More" };

const realUsps = (b) => b.usps.filter((u) => !/^Add /i.test(u));

export function google(b, s) {
  const city = b.locations.find((l) => CITIES.includes(title(l))) || "";
  const seeds = uniq(b.seedKeywords).slice(0, 4);
  const groups = (seeds.length ? seeds : [b.category]).map((seed) => {
    const kw = seed.toLowerCase();
    const keywords = [
      { text: kw, match: "phrase", intent: "commercial", priority: "high" },
      { text: city ? `${kw} in ${city.toLowerCase()}` : `${kw} services`, match: "exact", intent: city ? "local" : "commercial", priority: "high" },
      { text: `${kw} near me`, match: "phrase", intent: "local", priority: "medium" },
      { text: `best ${kw}`, match: "phrase", intent: "commercial", priority: "medium" },
      { text: `${kw} price`, match: "phrase", intent: "transactional", priority: "medium" },
      { text: `${kw} online`, match: "broad", intent: "transactional", priority: "low" },
    ].map((k) => ({ ...k, estCpcBand: k.priority === "high" ? "medium" : "low" }));
    const T = title(kw);
    const headlines = pad(
      fit([T, city && `${T} in ${city}`, `Best ${T}`, `${T} Near You`, b.businessName, `${T} Experts`, GOAL_CTA[b.primaryGoal], ...realUsps(b).map(title), `${T} at Great Prices`, `Top Rated ${T}`, city && `Serving ${city}`], LIMITS.headline),
      fit(GENERIC_HEADLINES, LIMITS.headline),
      15
    );
    const descriptions = pad(
      fit([
        clip(`${b.businessName}: ${b.offering}`, LIMITS.description),
        clip(`Looking for ${kw}${city ? " in " + city : ""}? ${realUsps(b)[0] ? realUsps(b)[0] + ". " : ""}${GOAL_CTA[b.primaryGoal]}.`, LIMITS.description),
        clip(`${realUsps(b).slice(0, 2).join(". ") || "Friendly, experienced team"}. Contact ${b.businessName} today.`, LIMITS.description),
        clip(`Clear pricing, quick replies and real support. ${GOAL_CTA[b.primaryGoal]} in minutes.`, LIMITS.description),
      ], LIMITS.description),
      ["Friendly team, clear pricing and fast replies. Get in touch today.", "Trusted by local customers. Call, WhatsApp or enquire online now."],
      4
    );
    const words = kw.split(/\s+/);
    return { name: title(kw).slice(0, 60), theme: `Searches about "${kw}"`, keywords, negatives: [], headlines, descriptions, path1: words[0] || "info", path2: words[1] || (city || "").toLowerCase() };
  });
  return {
    campaignName: `Search | ${b.businessName} | ${b.locations[0] || "All"}`.slice(0, 80),
    bidStrategy: "Maximize clicks for the first 2 weeks, then Maximize conversions once tracking records conversions",
    adGroups: groups,
    campaignNegatives: ["free", "jobs", "job", "salary", "careers", "internship", "pdf", "download", "diy", "how to make", "wikipedia", "meaning", "second hand", "used", "cheap"],
    sitelinks: [
      { text: "Contact Us", line1: "Call, WhatsApp or email", line2: "Quick replies from our team", path: "/contact" },
      { text: "About Us", line1: `Meet ${clip(b.businessName, 26)}`, line2: "Our story and experience", path: "/about" },
      { text: "Our Services", line1: clip(b.category, 35), line2: "See everything we offer", path: "/" },
      { text: "Pricing", line1: "Clear, honest pricing", line2: "No hidden charges", path: "/pricing" },
    ].map((x) => ({ ...x, line1: clip(x.line1, LIMITS.sitelinkLine), line2: clip(x.line2, LIMITS.sitelinkLine) })),
    callouts: pad(fit(realUsps(b).map(title), LIMITS.callout), ["Quick Response", "Experienced Team", "Clear Pricing", "Customer Support", "Trusted Locally"], 8),
    snippet: { header: "Service catalog", values: pad(fit(seeds.map(title), LIMITS.snippet), ["Consultation", "Support"], 4) },
    pmax: {
      headlines: fit([b.businessName, ...seeds.map(title), GOAL_CTA[b.primaryGoal]], LIMITS.headline).slice(0, 5),
      longHeadlines: fit([clip(`${b.businessName}: ${b.offering}`, LIMITS.pmaxLong), clip(`${title(seeds[0] || b.category)}${city ? " in " + city : ""}. ${GOAL_CTA[b.primaryGoal]} today`, LIMITS.pmaxLong)], LIMITS.pmaxLong),
      descriptions: fit([clip(b.offering, 60), clip(`${realUsps(b).slice(0, 2).join(". ") || b.businessName}. ${GOAL_CTA[b.primaryGoal]}.`, LIMITS.description)], LIMITS.description),
      imageIdeas: ["Your real team or shop front (people trust real faces)", "Product or service in use, close-up", "Happy customer with a short quote", "Simple offer card with your logo"],
      audienceSignals: [`Custom segment: people searching ${seeds.slice(0, 3).join(", ")}`, "Your website visitors", "Your customer list (upload)"],
    },
  };
}

/* ═════════ Meta plan ═════════ */
const META_OBJ = { leads: "OUTCOME_LEADS", sales: "OUTCOME_SALES", calls: "OUTCOME_LEADS", store_visits: "OUTCOME_AWARENESS", app_installs: "OUTCOME_APP_PROMOTION", awareness: "OUTCOME_AWARENESS", traffic: "OUTCOME_TRAFFIC" };
const META_CTA = { leads: "GET_QUOTE", sales: "SHOP_NOW", calls: "CALL_NOW", store_visits: "LEARN_MORE", app_installs: "DOWNLOAD", awareness: "LEARN_MORE", traffic: "LEARN_MORE" };

export function meta(b) {
  const cat = CATEGORIES.find((c) => c.name === b.category) || DEFAULT_CAT;
  const kw = b.seedKeywords[0] || b.category.toLowerCase();
  const usp = realUsps(b)[0] || "Trusted by local customers";
  const head = (s) => clip(s, LIMITS.metaHeadline);
  return {
    campaignName: `${b.primaryGoal === "sales" ? "Sales" : "Leads"} | ${b.businessName} | ${b.locations[0] || "All"}`.slice(0, 80),
    objective: META_OBJ[b.primaryGoal] || "OUTCOME_LEADS",
    whyObjective: "Chosen from your main goal. Leads objective with an instant form or WhatsApp works well for small budgets in India.",
    adSets: [
      { name: `Broad | ${b.locations[0] || "All"} | 22-55`, type: "broad", ageMin: 22, ageMax: 55, gender: "all", locations: b.locations, interests: [], notes: "No interests: let Meta's Advantage+ audience find buyers. Usually the cheapest once the pixel has data.", budgetShare: 50 },
      { name: `Interests | ${cat.name}`, type: "interest", ageMin: 22, ageMax: 55, gender: "all", locations: b.locations, interests: cat.interests, notes: "Add these interests in Ads Manager (search each name). Good for the first 1-2 weeks while the pixel learns.", budgetShare: 30 },
      { name: "Retargeting | Website + Instagram engagers 30d", type: "retargeting", ageMin: 18, ageMax: 65, gender: "all", locations: b.locations, interests: [], notes: "Custom audience: website visitors (needs Meta Pixel) plus people who engaged with your Instagram/Facebook in 30 days.", budgetShare: 20 },
    ],
    ads: [
      { name: "Problem → solution", angle: "Pain point", primaryText: `Still searching for the right ${kw}? ${b.businessName} makes it simple. ${usp}.`, headline: head(title(kw) + " Made Simple"), description: clip(GOAL_CTA[b.primaryGoal], LIMITS.metaDescription), cta: META_CTA[b.primaryGoal], format: "reel", creativeBrief: "First 3 seconds: the problem your customer feels. Then your product/service solving it. End with logo and offer." },
      { name: "Offer", angle: "Offer", primaryText: `${b.priceSignals ? "Starting at " + b.priceSignals.split(",")[0] + ". " : ""}${b.offering} Limited slots this month.`, headline: head(b.priceSignals ? "Prices From " + b.priceSignals.split(",")[0] : "Special Offer This Month"), description: "Limited time", cta: META_CTA[b.primaryGoal], format: "single_image", creativeBrief: "Clean image with the offer in large text (under 20% of the image), your logo, bright background." },
      { name: "Social proof", angle: "Trust", primaryText: `Why customers choose ${b.businessName}: ${realUsps(b).slice(0, 3).join(" · ") || "quality, care and quick replies"}.`, headline: head(`Trusted ${title(kw)}`), description: "See why", cta: "LEARN_MORE", format: "carousel", creativeBrief: "Carousel: 1 customer review per card, real photos, last card = call to action." },
      { name: "Behind the scenes", angle: "Authenticity", primaryText: `Meet the team behind ${b.businessName}. Real people, real work${b.locations[0] ? ", right here in " + b.locations[0] : ""}.`, headline: head(`Meet ${b.businessName}`), description: "Say hello", cta: b.primaryGoal === "calls" ? "CALL_NOW" : "WHATSAPP_MESSAGE", format: "video", creativeBrief: "Phone-shot vertical video, 15-20s, founder talking to camera, subtitles on." },
    ],
    placementsAdvice: "Use Advantage+ placements. Make every creative vertical (9:16) first; Reels and Stories are usually cheapest in India.",
  };
}

/* ═════════ Strategy, budget, landing page ═════════ */
export function strategy(b, s, snap) {
  const cat = CATEGORIES.find((c) => c.name === b.category) || DEFAULT_CAT;
  const rate = PER_INR[s.currency] ?? 1;
  const round = (n) => (n >= 10 ? Math.round(n) : Math.round(n * 100) / 100);
  const hasG = s.channels.includes("google");
  const hasM = s.channels.includes("meta");
  const gShare = hasG && hasM ? (b.primaryGoal === "awareness" ? 30 : b.primaryGoal === "sales" ? 55 : 60) : hasG ? 100 : 0;
  const split = [];
  if (hasG) split.push({ channel: "Google Search", percent: gShare, why: "Reaches people already searching for what you sell, so intent is highest." });
  if (hasM) split.push({ channel: "Meta (Facebook + Instagram)", percent: 100 - gShare, why: "Creates demand and retargets visitors; cheaper reach with good creatives." });

  let lp = 70;
  const strengths = [];
  const issues = [];
  if (snap) {
    if ((snap.h1 || []).length) strengths.push("Has a clear main heading");
    else { lp -= 12; issues.push({ issue: "No main heading (H1)", fix: "Add a headline that repeats what the ad promises.", impact: "high" }); }
    if (snap.forms > 0) strengths.push("Has an enquiry form");
    else if (b.primaryGoal === "leads") { lp -= 15; issues.push({ issue: "No form on the page", fix: "Add a short form (name, phone, need) above the fold.", impact: "high" }); }
    if (snap.whatsapp) strengths.push("WhatsApp contact available");
    else { lp -= 6; issues.push({ issue: "No WhatsApp button", fix: "Add a floating WhatsApp button (wa.me link). Indian users often prefer it to forms.", impact: "medium" }); }
    if (snap.phone) strengths.push("Click-to-call number");
    else { lp -= 6; issues.push({ issue: "No click-to-call link", fix: "Make your phone number a tel: link.", impact: "medium" }); }
    if (!b.priceSignals) { lp -= 5; issues.push({ issue: "No price or offer visible", fix: "Show a starting price or offer; it filters out window-shoppers and lifts conversion.", impact: "medium" }); }
    else strengths.push("Prices / offers visible");
    if (!b.usps.length || /^Add /.test(b.usps[0])) { lp -= 5; issues.push({ issue: "Selling points are hard to find", fix: "Add 3-4 bullet points near the top on why customers choose you.", impact: "medium" }); }
  }
  lp = Math.max(20, Math.min(95, lp));
  return {
    budgetSplit: split,
    estimates: { cpcLow: round(cat.cpc[0] * rate), cpcHigh: round(cat.cpc[1] * rate), convRateLowPct: cat.cr[0], convRateHighPct: cat.cr[1], assumptions: `Rule-of-thumb ranges for ${cat.name.toLowerCase()} in India, not live auction data. Check Google Keyword Planner for real bids.` },
    rollout: [
      { period: "Week 1", focus: "Tracking + Search", actions: ["Install Google Analytics 4, Google tag and Meta Pixel", "Set up conversion tracking and test it with a real enquiry", "Launch Google Search at about 50% of the daily budget"] },
      { period: "Week 2", focus: "Clean up + Meta", actions: ["Check the Search terms report daily and add negatives", "Pause keywords with spend but no clicks", "Launch Meta broad and interest ad sets"] },
      { period: "Weeks 3-4", focus: "Optimise", actions: ["Move budget to the best ad groups and ad sets", "Replace the weakest Meta creative", "Start retargeting once you have 1,000+ visitors"] },
      { period: "Month 2", focus: "Scale", actions: ["Switch Google to Maximize conversions (needs 15+ conversions/month)", "Raise budget 20% at a time on winners", "Test Performance Max with your best assets"] },
    ],
    landingPage: {
      messageMatchScore: lp,
      strengths: strengths.length ? strengths : ["Page loads and is reachable"],
      issues: issues.length ? issues : [{ issue: "Make the ad promise and page headline match word-for-word", fix: "Use the ad group keyword in the page headline.", impact: "medium" }],
      headlineSuggestion: clip(`${title(b.seedKeywords[0] || b.category)}${b.locations[0] && b.locations[0] !== "India" ? " in " + b.locations[0] : ""}: ${b.usps[0] && !/^Add /.test(b.usps[0]) ? b.usps[0] : b.offering}`, 90),
      ctaSuggestion: GOAL_CTA[b.primaryGoal],
    },
    tracking: {
      conversions: [
        { name: b.primaryGoal === "sales" ? "Purchase" : "Enquiry form submitted", how: "Create a GA4 event (or use the thank-you page URL), mark it as a key event, import into Google Ads." },
        { name: "WhatsApp / call click", how: "In Google Tag Manager, add a click trigger on wa.me and tel: links and send it as a GA4 event." },
        { name: "Meta Pixel Lead", how: "Fire the Lead event on form submit, or use Meta instant forms." },
      ],
      utm: { google: "?utm_source=google&utm_medium=cpc&utm_campaign={campaignid}&utm_term={keyword}", meta: "?utm_source=meta&utm_medium=paid_social&utm_campaign={{campaign.name}}&utm_content={{ad.name}}" },
    },
    launchChecklist: [
      "Conversion tracking tested with a real enquiry",
      `Location targeting set to ${b.locations.join(", ")} ("presence" only, not "interest")`,
      "Google: Search partners and Display network switched off",
      "Daily budgets double-checked in Google Ads and Ads Manager",
      "Every ad read once for typos and wrong prices",
      "Landing page works on mobile and loads in under 3 seconds",
      "Negative keywords added",
      "Billing set up and a monthly spend limit set",
    ],
    risks: [
      "Broad match keywords without negatives can burn budget on irrelevant searches. Check search terms daily in week 1.",
      "Judging Meta ads in the first 2-3 days. Give each ad set at least 3-5 days.",
      "Sending traffic to a slow or generic home page instead of a focused landing page.",
      "Turning on Display or Search partners by accident (Google switches them on by default).",
    ],
  };
}

/* ═════════ rewrite ═════════ */
export function rewrite(text, limit, context = "") {
  const t = String(text).replace(/[.!]+$/, "").trim();
  const brand = String(context).split(":")[0].trim();
  const variants = fit([
    `${t} Today`,
    `Get ${t}`,
    `${t} – Book Now`,
    `Trusted ${t}`,
    `${t} Near You`,
    `Why Choose ${brand}?`,
    `Top Rated ${t}`,
    `${t}. Call Us`,
    `Try ${t} Now`,
    `${t} Made Easy`,
  ], limit);
  return pad(variants, fit(GENERIC_HEADLINES, limit), 5).slice(0, 5);
}

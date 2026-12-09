// Platform text limits. Google RSA: headline 30, description 90, path 15.
// Sitelink text 25, lines 35; callout 25; snippet value 25. Meta headline ~40, description ~30.
export const LIMITS = {
  headline: 30,
  description: 90,
  path: 15,
  sitelinkText: 25,
  sitelinkLine: 35,
  callout: 25,
  snippet: 25,
  pmaxLong: 90,
  metaHeadline: 40,
  metaDescription: 30,
  metaPrimary: 125,
};

// Google counts double-width (CJK) characters as 2; Tamil and Latin count as 1 per code point.
export const glen = (s) => [...String(s)].reduce((n, ch) => n + (/[ᄀ-ᅟ⺀-꓏가-힣豈-﫿︰-﹏＀-｠￠-￦]/.test(ch) ? 2 : 1), 0);

export const fits = (s, limit) => glen(s) <= limit;

/** Mark each text with its length and whether it fits, so the UI can show counters. */
export function annotate(list, limit) {
  return (list || []).map((text) => ({ text: String(text).trim(), len: glen(String(text).trim()), limit, ok: fits(String(text).trim(), limit) }));
}

export function cleanPath(p) {
  return String(p || "").replace(/\s+/g, "-").replace(/[^\p{L}\p{N}-]/gu, "").slice(0, LIMITS.path);
}

/** Annotate an AI Google plan in place with limit info. */
export function annotateGoogle(plan) {
  for (const g of plan.adGroups) {
    g.headlines = annotate(g.headlines, LIMITS.headline);
    g.descriptions = annotate(g.descriptions, LIMITS.description);
    g.path1 = cleanPath(g.path1);
    g.path2 = cleanPath(g.path2);
  }
  plan.callouts = annotate(plan.callouts, LIMITS.callout);
  plan.snippet.values = annotate(plan.snippet.values, LIMITS.snippet);
  plan.sitelinks = plan.sitelinks.map((s) => ({ ...s, ok: fits(s.text, LIMITS.sitelinkText) && fits(s.line1, LIMITS.sitelinkLine) && fits(s.line2, LIMITS.sitelinkLine) }));
  plan.pmax.headlines = annotate(plan.pmax.headlines, LIMITS.headline);
  plan.pmax.longHeadlines = annotate(plan.pmax.longHeadlines, LIMITS.pmaxLong);
  plan.pmax.descriptions = annotate(plan.pmax.descriptions, LIMITS.description);
  return plan;
}

export function annotateMeta(plan) {
  for (const a of plan.ads) {
    a.headlineOk = fits(a.headline, LIMITS.metaHeadline);
    a.descriptionOk = fits(a.description, LIMITS.metaDescription);
    a.primaryLen = glen(a.primaryText);
  }
  return plan;
}

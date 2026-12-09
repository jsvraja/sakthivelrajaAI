// Google PageSpeed Insights (Lighthouse + Chrome UX Report field data).
// Works without a key at low volume; set PAGESPEED_API_KEY for reliable use.
const ENDPOINT = "https://www.googleapis.com/pagespeedonline/v5/runPagespeed";

export async function pageSpeed(url, strategy = "mobile") {
  const qs = new URLSearchParams({ url, strategy });
  for (const c of ["performance", "accessibility", "best-practices", "seo"]) qs.append("category", c);
  if (process.env.PAGESPEED_API_KEY) qs.set("key", process.env.PAGESPEED_API_KEY);
  const ctrl = new AbortController();
  const t = setTimeout(() => ctrl.abort(), 60000);
  try {
    const res = await fetch(`${ENDPOINT}?${qs}`, { signal: ctrl.signal });
    if (!res.ok) {
      const msg = (await res.json().catch(() => ({})))?.error?.message;
      return { ok: false, strategy, error: msg || `PageSpeed returned ${res.status}` };
    }
    const data = await res.json();
    const lh = data.lighthouseResult || {};
    const cats = lh.categories || {};
    const audits = lh.audits || {};
    const field = data.loadingExperience?.metrics || {};
    const fieldMetric = (k) =>
      field[k] ? { value: field[k].percentile, rating: field[k].category?.toLowerCase() } : null;
    const lab = (k) => (audits[k] ? { value: audits[k].numericValue, display: audits[k].displayValue, score: audits[k].score } : null);
    const opportunities = Object.values(audits)
      .filter((a) => a.details?.type === "opportunity" && a.score !== null && a.score < 0.9)
      .map((a) => ({
        id: a.id,
        title: a.title,
        savingsMs: Math.round(a.details.overallSavingsMs || 0),
        savingsBytes: Math.round(a.details.overallSavingsBytes || 0),
        display: a.displayValue || "",
      }))
      .sort((a, b) => b.savingsMs - a.savingsMs)
      .slice(0, 8);
    return {
      ok: true,
      strategy,
      scores: Object.fromEntries(
        Object.entries(cats).map(([k, v]) => [k, v.score == null ? null : Math.round(v.score * 100)])
      ),
      field: {
        overall: data.loadingExperience?.overall_category?.toLowerCase() || null,
        lcp: fieldMetric("LARGEST_CONTENTFUL_PAINT_MS"),
        inp: fieldMetric("INTERACTION_TO_NEXT_PAINT"),
        cls: fieldMetric("CUMULATIVE_LAYOUT_SHIFT_SCORE"),
        fcp: fieldMetric("FIRST_CONTENTFUL_PAINT_MS"),
        ttfb: fieldMetric("EXPERIMENTAL_TIME_TO_FIRST_BYTE"),
      },
      lab: {
        lcp: lab("largest-contentful-paint"),
        cls: lab("cumulative-layout-shift"),
        tbt: lab("total-blocking-time"),
        fcp: lab("first-contentful-paint"),
        si: lab("speed-index"),
      },
      opportunities,
    };
  } catch (e) {
    return { ok: false, strategy, error: e.name === "AbortError" ? "PageSpeed timed out" : e.message };
  } finally {
    clearTimeout(t);
  }
}

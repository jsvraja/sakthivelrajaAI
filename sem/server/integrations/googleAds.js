// Google Ads API adapter (Phase 2). toOperations() is real and testable today;
// send() is intentionally not implemented until the developer token is approved.
const MATCH = { exact: "EXACT", phrase: "PHRASE", broad: "BROAD" };
const txt = (x) => (typeof x === "string" ? x : x?.text ?? "");

export function isConfigured() {
  return Boolean(process.env.GOOGLE_ADS_DEVELOPER_TOKEN && process.env.GOOGLE_ADS_CUSTOMER_ID && process.env.GOOGLE_ADS_REFRESH_TOKEN);
}

/** Maps a plan to Google Ads API mutate operations (resource names use temporary IDs). */
export function toOperations(plan, { capBudget = (x) => x } = {}) {
  const g = plan.google;
  if (!g) return [];
  const cid = process.env.GOOGLE_ADS_CUSTOMER_ID || "CUSTOMER_ID";
  const share = plan.strategy.budgetSplit.find((b) => /google|search/i.test(b.channel))?.percent ?? 100;
  const daily = capBudget(Math.round(((plan.settings.monthlyBudget * share) / 100) / 30.4));
  const ops = [
    { campaignBudgetOperation: { create: { resourceName: `customers/${cid}/campaignBudgets/-1`, name: `${g.campaignName} budget`, amountMicros: daily * 1_000_000, deliveryMethod: "STANDARD" } } },
    { campaignOperation: { create: { resourceName: `customers/${cid}/campaigns/-2`, name: g.campaignName, status: "PAUSED", advertisingChannelType: "SEARCH", campaignBudget: `customers/${cid}/campaignBudgets/-1`, maximizeConversions: {}, networkSettings: { targetGoogleSearch: true, targetSearchNetwork: false, targetContentNetwork: false } } } },
  ];
  g.adGroups.forEach((ag, i) => {
    const agRn = `customers/${cid}/adGroups/-${10 + i}`;
    ops.push({ adGroupOperation: { create: { resourceName: agRn, name: ag.name, campaign: `customers/${cid}/campaigns/-2`, status: "ENABLED", type: "SEARCH_STANDARD" } } });
    for (const k of ag.keywords) ops.push({ adGroupCriterionOperation: { create: { adGroup: agRn, status: "ENABLED", keyword: { text: k.text, matchType: MATCH[k.match] } } } });
    for (const n of ag.negatives) ops.push({ adGroupCriterionOperation: { create: { adGroup: agRn, negative: true, keyword: { text: n, matchType: "BROAD" } } } });
    ops.push({ adGroupAdOperation: { create: { adGroup: agRn, status: "ENABLED", ad: { finalUrls: [plan.settings.url], responsiveSearchAd: { headlines: ag.headlines.filter((h) => h.ok !== false).slice(0, 15).map((h) => ({ text: txt(h) })), descriptions: ag.descriptions.filter((d) => d.ok !== false).slice(0, 4).map((d) => ({ text: txt(d) })), path1: ag.path1, path2: ag.path2 } } } } });
  });
  for (const n of g.campaignNegatives) ops.push({ campaignCriterionOperation: { create: { campaign: `customers/${cid}/campaigns/-2`, negative: true, keyword: { text: n, matchType: "BROAD" } } } });
  return ops;
}

export async function send() {
  throw new Error("Google Ads API publishing arrives in Phase 2 (needs an approved developer token).");
}

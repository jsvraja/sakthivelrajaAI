// Meta Marketing API adapter (Phase 2). Same pattern as googleAds.js.
export function isConfigured() {
  return Boolean(process.env.META_ACCESS_TOKEN && process.env.META_AD_ACCOUNT_ID && process.env.META_PAGE_ID);
}

export function toOperations(plan, { capBudget = (x) => x } = {}) {
  const m = plan.meta;
  if (!m) return [];
  const share = plan.strategy.budgetSplit.find((b) => /meta|facebook|instagram/i.test(b.channel))?.percent ?? 100;
  const metaDaily = ((plan.settings.monthlyBudget * share) / 100) / 30.4;
  const ops = [{ endpoint: "campaigns", body: { name: m.campaignName, objective: m.objective, status: "PAUSED", special_ad_categories: [] } }];
  for (const s of m.adSets) {
    ops.push({
      endpoint: "adsets",
      body: {
        name: s.name,
        status: "PAUSED",
        daily_budget: Math.round(capBudget((metaDaily * s.budgetShare) / 100) * 100), // minor units
        billing_event: "IMPRESSIONS",
        targeting: { age_min: s.ageMin, age_max: s.ageMax, geo_locations: { countries_or_cities: s.locations }, interests_by_name: s.interests },
      },
    });
  }
  for (const a of m.ads) ops.push({ endpoint: "ads", body: { name: a.name, status: "PAUSED", creative: { title: a.headline, body: a.primaryText, link_description: a.description, call_to_action_type: a.cta, link: plan.settings.url } } });
  return ops;
}

export async function send() {
  throw new Error("Meta Marketing API publishing arrives in Phase 2.");
}

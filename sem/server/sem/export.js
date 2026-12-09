// Turns a plan into files the owner can upload by hand today (Phase 1),
// in the same shape the API integrations will push later (Phase 2).
// Everything is created PAUSED so nothing spends money until the owner reviews and enables it.
import { fits, LIMITS } from "./limits.js";

function csvCell(v) {
  const s = v == null ? "" : String(v);
  return /[",\n\r]/.test(s) ? `"${s.replace(/"/g, '""')}"` : s;
}
export function toCsv(headers, rows) {
  const lines = [headers.map(csvCell).join(",")];
  for (const r of rows) lines.push(headers.map((h) => csvCell(r[h])).join(","));
  return "﻿" + lines.join("\r\n") + "\r\n"; // BOM so Excel and Editor read Tamil correctly
}

const txt = (x) => (typeof x === "string" ? x : x?.text ?? "");
const okTexts = (list, limit) => (list || []).map(txt).filter((t) => t && fits(t, limit));

function googleBidStrategy(s = "") {
  if (/target cpa|tcpa/i.test(s)) return "Target CPA";
  if (/conversion value|roas/i.test(s)) return "Maximize conversion value";
  if (/maximi[sz]e conversions/i.test(s)) return "Maximize conversions";
  if (/manual/i.test(s)) return "Manual CPC";
  return "Maximize clicks";
}

const MATCH = { exact: "Exact", phrase: "Phrase", broad: "Broad" };

/** Google Ads Editor import (File → Import → From file). */
export function googleAdsEditorCsv(plan) {
  const g = plan.google;
  if (!g) return null;
  const url = plan.settings.url;
  const campaign = g.campaignName;
  const googleShare = plan.strategy.budgetSplit.find((b) => /google|search/i.test(b.channel))?.percent ?? 100;
  const daily = Math.max(1, Math.round(((plan.settings.monthlyBudget * googleShare) / 100) / 30.4));
  const H = [
    "Campaign", "Campaign Type", "Networks", "Budget", "Budget type", "Bid Strategy Type", "Campaign Status",
    "Ad Group", "Ad Group Status", "Keyword", "Criterion Type", "Status", "Final URL", "Ad type",
    ...Array.from({ length: 15 }, (_, i) => `Headline ${i + 1}`),
    ...Array.from({ length: 4 }, (_, i) => `Description ${i + 1}`),
    "Path 1", "Path 2", "Link Text", "Description Line 1", "Description Line 2", "Callout text",
  ];
  const rows = [];
  rows.push({ Campaign: campaign, "Campaign Type": "Search", Networks: "Google search", Budget: daily, "Budget type": "Daily", "Bid Strategy Type": googleBidStrategy(g.bidStrategy), "Campaign Status": "Paused" });
  for (const n of g.campaignNegatives) rows.push({ Campaign: campaign, Keyword: n, "Criterion Type": "Campaign Negative Broad", Status: "Enabled" });
  for (const ag of g.adGroups) {
    rows.push({ Campaign: campaign, "Ad Group": ag.name, "Ad Group Status": "Enabled" });
    for (const k of ag.keywords) rows.push({ Campaign: campaign, "Ad Group": ag.name, Keyword: k.text, "Criterion Type": MATCH[k.match] || "Phrase", Status: "Enabled", "Final URL": url });
    for (const n of ag.negatives) rows.push({ Campaign: campaign, "Ad Group": ag.name, Keyword: n, "Criterion Type": "Negative Broad", Status: "Enabled" });
    const hs = okTexts(ag.headlines, LIMITS.headline).slice(0, 15);
    const ds = okTexts(ag.descriptions, LIMITS.description).slice(0, 4);
    const ad = { Campaign: campaign, "Ad Group": ag.name, "Ad type": "Responsive search ad", Status: "Enabled", "Final URL": url, "Path 1": ag.path1, "Path 2": ag.path2 };
    hs.forEach((h, i) => (ad[`Headline ${i + 1}`] = h));
    ds.forEach((d, i) => (ad[`Description ${i + 1}`] = d));
    rows.push(ad);
  }
  const base = new URL(url);
  for (const s of g.sitelinks.filter((x) => x.ok !== false)) {
    let link = url;
    try { link = new URL(s.path || "/", base).href; } catch {}
    rows.push({ Campaign: campaign, "Link Text": s.text, "Description Line 1": s.line1, "Description Line 2": s.line2, "Final URL": link, Status: "Enabled" });
  }
  for (const c of okTexts(g.callouts, LIMITS.callout)) rows.push({ Campaign: campaign, "Callout text": c, Status: "Enabled" });
  return toCsv(H, rows);
}

/** Every keyword in one flat sheet: handy for Keyword Planner checks and for the owner. */
export function keywordsCsv(plan) {
  const g = plan.google;
  if (!g) return null;
  const H = ["Ad group", "Keyword", "Match type", "Intent", "Priority", "Est. CPC band (estimate)"];
  const rows = [];
  for (const ag of g.adGroups) for (const k of ag.keywords) rows.push({ "Ad group": ag.name, Keyword: k.text, "Match type": k.match, Intent: k.intent, Priority: k.priority, "Est. CPC band (estimate)": k.estCpcBand });
  for (const n of g.campaignNegatives) rows.push({ "Ad group": "(campaign)", Keyword: n, "Match type": "negative", Intent: "", Priority: "", "Est. CPC band (estimate)": "" });
  return toCsv(H, rows);
}

const META_OPT = {
  OUTCOME_LEADS: "LEAD_GENERATION",
  OUTCOME_SALES: "OFFSITE_CONVERSIONS",
  OUTCOME_TRAFFIC: "LINK_CLICKS",
  OUTCOME_AWARENESS: "REACH",
  OUTCOME_ENGAGEMENT: "POST_ENGAGEMENT",
  OUTCOME_APP_PROMOTION: "APP_INSTALLS",
};

/** Meta Ads Manager bulk import (Ads Manager → ⋯ → Import ads in bulk). Images are added in Ads Manager. */
export function metaBulkCsv(plan) {
  const m = plan.meta;
  if (!m) return null;
  const metaShare = plan.strategy.budgetSplit.find((b) => /meta|facebook|instagram/i.test(b.channel))?.percent ?? 100;
  const metaDaily = ((plan.settings.monthlyBudget * metaShare) / 100) / 30.4;
  const H = [
    "Campaign Name", "Campaign Status", "Campaign Objective", "Buying Type",
    "Ad Set Name", "Ad Set Run Status", "Ad Set Daily Budget", "Optimization Goal", "Billing Event",
    "Countries", "Gender", "Age Min", "Age Max",
    "Ad Name", "Ad Status", "Title", "Body", "Link Description", "Link", "Call to Action",
  ];
  const rows = [];
  const gender = { all: "", men: "Male", women: "Female" };
  for (const set of m.adSets) {
    const daily = Math.max(1, Math.round((metaDaily * (set.budgetShare || 100 / m.adSets.length)) / 100));
    for (const ad of m.ads) {
      rows.push({
        "Campaign Name": m.campaignName, "Campaign Status": "PAUSED", "Campaign Objective": m.objective, "Buying Type": "AUCTION",
        "Ad Set Name": set.name, "Ad Set Run Status": "PAUSED", "Ad Set Daily Budget": daily,
        "Optimization Goal": META_OPT[m.objective] || "LINK_CLICKS", "Billing Event": "IMPRESSIONS",
        Countries: set.locations.join(", "), Gender: gender[set.gender] ?? "", "Age Min": set.ageMin, "Age Max": set.ageMax,
        "Ad Name": `${set.name} | ${ad.name}`, "Ad Status": "PAUSED", Title: ad.headline, Body: ad.primaryText,
        "Link Description": ad.description, Link: plan.settings.url, "Call to Action": ad.cta,
      });
    }
  }
  return toCsv(H, rows);
}

/** Human-readable targeting sheet, since Meta's import needs interest IDs that only Ads Manager can look up. */
export function metaAudiencesCsv(plan) {
  const m = plan.meta;
  if (!m) return null;
  const H = ["Ad set", "Type", "Locations", "Age", "Gender", "Interests to add in Ads Manager", "How to build", "Budget share %"];
  return toCsv(H, m.adSets.map((s) => ({
    "Ad set": s.name, Type: s.type, Locations: s.locations.join("; "), Age: `${s.ageMin}-${s.ageMax}`, Gender: s.gender,
    "Interests to add in Ads Manager": s.interests.join("; "), "How to build": s.notes, "Budget share %": s.budgetShare,
  })));
}

export const EXPORTS = {
  "google-ads-editor": { fn: googleAdsEditorCsv, file: "google-ads-editor-import.csv" },
  keywords: { fn: keywordsCsv, file: "keywords.csv" },
  "meta-bulk": { fn: metaBulkCsv, file: "meta-ads-bulk-import.csv" },
  "meta-audiences": { fn: metaAudiencesCsv, file: "meta-audiences.csv" },
};

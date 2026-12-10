import * as cheerio from "cheerio";
import { safeFetch, normalizeUrl, UserError } from "../lib/safeFetch.js";
import { askJson, LANG_NOTE, aiMode } from "../ai/claude.js";
import * as rules from "../rules/engine.js";
import { Brief, GooglePlan, MetaPlan, Strategy } from "../ai/schemas.js";
import { annotateGoogle, annotateMeta } from "./limits.js";

const AD_LANG = {
  en: "Write all ad copy in English.",
  ta: "Write all ad copy in Tamil script (keep brand names in English).",
  tanglish: "Write ad copy in natural Tanglish (Tamil in English letters mixed with English) as used in Tamil Nadu social media.",
  bilingual: "Write roughly half the ad copy in English and half in Tamil script, so both can be A/B tested.",
};

/** Lightweight landing-page snapshot for the AI (no link checks or PageSpeed). */
export async function snapshot(url) {
  const page = await safeFetch(url);
  if (page.status >= 400) throw new UserError(`The page returned HTTP ${page.status}.`, 422);
  const $ = cheerio.load(page.body);
  const meta = {
    url: page.finalUrl,
    siteName: $('meta[property="og:site_name"]').attr("content") || "",
    title: $("title").first().text().trim(),
    description: $('meta[name="description"]').attr("content") || "",
    h1: $("h1").map((_, e) => $(e).text().trim()).get().slice(0, 3),
    headings: $("h2,h3").map((_, e) => $(e).text().replace(/\s+/g, " ").trim()).get().slice(0, 30),
    ctas: $("a,button").map((_, e) => $(e).text().replace(/\s+/g, " ").trim()).get().filter((t) => t && t.length < 40).slice(0, 40),
    forms: $("form").length,
    phone: $('a[href^="tel:"]').length > 0,
    whatsapp: $('a[href*="wa.me"],a[href*="whatsapp"]').length > 0,
    lang: $("html").attr("lang") || "",
  };
  $("script,style,noscript,svg,template").remove();
  $("br,p,div,li,h1,h2,h3,h4,h5,h6,td,a,button,span").append(" ");
  meta.text = $("body").text().replace(/\s+/g, " ").trim().slice(0, 8000);
  return meta;
}

const BRIEF_SYSTEM = `You are a performance-marketing strategist. From a landing page, write a crisp advertising brief.
Only state what the page supports; when you infer (audience, competitors), keep it plausible and modest.`;

export async function makeBrief({ url, notes = "", country = "India" }) {
  const snap = await snapshot(url);
  if (aiMode() === "rules") return { brief: rules.brief(snap, { notes, country }), snapshot: { ...snap, text: undefined }, source: "rules" };
  const brief = await askJson({
    system: BRIEF_SYSTEM,
    schema: Brief,
    effort: "low",
    prompt: `Landing page: ${snap.url}
Default target country: ${country}
Owner's notes: ${notes || "(none)"}
Title: ${snap.title}
Meta description: ${snap.description}
H1: ${snap.h1.join(" | ")}
Headings: ${snap.headings.join(" / ")}
Buttons/links: ${snap.ctas.join(" · ")}
Forms: ${snap.forms} · Phone link: ${snap.phone} · WhatsApp: ${snap.whatsapp}
Page text:
"""${snap.text}"""`,
  });
  return { brief, snapshot: { ...snap, text: undefined }, source: aiMode() };
}

function briefBlock(brief, s) {
  return `BUSINESS BRIEF
Name: ${brief.businessName}
Offer: ${brief.offering}
Category: ${brief.category}
USPs: ${brief.usps.join("; ")}
Audience: ${brief.targetAudience}
Locations: ${brief.locations.join(", ")}
Tone: ${brief.tone}
Goal: ${brief.primaryGoal}
Competitors: ${brief.competitors.join(", ") || "unknown"}
Price/offer signals: ${brief.priceSignals || "none"}
Seed keywords: ${brief.seedKeywords.join(", ")}

CAMPAIGN SETTINGS
Landing page: ${s.url}
Monthly budget: ${s.currency} ${s.monthlyBudget}
Channels: ${s.channels.join(", ")}
Extra instructions from owner: ${s.notes || "(none)"}`;
}

const GOOGLE_SYSTEM = `You are a Google Ads specialist who builds tightly themed Search campaigns (SKAG-lite: one theme per ad group).
Hard rules, because Google rejects violations:
- Every RSA headline <= 30 characters. Every description <= 90 characters. Paths <= 15 characters, no spaces.
- No exclamation mark in headlines, no ALL CAPS words except brand acronyms, no phone numbers in ad text.
- Include the core keyword in at least 3 headlines per ad group; include the brand once; include at least two clear calls to action and one offer/USP headline.
- Keywords must be what real people type, including Indian English phrasing and local modifiers ("near me", city names) where relevant.
- Negative keywords should block job seekers, free/DIY seekers, and irrelevant meanings.
Count characters carefully before answering.`;

const META_SYSTEM = `You are a Meta (Facebook + Instagram) ads strategist for Indian businesses.
Build a simple, budget-friendly structure: one campaign, 3-4 ad sets (always include one Broad/Advantage+ audience and one retargeting idea), 4-6 ads with distinct creative angles.
Headline <= 40 characters, description <= 30 characters, primary text hook in the first 125 characters. Follow Meta ad policies (no personal attributes like "Are you diabetic?", no before/after claims).`;

const STRATEGY_SYSTEM = `You are a paid-media planner. Plan budget, rollout, tracking and landing-page fixes for a small advertiser.
CPC and conversion-rate figures must be realistic industry-typical ranges for the given market and currency, and you must say they are estimates.
Protect the advertiser from wasting money: start small, learn, then scale.`;

export async function makePlan({ brief, settings, snapshot: snap }) {
  const s = {
    url: snap?.url || normalizeUrl(settings.url).href,
    monthlyBudget: Number(settings.monthlyBudget) || 30000,
    currency: settings.currency || "INR",
    channels: settings.channels?.length ? settings.channels : ["google", "meta"],
    adLang: settings.adLang || "en",
    explainLang: settings.explainLang || "en",
    notes: settings.notes || "",
  };
  const base = briefBlock(brief, s);
  const lang = `${AD_LANG[s.adLang] || AD_LANG.en} ${LANG_NOTE[s.explainLang] || LANG_NOTE.en} (Explanations = notes, why, reasons, advice fields.)`;
  const lpBlock = snap
    ? `LANDING PAGE SNAPSHOT
Title: ${snap.title}
H1: ${(snap.h1 || []).join(" | ")}
Headings: ${(snap.headings || []).join(" / ")}
Buttons: ${(snap.ctas || []).join(" · ")}
Forms: ${snap.forms} · Phone: ${snap.phone} · WhatsApp: ${snap.whatsapp}`
    : "";

  const useRules = aiMode() === "rules";
  const jobs = useRules
    ? { google: s.channels.includes("google") ? rules.google(brief, s) : null, meta: s.channels.includes("meta") ? rules.meta(brief, s) : null, strategy: rules.strategy(brief, s, snap) }
    : {
        google: s.channels.includes("google")
          ? askJson({ system: GOOGLE_SYSTEM, schema: GooglePlan, prompt: `${base}\n\n${lang}\n\nBuild the Google Ads Search campaign plus Performance Max asset ideas.` })
          : null,
        meta: s.channels.includes("meta")
          ? askJson({ system: META_SYSTEM, schema: MetaPlan, prompt: `${base}\n\n${lang}\n\nBuild the Meta campaign.` })
          : null,
        strategy: askJson({ system: STRATEGY_SYSTEM, schema: Strategy, prompt: `${base}\n\n${lpBlock}\n\n${lang}\n\nPlan the budget split across: ${s.channels.join(", ")}. Review the landing page for message match and conversion.` }),
      };
  const [google, meta, strategy] = await Promise.all([jobs.google, jobs.meta, jobs.strategy]);

  const est = strategy.estimates;
  const clicksLow = Math.round(s.monthlyBudget / Math.max(est.cpcHigh, 0.01));
  const clicksHigh = Math.round(s.monthlyBudget / Math.max(est.cpcLow, 0.01));
  const forecast = {
    monthlyBudget: s.monthlyBudget,
    dailyBudget: Math.round(s.monthlyBudget / 30.4),
    currency: s.currency,
    clicksLow,
    clicksHigh,
    conversionsLow: Math.round((clicksLow * est.convRateLowPct) / 100),
    conversionsHigh: Math.round((clicksHigh * est.convRateHighPct) / 100),
    costPerConvLow: null,
    costPerConvHigh: null,
  };
  if (forecast.conversionsHigh) forecast.costPerConvLow = Math.round(s.monthlyBudget / forecast.conversionsHigh);
  if (forecast.conversionsLow) forecast.costPerConvHigh = Math.round(s.monthlyBudget / forecast.conversionsLow);

  return {
    source: aiMode(),
    createdAt: new Date().toISOString(),
    settings: s,
    brief,
    google: google ? annotateGoogle(google) : null,
    meta: meta ? annotateMeta(meta) : null,
    strategy,
    forecast,
  };
}

// Structured-output schemas. Character limits are stated in descriptions (for the model)
// and enforced again in server/sem/limits.js, because ad platforms reject over-length text.
import { z } from "zod";

const impact = z.enum(["high", "medium", "low"]);

export const SeoFixes = z.object({
  summary: z.string().describe("3-4 sentence plain-language verdict on the page's SEO health"),
  priorityActions: z
    .array(
      z.object({
        title: z.string(),
        why: z.string().describe("Why this matters for rankings or clicks, one or two sentences"),
        how: z.string().describe("Concrete step-by-step fix the owner can follow"),
        impact,
        effort: z.enum(["quick", "medium", "big"]),
        code: z.string().describe("Ready-to-paste HTML snippet for this fix, or empty string if none"),
      })
    )
    .describe("6-10 actions ordered by impact ÷ effort"),
  titleOptions: z.array(z.string()).describe("3 improved <title> options, each 50-60 characters"),
  descriptionOptions: z.array(z.string()).describe("3 meta description options, each 140-158 characters"),
  h1Suggestion: z.string(),
  jsonLd: z.string().describe("A complete, valid JSON-LD <script> block suited to this page, filled with real details from the page"),
  keywordOpportunities: z
    .array(z.object({ keyword: z.string(), intent: z.enum(["informational", "commercial", "transactional", "navigational", "local"]), why: z.string() }))
    .describe("8-12 keywords this page could realistically rank for"),
  contentIdeas: z.array(z.object({ title: z.string(), targetKeyword: z.string(), format: z.string() })).describe("5 blog/page ideas"),
  faq: z.array(z.object({ q: z.string(), a: z.string() })).describe("4-6 FAQ pairs the page should answer (good for AI search)"),
});

export const Brief = z.object({
  businessName: z.string(),
  offering: z.string().describe("What is sold, one sentence"),
  category: z.string(),
  usps: z.array(z.string()).describe("3-6 unique selling points found or implied on the page"),
  targetAudience: z.string(),
  locations: z.array(z.string()).describe("Countries/cities to target"),
  tone: z.string(),
  primaryGoal: z.enum(["leads", "sales", "calls", "store_visits", "app_installs", "awareness", "traffic"]),
  competitors: z.array(z.string()).describe("Likely competitor brands or types, if inferable"),
  priceSignals: z.string().describe("Any prices/offers seen, or empty"),
  seedKeywords: z.array(z.string()).describe("8-15 seed search terms"),
});

const keyword = z.object({
  text: z.string(),
  match: z.enum(["exact", "phrase", "broad"]),
  intent: z.enum(["transactional", "commercial", "informational", "local", "brand"]),
  priority: z.enum(["high", "medium", "low"]),
  estCpcBand: z.enum(["low", "medium", "high"]).describe("Rough relative CPC expectation for this market (estimate, not data)"),
});

export const GooglePlan = z.object({
  campaignName: z.string(),
  bidStrategy: z.string().describe("Recommended starting bid strategy, e.g. Maximize clicks, then Maximize conversions"),
  adGroups: z
    .array(
      z.object({
        name: z.string(),
        theme: z.string(),
        keywords: z.array(keyword).describe("6-15 tightly themed keywords"),
        negatives: z.array(z.string()),
        headlines: z.array(z.string()).describe("Exactly 15 RSA headlines, EACH AT MOST 30 characters including spaces"),
        descriptions: z.array(z.string()).describe("Exactly 4 RSA descriptions, EACH AT MOST 90 characters"),
        path1: z.string().describe("Display path, at most 15 characters, no spaces"),
        path2: z.string().describe("Display path, at most 15 characters, no spaces"),
      })
    )
    .describe("3-6 ad groups"),
  campaignNegatives: z.array(z.string()).describe("10-25 negative keywords for the whole campaign"),
  sitelinks: z
    .array(z.object({ text: z.string().describe("max 25 chars"), line1: z.string().describe("max 35 chars"), line2: z.string().describe("max 35 chars"), path: z.string().describe("relative path on the site, e.g. /pricing") }))
    .describe("4-6 sitelinks"),
  callouts: z.array(z.string()).describe("6-8 callouts, each max 25 chars"),
  snippet: z.object({ header: z.string().describe("One of Google's allowed headers: Amenities, Brands, Courses, Degree programs, Destinations, Featured hotels, Insurance coverage, Models, Neighborhoods, Service catalog, Shows, Styles, Types"), values: z.array(z.string()).describe("3-8 values, max 25 chars each") }),
  pmax: z.object({
    headlines: z.array(z.string()).describe("5 short headlines, max 30 chars"),
    longHeadlines: z.array(z.string()).describe("3 long headlines, max 90 chars"),
    descriptions: z.array(z.string()).describe("4 descriptions, max 90 chars (one of them max 60)"),
    imageIdeas: z.array(z.string()).describe("4 image/creative briefs"),
    audienceSignals: z.array(z.string()),
  }),
});

export const MetaPlan = z.object({
  campaignName: z.string(),
  objective: z.enum(["OUTCOME_LEADS", "OUTCOME_SALES", "OUTCOME_TRAFFIC", "OUTCOME_AWARENESS", "OUTCOME_ENGAGEMENT", "OUTCOME_APP_PROMOTION"]),
  whyObjective: z.string(),
  adSets: z
    .array(
      z.object({
        name: z.string(),
        type: z.enum(["broad", "interest", "lookalike", "retargeting"]),
        ageMin: z.number().describe("Whole number, 18-65"),
        ageMax: z.number().describe("Whole number, 18-65"),
        gender: z.enum(["all", "men", "women"]),
        locations: z.array(z.string()),
        interests: z.array(z.string()).describe("Meta interest names as they appear in Ads Manager"),
        notes: z.string().describe("How to build this audience and why"),
        budgetShare: z.number().describe("Percent of Meta budget, all ad sets sum to 100"),
      })
    )
    .describe("3-4 ad sets"),
  ads: z
    .array(
      z.object({
        name: z.string(),
        angle: z.string().describe("Creative angle, e.g. pain point, social proof, offer"),
        primaryText: z.string().describe("Main ad text, ideally under 125 characters before 'see more'"),
        headline: z.string().describe("Max 40 characters"),
        description: z.string().describe("Max 30 characters"),
        cta: z.enum(["LEARN_MORE", "SIGN_UP", "SHOP_NOW", "CONTACT_US", "BOOK_TRAVEL", "GET_QUOTE", "APPLY_NOW", "DOWNLOAD", "SUBSCRIBE", "WHATSAPP_MESSAGE", "CALL_NOW", "ORDER_NOW", "GET_OFFER"]),
        format: z.enum(["single_image", "carousel", "video", "reel"]),
        creativeBrief: z.string().describe("What the image/video should show, text overlay, first 3 seconds"),
      })
    )
    .describe("4-6 ads with different angles"),
  placementsAdvice: z.string(),
});

export const Strategy = z.object({
  budgetSplit: z.array(z.object({ channel: z.string(), percent: z.number(), why: z.string() })),
  estimates: z.object({
    cpcLow: z.number(),
    cpcHigh: z.number(),
    convRateLowPct: z.number(),
    convRateHighPct: z.number(),
    assumptions: z.string().describe("State clearly these are industry-typical estimates, not live data"),
  }),
  rollout: z.array(z.object({ period: z.string(), focus: z.string(), actions: z.array(z.string()) })).describe("Week 1, Week 2, Weeks 3-4, Month 2"),
  landingPage: z.object({
    messageMatchScore: z.number().describe("Whole number. " + "0-100: how well the page matches the ads' promise"),
    strengths: z.array(z.string()),
    issues: z.array(z.object({ issue: z.string(), fix: z.string(), impact })),
    headlineSuggestion: z.string(),
    ctaSuggestion: z.string(),
  }),
  tracking: z.object({
    conversions: z.array(z.object({ name: z.string(), how: z.string() })),
    utm: z.object({ google: z.string(), meta: z.string() }),
  }),
  launchChecklist: z.array(z.string()),
  risks: z.array(z.string()).describe("Ways money could be wasted and how to prevent them"),
});

export const Rewrite = z.object({ variants: z.array(z.string()).describe("5 distinct alternatives") });

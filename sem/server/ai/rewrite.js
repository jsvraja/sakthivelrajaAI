import { askJson, aiMode } from "./claude.js";
import * as rules from "../rules/engine.js";
import { Rewrite } from "./schemas.js";
import { LIMITS, annotate } from "../sem/limits.js";

const KINDS = {
  headline: ["Google Ads headline", LIMITS.headline],
  description: ["Google Ads description", LIMITS.description],
  metaHeadline: ["Meta ad headline", LIMITS.metaHeadline],
  metaPrimary: ["Meta ad primary text (hook in first 125 characters)", 300],
  title: ["SEO page title", 60],
  meta: ["SEO meta description", 158],
};
const LANG = { en: "English", ta: "Tamil script", tanglish: "Tanglish (Tamil in English letters)" };

export async function rewrite({ text, kind = "headline", lang = "en", instruction = "", context = "" }) {
  const [label, limit] = KINDS[kind] || KINDS.headline;
  if (aiMode() === "rules") return { variants: annotate(rules.rewrite(text, limit, context), limit), limit, source: "rules" };
  const out = await askJson({
    system: `You are an expert ad and SEO copywriter. Write ${label}s. Each variant MUST be at most ${limit} characters including spaces. Count carefully.`,
    effort: "low",
    maxTokens: 4000,
    schema: Rewrite,
    prompt: `Original: "${text}"
Business context: ${context || "(none)"}
Language: ${LANG[lang] || LANG.en}
Owner's instruction: ${instruction || "Make it more compelling and specific."}
Give 5 distinct variants (different angles: benefit, urgency, proof, question, offer).`,
  });
  return { variants: annotate(out.variants, limit), limit, source: aiMode() };
}

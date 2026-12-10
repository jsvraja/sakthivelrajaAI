import { askJson, LANG_NOTE, aiMode } from "./claude.js";
import * as rules from "../rules/engine.js";
import { SeoFixes } from "./schemas.js";

const SYSTEM = `You are a senior technical SEO consultant who explains things to busy small-business owners in India.
You receive the results of an automated audit plus the page's visible text. Turn them into the few fixes that move rankings and clicks the most.
Rules:
- Only recommend fixes supported by the audit findings or the page text. Never invent facts about the business.
- Every title option must be 50-60 characters, every meta description 140-158 characters. Count carefully.
- JSON-LD must be valid JSON inside a <script type="application/ld+json"> tag and use only details visible on the page (leave out fields you don't know).
- Be specific: name the exact element, text, or file to change.`;

export async function seoAdvice(audit, { lang = "en" } = {}) {
  if (aiMode() === "rules") return { ...rules.seoAdvice(audit), source: "rules" };
  const issues = audit.checks
    .filter((c) => c.status === "fail" || c.status === "warn")
    .map((c) => `- [${c.status.toUpperCase()} · ${c.impact}] ${c.title}: ${c.detail}`)
    .join("\n");
  const p = audit.page;
  const ps = audit.pagespeed?.mobile?.ok
    ? `Mobile Lighthouse: ${JSON.stringify(audit.pagespeed.mobile.scores)}. Top speed opportunities: ${audit.pagespeed.mobile.opportunities.map((o) => o.title).join("; ")}`
    : "PageSpeed data not available.";
  const prompt = `URL: ${audit.finalUrl}
Overall score: ${audit.score}/100 (${audit.grade})
${audit.keyword ? `Focus keyword chosen by the owner: "${audit.keyword}"` : "No focus keyword given; infer the most valuable one."}

Current title: ${p.title || "(none)"}
Current meta description: ${p.description || "(none)"}
H1: ${p.h1.join(" | ") || "(none)"}
Headings: ${p.headings.map((h) => `H${h.level} ${h.text}`).join(" / ").slice(0, 1500)}
Schema types present: ${p.schemaTypes.join(", ") || "none"}
Language: ${p.lang || "unknown"} · Words: ${p.wordCount}
Top terms: ${p.topTerms.phrases.map((t) => t.term).concat(p.topTerms.single.map((t) => t.term)).slice(0, 20).join(", ")}
${ps}

Audit problems:
${issues || "(none)"}

Visible page text (truncated):
"""
${p.textSample}
"""

${LANG_NOTE[lang] || LANG_NOTE.en} Titles, descriptions, H1, JSON-LD and FAQ must be in the page's own language.`;
  return { ...(await askJson({ system: SYSTEM, prompt, schema: SeoFixes })), source: aiMode() };
}

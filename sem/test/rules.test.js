import { test } from "node:test";
import assert from "node:assert/strict";
import * as rules from "../server/rules/engine.js";
import { SeoFixes, Brief, GooglePlan, MetaPlan, Strategy } from "../server/ai/schemas.js";
import { annotateGoogle, annotateMeta, LIMITS, glen } from "../server/sem/limits.js";
import { googleAdsEditorCsv, metaBulkCsv } from "../server/sem/export.js";

const snap = {
  url: "https://sweetcrumbs.example/classes",
  siteName: "",
  title: "Baking Classes in Chennai | Sweet Crumbs Studio",
  description: "Weekend eggless baking classes in Anna Nagar, Chennai. Small batches, all ingredients included.",
  h1: ["Eggless Baking Classes in Chennai"],
  headings: ["Cake baking course", "Cookie baking class", "Fees", "FAQ"],
  ctas: ["Book a trial", "WhatsApp us"],
  forms: 1, phone: true, whatsapp: false, lang: "en",
  text: "Learn eggless cake baking in small batches of 8. All ingredients included. 10+ years of experience. Certified trainers. Course fee Rs 4,500 per course. Cake baking course and cookie baking class every weekend in Chennai. Cake baking course for beginners.",
};
const settings = { url: snap.url, monthlyBudget: 30000, currency: "INR", channels: ["google", "meta"] };

test("rules brief is valid and reads the page", () => {
  const b = Brief.parse(rules.brief(snap));
  assert.equal(b.businessName, "Sweet Crumbs Studio");
  assert.equal(b.category, "Education & training");
  assert.deepEqual(b.locations, ["Chennai"]);
  assert.equal(b.primaryGoal, "leads");
  assert.ok(b.priceSignals.includes("4,500"));
  assert.ok(b.seedKeywords.some((k) => /baking/.test(k)));
  assert.ok(b.usps.length >= 2);
});

test("rules Google plan is valid and every exported line fits Google's limits", () => {
  const b = rules.brief(snap);
  const g = GooglePlan.parse(rules.google(b, settings));
  for (const ag of g.adGroups) {
    assert.equal(ag.headlines.length, 15);
    assert.equal(ag.descriptions.length, 4);
    ag.headlines.forEach((h) => assert.ok(glen(h) <= LIMITS.headline, h));
    ag.descriptions.forEach((d) => assert.ok(glen(d) <= LIMITS.description, d));
  }
  const plan = { settings, brief: b, google: annotateGoogle(g), meta: annotateMeta(MetaPlan.parse(rules.meta(b))), strategy: Strategy.parse(rules.strategy(b, settings, snap)) };
  assert.match(googleAdsEditorCsv(plan), /Paused/);
  assert.match(metaBulkCsv(plan), /PAUSED/);
  assert.equal(plan.strategy.budgetSplit.reduce((s, x) => s + x.percent, 0), 100);
  plan.meta.ads.forEach((a) => assert.ok(a.headlineOk, a.headline));
});

test("rules strategy scores the landing page and converts currency", () => {
  const b = rules.brief(snap);
  const usd = rules.strategy(b, { ...settings, currency: "USD", channels: ["google"] }, snap);
  assert.equal(usd.budgetSplit.length, 1);
  assert.ok(usd.estimates.cpcHigh < 1);
  assert.ok(usd.landingPage.issues.some((i) => /WhatsApp/.test(i.issue)));
});

test("rules SEO advice is valid and uses audit findings", () => {
  const audit = {
    finalUrl: "https://sweetcrumbs.example/", score: 58, grade: "D", keyword: "baking classes",
    counts: { fail: 2, warn: 3, pass: 10, info: 1 },
    checks: [
      { category: "onpage", id: "description", title: "Missing meta description", status: "fail", impact: "high", detail: "x", fix: "y" },
      { category: "schema", id: "schema", title: "No structured data", status: "fail", impact: "medium", detail: "x", fix: "y" },
      { category: "onpage", id: "title", title: "Title is short", status: "warn", impact: "medium", detail: "x", fix: "y" },
    ],
    page: { host: "sweetcrumbs.example", title: "Home", description: "", h1: ["Baking Classes"], siteName: "Sweet Crumbs", og: {}, textSample: snap.text, topTerms: { phrases: [{ term: "cake baking" }], single: [{ term: "baking" }] } },
  };
  const v = SeoFixes.parse(rules.seoAdvice(audit));
  assert.equal(v.priorityActions[0].title, "Missing meta description");
  assert.match(v.priorityActions[0].code, /<meta name="description"/);
  v.titleOptions.forEach((t) => assert.ok(glen(t) <= 60, t));
  v.descriptionOptions.forEach((t) => assert.ok(glen(t) <= 158, t));
  JSON.parse(v.jsonLd.replace(/<\/?script[^>]*>/g, ""));
});

test("rules rewrite gives 5 options within the limit", () => {
  const out = rules.rewrite("Baking Classes in Chennai", 30, "Sweet Crumbs: classes");
  assert.equal(out.length, 5);
  out.forEach((o) => assert.ok(glen(o) <= 30, o));
});

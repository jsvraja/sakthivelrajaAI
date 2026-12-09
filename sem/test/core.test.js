import { test } from "node:test";
import assert from "node:assert/strict";
import { glen, fits, annotateGoogle, annotateMeta, cleanPath } from "../server/sem/limits.js";
import { googleAdsEditorCsv, metaBulkCsv, keywordsCsv, metaAudiencesCsv, toCsv } from "../server/sem/export.js";
import { mockFor } from "../server/ai/mock.js";
import { GooglePlan, MetaPlan, Strategy, Brief, SeoFixes } from "../server/ai/schemas.js";
import { normalizeUrl, safeFetch } from "../server/lib/safeFetch.js";
import { topTerms, readingEase } from "../server/seo/text.js";
import { toOperations as googleOps } from "../server/integrations/googleAds.js";
import { publish } from "../server/integrations/index.js";

function plan() {
  return {
    settings: { url: "https://example.com/classes", monthlyBudget: 30000, currency: "INR", channels: ["google", "meta"] },
    brief: mockFor(Brief),
    google: annotateGoogle(mockFor(GooglePlan)),
    meta: annotateMeta(mockFor(MetaPlan)),
    strategy: mockFor(Strategy),
  };
}

test("mocks satisfy schemas", () => {
  for (const s of [GooglePlan, MetaPlan, Strategy, Brief, SeoFixes]) s.parse(mockFor(s));
});

test("character counting: Tamil counts per code point, CJK double", () => {
  assert.equal(glen("abc"), 3);
  assert.equal(glen("தமிழ்"), 5);
  assert.equal(glen("中文"), 4);
  assert.ok(fits("Baking Classes in Chennai", 30));
  assert.ok(!fits("This Headline Is Far Too Long For Google", 30));
  assert.equal(cleanPath("baking classes!!"), "baking-classes");
});

test("annotateGoogle flags over-limit headlines", () => {
  const g = plan().google;
  const bad = g.adGroups[0].headlines.filter((h) => !h.ok);
  assert.equal(bad.length, 1);
  assert.equal(bad[0].limit, 30);
});

test("Google Ads Editor CSV: paused campaign, keywords, RSA without over-limit headline", () => {
  const csv = googleAdsEditorCsv(plan());
  assert.ok(csv.startsWith("﻿Campaign,Campaign Type"));
  assert.match(csv, /Search \| Baking Classes \| Chennai,Search,Google search,\d+,Daily,Maximize conversions,Paused/);
  assert.match(csv, /baking course chennai,Exact/);
  assert.match(csv, /jobs,Campaign Negative Broad/);
  assert.match(csv, /Responsive search ad/);
  assert.ok(!csv.includes("This Headline Is Far Too Long"));
  assert.match(csv, /Course Fees,Rs 4,500|"Rs 4,500 for 4 weekends"/);
  assert.match(csv, /https:\/\/example.com\/fees/);
});

test("Meta CSV: everything paused, budget split per ad set", () => {
  const csv = metaBulkCsv(plan());
  const lines = csv.trim().split("\r\n");
  assert.equal(lines.length, 1 + 3 * 2);
  assert.ok(lines.slice(1).every((l) => (l.match(/PAUSED/g) || []).length === 3));
  assert.ok(metaAudiencesCsv(plan()).includes("Cake decorating"));
  assert.ok(keywordsCsv(plan()).includes("negative"));
});

test("CSV escaping", () => {
  assert.equal(toCsv(["a"], [{ a: 'x,"y"' }]), '﻿a\r\n"x,""y"""\r\n');
});

test("URL normalisation and SSRF guard", async () => {
  assert.equal(normalizeUrl("example.com").href, "https://example.com/");
  assert.throws(() => normalizeUrl("ftp://x.com"));
  assert.throws(() => normalizeUrl("https://user:pw@x.com"));
  for (const u of ["http://127.0.0.1/", "http://localhost:8080", "http://169.254.169.254/latest/meta-data", "http://10.0.0.5", "http://[::1]/", "http://192.168.1.1"]) {
    await assert.rejects(safeFetch(u), /Private or local/);
  }
});

test("text helpers", () => {
  const t = topTerms("baking classes chennai baking classes chennai eggless cake eggless cake");
  assert.equal(t.phrases[0].term, "baking classes");
  assert.equal(readingEase("short"), null);
});

test("Phase 2 adapters build paused operations and require approval", async () => {
  const ops = googleOps(plan());
  assert.equal(ops[1].campaignOperation.create.status, "PAUSED");
  assert.ok(ops.some((o) => o.adGroupAdOperation));
  const dry = await publish(plan(), { channel: "meta" });
  assert.equal(dry.dryRun, true);
  await assert.rejects(publish(plan(), { channel: "google", dryRun: false }), /approval/);
});

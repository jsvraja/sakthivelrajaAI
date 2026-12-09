# Thedal (தேடல்): AI SEO Doctor + Ad Studio

Phase 1 MVP of the SEM automation tool. It lives in this repo but is deployed **separately**
(Google Cloud Run), not with the static site.

- **SEO Doctor**: paste any URL, get 55+ checks (technical/crawl, on-page, content, speed and
  Core Web Vitals, structured data, social previews, AI-search readiness), a live Google
  snippet preview, then a Claude-written fix plan with ready-to-paste code (titles,
  descriptions, JSON-LD, FAQ schema), keyword opportunities and content ideas.
- **Ad Studio**: paste a landing page → AI writes an editable business brief → one click builds
  Google Search campaigns (keywords by intent and match type, 15 headlines / 4 descriptions per
  ad group with live character counters, sitelinks, callouts, snippets, negatives),
  Performance Max assets, Meta audiences and feed-style ad previews, a budget forecast with a
  what-if slider, a landing-page message-match review, tracking setup and a launch checklist.
- **Exports**: Google Ads Editor CSV, keyword sheet, Meta bulk-import CSV and audience sheet.
  Everything is **paused** so nothing spends until the owner switches it on.
- **Explanations in English, Tanglish or Tamil**; ad copy in English, Tamil, Tanglish or both.
- Saved audits and plans stay in the browser (no database needed in Phase 1).

## Run locally

```bash
cd sem
npm install
cp .env.example .env          # add ANTHROPIC_API_KEY (and PAGESPEED_API_KEY if you have one)
node --env-file=.env server/index.js
# open http://localhost:8080
```

No key yet? `SEM_MOCK_AI=1 npm start` runs the whole UI on demo data. The SEO scan itself works
without any key. Tests: `npm test`.

## Deploy to Cloud Run (separate project)

```bash
gcloud projects create thedal-sem            # once; then link billing in the console
gcloud config set project thedal-sem
gcloud services enable run.googleapis.com cloudbuild.googleapis.com artifactregistry.googleapis.com secretmanager.googleapis.com
printf '%s' "sk-ant-..." | gcloud secrets create anthropic-key --data-file=-
printf '%s' "choose-a-password" | gcloud secrets create sem-access-key --data-file=-

cd sem
gcloud run deploy thedal --source . --region asia-south1 --allow-unauthenticated \
  --memory 512Mi --timeout 300 --max-instances 3 \
  --set-secrets ANTHROPIC_API_KEY=anthropic-key:latest,ACCESS_KEY=sem-access-key:latest \
  --set-env-vars PAGESPEED_API_KEY=your-key
```

`asia-south1` is Mumbai. To serve it at `sem.sakthivelraja.ai`, add a Cloud Run domain mapping
(or a Cloudflare CNAME) and point a link from the main site to it.

The main site's host pulls this whole repo into `public_html`, so `sem/.htaccess` blocks web
access to this folder there. The tool itself only runs from Cloud Run.

## How it's built

| Path | What it does |
| --- | --- |
| `server/index.js` | Express API + static UI, optional `ACCESS_KEY`, per-IP rate limits |
| `server/lib/safeFetch.js` | Fetches user URLs safely (blocks private IPs / cloud metadata, re-checks redirects, size and time limits) |
| `server/seo/audit.js` | Deterministic audit engine and scoring (no AI, so scores are repeatable) |
| `server/seo/pagespeed.js` | Google PageSpeed Insights: Lighthouse + real-user Core Web Vitals |
| `server/ai/claude.js` | Claude client: `claude-opus-5-5`, structured JSON output validated with Zod, refusal fallbacks |
| `server/ai/schemas.js` | Output schemas for SEO fixes, brief, Google plan, Meta plan, strategy |
| `server/sem/planner.js` | Brief from landing page; Google, Meta and strategy plans written in parallel |
| `server/sem/limits.js` | Platform character limits, enforced after the AI writes copy |
| `server/sem/export.js` | Google Ads Editor and Meta bulk CSVs |
| `server/integrations/` | Phase 2 adapters for Google Ads API and Meta Marketing API (dry-run, approval-gated) |
| `public/` | The UI (plain HTML/CSS/JS, no build step) |

## Phase 2 (next)

Connect Google Ads API and Meta Marketing API to publish the same plan directly, pull live
performance, and let the AI suggest optimisations that the owner approves. The adapters in
`server/integrations/` already map a plan to API operations; rules: AI suggests, owner approves,
everything created paused, `MAX_DAILY_BUDGET` cap. See `server/integrations/README.md`.

## Known limits

- CPC, conversion-rate and forecast numbers are AI estimates, not live auction data, until the
  Google Ads API (Keyword Planner) is connected in Phase 2.
- Pages rendered only by JavaScript are audited on their server HTML (like a first Googlebot pass).
- Meta's bulk import needs interest IDs, so interests come as a separate sheet to add in Ads Manager.
- Rate limits are in memory per instance; add Redis/Firestore if traffic grows.

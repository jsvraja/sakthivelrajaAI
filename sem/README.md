# Thedal (தேடல்): AI SEO Doctor + Ad Studio

Phase 1 MVP of the SEM automation tool. It runs on **plain Apache + PHP**, so it works on the
same DirectAdmin hosting as the main site at `https://sakthivelraja.com/sem/` and
`https://sakthivelraja.ai/sem/`. No Node.js, no database, no new hosting account.

- **SEO Doctor**: paste any URL, get 80+ checks (technical/crawl, on-page, content, speed and
  Core Web Vitals, accessibility, structured data, entities, social previews, AI-search readiness), a live Google
  snippet preview, then a Claude-written fix plan with ready-to-paste code (titles,
  descriptions, JSON-LD, FAQ schema), keyword opportunities and content ideas.
- **Accessibility, entities and more** (added after reviewing a popular SEO checker extension):
  an **Accessibility** category (form labels, button and link names, pinch-zoom, skip link,
  page regions, ARIA mistakes, duplicate ids, keyboard traps, iframe titles, autoplay sound,
  reduced motion, plus colour contrast and failed rules from Google Lighthouse), **entity
  analysis** (entities in headings and links, entity density, brand/sameAs and Product/Service
  schema checks), **page weight** by images/JS/CSS/fonts with the biggest files, **tech stack**
  detection (CMS, frameworks, analytics and ad tags), **link security** (http links, shorteners,
  `target=_blank` without `noopener`), an **image audit** and **links table** with a one-click
  status check, X / LinkedIn / WhatsApp / Facebook share previews, a **bulk URL status checker**,
  and **CSV / JSON export** of every scan. All of it works without any API key.
- **AI search analyzer (GEO / AEO)**: a separate 0–100 score for how well ChatGPT, Claude,
  Perplexity, Gemini / AI Overviews and Copilot can find, quote and cite a page, in five pillars:
  AI crawler access (16 AI bots checked one by one in robots.txt, snippet limits, content that
  needs JavaScript), answer-ready (direct opening answer, question → short answer blocks, FAQ
  schema, lists and tables), worth citing (specific facts, sources, reviews, authorship, last
  updated), clear entity, and discoverable (llms.txt, Bing Webmaster verification, sitemap).
  Plus an **AI referral traffic** tool: drop in a GA4 Traffic acquisition CSV and see visits
  from each AI assistant (read in the browser, nothing uploaded), with a GA4 regex to copy.
- **Ad Studio**: paste a landing page → AI writes an editable business brief → one click builds
  Google Search campaigns (keywords by intent and match type, 15 headlines / 4 descriptions per
  ad group with live character counters, sitelinks, callouts, snippets, negatives),
  Performance Max assets, Meta audiences and feed-style ad previews, a budget forecast with a
  what-if slider, a landing-page message-match review, tracking setup and a launch checklist.
- **Ad Leak Finder**: drop in a Google Ads **Search terms** report (.csv) and see how much money went to
  people who were never going to buy (job seekers, free / how-to / second-hand searches, towns you don't
  serve), which searches cost more than a customer and brought none, and which ones deserve more budget. It
  makes a block list to paste into Google Ads or import with Google Ads Editor, and a short summary to share.
  No key, no Google login; the file never leaves the browser.
- **Maps check**: looks the business up on Google Maps (Places API) and scores rating, reviews,
  phone, hours, photos, website and open/closed status, with the fix for each gap. Every SEO scan
  also has a **Local & Maps** category for the website side (tap-to-call, WhatsApp, map link,
  LocalBusiness schema, address with postcode, opening hours).
- **Client report**: a one-page report for the business owner (English; Tamil as an option) (website score,
  Maps score, top problems in plain words, what is working, your contact details). Save as PDF and
  send on WhatsApp.
- **Clients**: leads and paying clients with package, monthly fee and score history, stored on the
  server (needs `ACCESS_KEY`). Scans and Maps checks run from a client are saved to it.
- **Exports**: Google Ads Editor CSV, keyword sheet, Meta bulk-import CSV and audience sheet.
  Everything is **paused** so nothing spends until the owner switches it on.
- **English everywhere by default**, for users in any country. Tamil and Tanglish are optional in the language menu.
  Currency and budget are pre-filled from the browser's region. Cost estimates use US averages, or Indian ranges for INR/LKR or India.
- Saved audits and plans stay in the browser (no database needed in Phase 1).

## Works without any API key

| Mode | When | What you get |
| --- | --- | --- |
| ⚙️ **Smart templates** | No Claude key (default) | Full SEO audit, a rule-based fix plan with ready-to-paste code, a business brief read from the page, keywords and ad groups, Google and Meta ads from best-practice templates, budget split and forecast from industry rule-of-thumb ranges, landing-page review, all exports. English only, more generic wording. |
| ✨ **AI** | `ANTHROPIC_API_KEY` in `config.php` | Claude (`claude-opus-5-5`) writes everything, tailored to the business, in English / Tanglish / Tamil. |

The mode is picked on every request and shown as a badge in the header, so adding the key is
all it takes to switch. PageSpeed also works without a key: results are cached for 30 minutes and
a friendly message appears if Google's free quota runs out (all other checks still run).

## Deploy (DirectAdmin, same as the main site)

1. Merge the pull request into `main`.
2. In DirectAdmin open **Git**, pick this repo and click **Pull** and then **Deploy** (the same
   steps used for the main site). The `sem/` folder lands in `public_html/sem/`.
3. Open `https://<domain>/sem/`. It works straight away in smart templates mode.

Needs: Apache with `mod_rewrite` (on by default in DirectAdmin) and PHP 8.1 or newer with the
`curl`, `dom`, `mbstring` and `json` extensions (all standard). Check the PHP version in
DirectAdmin under **PHP Version Selector** / **Domain Setup** and pick 8.1+ if it is lower.
Open `https://<domain>/sem/api/health` to see the mode and PHP version the server is using.

### Adding keys later (AI mode, PageSpeed, password)

1. In DirectAdmin **File Manager**, go to `public_html/sem/`.
2. Copy `config.sample.php` to `config.php` and fill in the values you want:
   `ANTHROPIC_API_KEY` (AI mode), `PAGESPEED_API_KEY` (reliable speed data),
   `ACCESS_KEY` (a password, so strangers can't spend the AI budget).
   For the new features: `GOOGLE_PLACES_API_KEY` (Maps check), `AGENCY_NAME`, `AGENCY_PHONE`,
   `AGENCY_WHATSAPP`, `AGENCY_EMAIL`, `AGENCY_WEBSITE` (printed on client reports). The client
   list turns on once `ACCESS_KEY` is set.
3. Save. Reload the page: the badge changes to ✨ AI mode.

### Google Maps key (for the Maps check)

1. In [Google Cloud console](https://console.cloud.google.com/), create a project and turn on billing.
2. Enable **Places API (New)**, then create an API key under **APIs & Services → Credentials**.
3. Restrict the key to Places API (New) only. Put it in `config.php` as `GOOGLE_PLACES_API_KEY`.

Each check is one Text Search request with rating, reviews, phone, website and hours fields
(Google's "Enterprise" price tier). Results are cached for 6 hours. Check Google's current price
list for the free monthly allowance.

### Client list storage

Clients are saved in `sem/data/clients.php` (created on first save; blocked from the web by
`.htaccess`, starts with a PHP `exit` line, and is git-ignored so a pull never touches it). To keep
it outside the website folder, set `DATA_DIR` in `config.php`. Download a copy now and then from
File Manager as a backup.

`config.php` is in `.gitignore`, so keys never go to GitHub and a git pull never overwrites it.
`.htaccess` blocks web access to `config.php`, `lib/`, `vendor/`, `tests/` and `integrations/`.

## Run locally

```bash
cd sem
php -S localhost:8099 tests/dev-router.php   # open http://localhost:8099
php tests/run.php                            # offline tests
node --test tests/leak.test.js               # Ad Leak Finder tests
```

`vendor/` (the official Anthropic PHP SDK and Guzzle, used only in AI mode) is committed because
shared hosting has no Composer. To update it: `composer update --no-dev`, then remove the
`tests`, docs and `.git` folders inside `vendor/`.

## How it's built

| Path | What it does |
| --- | --- |
| `index.html`, `app.js`, `styles.css` | The UI (plain HTML/CSS/JS, no build step) |
| `api.php` | JSON API router: optional `ACCESS_KEY`, per-IP hourly limits, friendly errors |
| `.htaccess` | `/sem/api/*` → `api.php`; blocks private folders and files |
| `lib/Http.php` | Fetches user URLs safely (blocks private IPs / cloud metadata, pins the checked IP, re-checks redirects, size and time limits) |
| `lib/Audit.php` | Deterministic audit engine and scoring (no AI, so scores are repeatable) |
| `lib/PageSpeed.php` | Google PageSpeed Insights: Lighthouse + real-user Core Web Vitals (mobile and desktop run as separate requests) |
| `lib/Rules.php` | Smart templates mode: rule-based SEO fixes, brief, Google/Meta plans, budget and rewrites (same output shape as the AI) |
| `lib/Claude.php` | Claude client (official PHP SDK, loaded only in AI mode): model, effort, JSON-schema output, error handling |
| `lib/Ai.php` | Prompts; picks Claude or Rules; the Google, Meta and strategy parts are separate requests the page runs in parallel |
| `lib/schemas/` | JSON schemas for SEO fixes, brief, Google plan, Meta plan, strategy, rewrites |
| `lib/Local.php` | Local & Maps website checks, and the Google Maps (Places API) lookup and scoring |
| `lib/Clients.php` | Client list stored on the server (locked file writes, needs `ACCESS_KEY`) |
| `leak.js` | Ad Leak Finder: report reader, waste rules, block list and screen (browser only) |
| `local.js` | Maps, Clients and client-report screens |
| `lib/Limits.php` | Platform character limits, enforced after the copy is written |
| `lib/Export.php` | Google Ads Editor and Meta bulk CSVs |
| `integrations/` | Phase 2 mapping to Google Ads API and Meta Marketing API operations (dry-run, approval-gated) |

Long jobs are split so no single request runs long on shared hosting: the audit, each PageSpeed
strategy, and each plan part are their own requests.

## Phase 2 (next)

Connect Google Ads API and Meta Marketing API to publish the same plan directly, pull live
performance, and let the AI suggest optimisations that the owner approves. `integrations/`
already maps a plan to API operations; rules: AI suggests, owner approves, everything created
paused, `MAX_DAILY_BUDGET` cap. See `integrations/README.md`.

## Known limits

- Leak Finder reads what Google puts in the report. Google leaves out rarely searched terms, and without
  conversion tracking only the clearly-not-a-buyer searches can be judged. Google Ads must be set to English.
- CPC, conversion-rate and forecast numbers are estimates, not live auction data, until the
  Google Ads API (Keyword Planner) is connected in Phase 2.
- Pages rendered only by JavaScript are audited on their server HTML (like a first Googlebot pass).
- Meta's bulk import needs interest IDs, so interests come as a separate sheet to add in Ads Manager.
- If a host sets a very short PHP time limit (under 60 s), AI plan parts may time out; ask the
  host to allow 180 s for `sem/api.php`, or use smart templates mode.

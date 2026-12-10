import express from "express";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { runAudit } from "./seo/audit.js";
import { seoAdvice } from "./ai/seoAdvisor.js";
import { makeBrief, makePlan } from "./sem/planner.js";
import { EXPORTS } from "./sem/export.js";
import { rewrite } from "./ai/rewrite.js";
import { aiEnabled, aiMode, MODEL } from "./ai/claude.js";
import { UserError } from "./lib/safeFetch.js";

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const root = express();
root.disable("x-powered-by");
// BASE_PATH lets the app live under a sub-folder, e.g. BASE_PATH=/sem for sakthivelraja.com/sem/.
const BASE_PATH = (process.env.BASE_PATH || "").replace(/\/$/, "");
const app = express.Router();
root.set("trust proxy", true);
app.use(express.json({ limit: "2mb" }));

app.use((req, res, next) => {
  res.set({
    "X-Content-Type-Options": "nosniff",
    "Referrer-Policy": "strict-origin-when-cross-origin",
    "X-Frame-Options": "SAMEORIGIN",
  });
  next();
});

// Optional shared access key so strangers can't spend the AI budget. Set ACCESS_KEY to enable.
function requireKey(req, res, next) {
  const key = process.env.ACCESS_KEY;
  if (!key || req.get("x-access-key") === key) return next();
  res.status(401).json({ error: "Access key required.", needKey: true });
}

// Tiny in-memory rate limiter per IP (per instance). Good enough for an MVP on Cloud Run.
const buckets = new Map();
function limit(perHour) {
  return (req, res, next) => {
    const k = `${req.ip}:${perHour}`;
    const now = Date.now();
    const b = buckets.get(k) || { n: 0, reset: now + 3600_000 };
    if (now > b.reset) Object.assign(b, { n: 0, reset: now + 3600_000 });
    b.n++;
    buckets.set(k, b);
    if (b.n > perHour) return res.status(429).json({ error: "Too many requests. Please wait a bit and try again." });
    next();
  };
}

const wrap = (fn) => async (req, res) => {
  try {
    res.json(await fn(req, res));
  } catch (e) {
    const status = e instanceof UserError ? e.status : 500;
    if (status === 500) console.error(e);
    res.status(status).json({ error: status === 500 ? "Something went wrong on our side. Please try again." : e.message });
  }
};

const AI_PER_HOUR = Number(process.env.AI_REQUESTS_PER_HOUR || 40);

app.get("/api/health", (req, res) =>
  res.json({ ok: true, ai: aiEnabled(), mode: aiMode(), model: aiMode() === "ai" ? MODEL : null, pagespeedKey: Boolean(process.env.PAGESPEED_API_KEY), accessKey: Boolean(process.env.ACCESS_KEY) })
);

app.post("/api/seo/audit", requireKey, limit(60), wrap(async (req) => {
  const { url, keyword = "", pagespeed = true } = req.body || {};
  return runAudit(url, { keyword: String(keyword).slice(0, 80).trim(), withPageSpeed: pagespeed !== false });
}));

app.post("/api/seo/advice", requireKey, limit(AI_PER_HOUR), wrap(async (req) => {
  const { audit, lang } = req.body || {};
  if (!audit?.checks || !audit?.page) throw new UserError("Run an audit first.");
  return seoAdvice(audit, { lang });
}));

app.post("/api/sem/brief", requireKey, limit(AI_PER_HOUR), wrap(async (req) => {
  const { url, notes, country } = req.body || {};
  return makeBrief({ url, notes: String(notes || "").slice(0, 2000), country: String(country || "India").slice(0, 60) });
}));

app.post("/api/sem/plan", requireKey, limit(AI_PER_HOUR), wrap(async (req) => {
  const { brief, settings, snapshot } = req.body || {};
  if (!brief?.businessName || !settings?.url) throw new UserError("A brief and landing page URL are required.");
  return makePlan({ brief, settings, snapshot });
}));

app.post("/api/sem/export/:kind", requireKey, (req, res) => {
  const ex = EXPORTS[req.params.kind];
  const plan = req.body?.plan;
  if (!ex) return res.status(404).json({ error: "Unknown export." });
  if (!plan?.settings) return res.status(400).json({ error: "Build a plan first." });
  try {
    const csv = ex.fn(plan);
    if (!csv) return res.status(400).json({ error: "That channel isn't in this plan." });
    res.set({ "Content-Type": "text/csv; charset=utf-8", "Content-Disposition": `attachment; filename="${ex.file}"` }).send(csv);
  } catch (e) {
    console.error(e);
    res.status(400).json({ error: "Couldn't build that file from this plan." });
  }
});

app.post("/api/ai/rewrite", requireKey, limit(AI_PER_HOUR * 3), wrap(async (req) => {
  const { text, kind, lang, instruction, context } = req.body || {};
  if (!text) throw new UserError("Nothing to rewrite.");
  return rewrite({ text: String(text).slice(0, 500), kind, lang, instruction: String(instruction || "").slice(0, 300), context: String(context || "").slice(0, 600) });
}));

app.use(express.static(path.join(__dirname, "..", "public"), { extensions: ["html"], maxAge: "1h" }));
app.use("/api", (req, res) => res.status(404).json({ error: "Not found" }));

if (BASE_PATH) root.use((req, res, next) => (req.path === BASE_PATH ? res.redirect(301, BASE_PATH + "/") : next()));
root.use(BASE_PATH || "/", app);

const port = Number(process.env.PORT || 8080);
root.listen(port, () => console.log(`Thedal listening on :${port} (mode: ${aiMode()}${aiMode() === "ai" ? ", " + MODEL : ""})`));

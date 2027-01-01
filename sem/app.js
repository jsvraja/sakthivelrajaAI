/* Thedal: SEO Doctor + Ad Studio. Plain JS, no build step. */
const $ = (s, el = document) => el.querySelector(s);
const $$ = (s, el = document) => [...el.querySelectorAll(s)];
const esc = (s) => String(s ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
const glen = (s) => [...String(s ?? "")].length;
const fmt = (n, cur) => (n == null || isNaN(n) ? "–" : (cur ? cur + " " : "") + Math.round(n).toLocaleString(cur === "INR" ? "en-IN" : "en-US"));

/* ───────── where the visitor is (from the browser's language setting; only used to pre-fill the forms) ───────── */
const CURRENCIES = ["USD", "EUR", "GBP", "INR", "AED", "AUD", "CAD", "LKR", "MYR", "NZD", "SAR", "SGD", "ZAR"];
const REGION_CUR = { US: "USD", GB: "GBP", IN: "INR", AE: "AED", AU: "AUD", CA: "CAD", LK: "LKR", MY: "MYR", NZ: "NZD", SA: "SAR", SG: "SGD", ZA: "ZAR", AT: "EUR", BE: "EUR", DE: "EUR", ES: "EUR", FI: "EUR", FR: "EUR", GR: "EUR", IE: "EUR", IT: "EUR", NL: "EUR", PT: "EUR" };
const homeCur = REGION_CUR[(navigator.language || "").split("-").pop().toUpperCase()] || "USD";
for (const id of ["#sem-cur", "#c-currency"]) $(id).innerHTML = CURRENCIES.map((c) => `<option${c === homeCur ? " selected" : ""}>${c}</option>`).join("");
$("#sem-budget").value = { INR: 30000, LKR: 100000 }[homeCur] || 1000;

const state = { lang: localStorage.getItem("thedal.lang2") || "en", audit: null, advice: null, brief: null, snapshot: null, plan: null, health: null, serpOverride: {} };

/* ───────── basics ───────── */
function toast(msg, err = false) {
  const t = $("#toast");
  t.textContent = msg;
  t.className = "toast show" + (err ? " err" : "");
  clearTimeout(toast._t);
  toast._t = setTimeout(() => (t.className = "toast"), err ? 6000 : 2600);
}

// Read-only routes that are safe to send again when the connection drops. Saving clients and AI
// calls are left out: the first try may have gone through.
const RETRY = /^api\/(seo\/(audit|weight|merge)|tools\/status)$/;

/** fetch, with a second try on a dropped connection and a clear message instead of "Failed to fetch". */
async function send(path, opts) {
  for (let tries = RETRY.test(path) ? 2 : 1; ; ) {
    try {
      return await fetch(path, opts);
    } catch (e) {
      if (--tries > 0) {
        await new Promise((r) => setTimeout(r, 1500));
        continue;
      }
      throw new Error(`Lost the connection to Thedal (${path.replace("api/", "")}). Check your internet and try again.`);
    }
  }
}

async function api(path, body, { raw = false } = {}) {
  const headers = { "content-type": "application/json" };
  const key = localStorage.getItem("thedal.key");
  if (key) headers["x-access-key"] = key;
  const res = await send(path, { method: "POST", headers, body: JSON.stringify(body || {}) });
  if (res.status === 401) {
    const k = prompt("This tool is private. Enter the access key:");
    if (k) {
      localStorage.setItem("thedal.key", k);
      return api(path, body, { raw });
    }
    throw new Error("Access key required.");
  }
  if (!res.ok) {
    const j = await res.json().catch(() => ({}));
    throw new Error(j.error || `Request failed (${res.status})`);
  }
  return raw ? res : res.json();
}

function copy(text) {
  navigator.clipboard.writeText(text).then(() => toast("Copied ✓"), () => toast("Couldn't copy", true));
}
document.addEventListener("click", (e) => {
  const b = e.target.closest("[data-copy]");
  if (b) copy(b.dataset.copy || b.parentElement.querySelector("code,pre,.t")?.textContent || "");
});

function progress(el, steps, tips = []) {
  el.classList.remove("hidden");
  let i = 0;
  const draw = () => {
    el.innerHTML = `<ol>${steps.map((s, j) => `<li class="${j < i ? "done" : j === i ? "now" : ""}">${esc(s)}</li>`).join("")}</ol>${tips.length ? `<p class="tip">💡 ${esc(tips[i % tips.length])}</p>` : ""}`;
  };
  draw();
  const timer = setInterval(() => {
    if (i < steps.length - 1) i++;
    draw();
  }, 3500);
  return {
    done() {
      clearInterval(timer);
      el.classList.add("hidden");
    },
  };
}

/* ───────── tabs & language ───────── */
function showView(v) {
  $$(".tab").forEach((t) => {
    t.classList.toggle("active", t.dataset.view === v);
    t.setAttribute("aria-selected", t.dataset.view === v);
  });
  $$(".view").forEach((s) => s.classList.toggle("active", s.id === "view-" + v));
  if (v === "saved") renderSaved();
  if (v === "clients") loadClients();
  if (v === "report") renderReport();
  history.replaceState(null, "", "#" + v);
}
$$(".tab").forEach((t) => t.addEventListener("click", () => showView(t.dataset.view)));

function setLang(l) {
  state.lang = l;
  localStorage.setItem("thedal.lang2", l);
  $("#lang-sel").value = l;
  document.body.classList.toggle("lang-ta", l === "ta");
}
$("#lang-sel").addEventListener("change", (e) => {
  setLang(e.target.value);
  if ($("#view-leak").classList.contains("active")) return; // Leak Finder has its languages built in
  if (state.health?.mode === "rules" && state.lang !== "en") return toast("Other languages need AI mode here. Smart templates mode explains in English.");
  toast("Explanations will be in " + e.target.selectedOptions[0].textContent);
});

/* ───────── saved (localStorage) ───────── */
const SAVE_KEY = "thedal.saved";
const loadSaved = () => JSON.parse(localStorage.getItem(SAVE_KEY) || "[]");
function save(type, title, data) {
  const list = loadSaved().filter((x) => !(x.type === type && x.title === title));
  list.unshift({ id: Date.now(), type, title, date: new Date().toISOString(), data });
  try {
    localStorage.setItem(SAVE_KEY, JSON.stringify(list.slice(0, 25)));
  } catch {
    localStorage.setItem(SAVE_KEY, JSON.stringify(list.slice(0, 5)));
  }
}
function renderSaved() {
  const list = loadSaved();
  $("#saved-list").innerHTML = list.length
    ? list.map((x) => `<div class="saved-item"><div><b>${x.type === "audit" ? "🩺" : "🚀"} ${esc(x.title)}</b><span class="muted small">${new Date(x.date).toLocaleString()}</span></div><div class="row gap"><button class="btn btn-line btn-sm" data-open="${x.id}">Open</button><button class="icon-btn" data-del="${x.id}">Delete</button></div></div>`).join("")
    : `<div class="card muted">Nothing saved yet. Run an SEO scan or build a campaign and it'll appear here.</div>`;
}
$("#saved-list").addEventListener("click", (e) => {
  const open = e.target.closest("[data-open]");
  const del = e.target.closest("[data-del]");
  if (del) {
    localStorage.setItem(SAVE_KEY, JSON.stringify(loadSaved().filter((x) => String(x.id) !== del.dataset.del)));
    renderSaved();
  }
  if (open) {
    const x = loadSaved().find((y) => String(y.id) === open.dataset.open);
    if (!x) return;
    if (x.type === "audit") {
      state.audit = x.data.audit;
      state.advice = x.data.advice || null;
      showView("seo");
      renderAudit();
    } else {
      state.plan = x.data.plan;
      state.brief = x.data.plan.brief;
      showView("sem");
      setStep(3);
      $("#sem-form").classList.add("hidden");
      renderPlan();
    }
  }
});

/* ═════════════════ SEO DOCTOR ═════════════════ */
$("#seo-form").addEventListener("submit", async (e) => {
  e.preventDefault();
  const url = $("#seo-url").value.trim();
  const keyword = $("#seo-kw").value.trim();
  const btn = e.submitter || $("#seo-form button");
  btn.disabled = true;
  $("#seo-result").classList.add("hidden");
  const p = progress($("#seo-progress"), ["Opening the page like Googlebot", "Checking robots.txt, sitemap and redirects", "Reading titles, headings and content", "Checking structured data and AI-search signals", "Testing internal links", "Checking accessibility, entities and tech stack", "Weighing images, scripts and fonts", ...($("#seo-ps").checked ? ["Measuring speed with Google PageSpeed (slowest step)"] : [])], [
    "Google shows about 60 characters of your title. Front-load the keyword.",
    "Pages that answer questions clearly get quoted by ChatGPT and Google AI Overviews.",
    "A 1-second faster mobile page can lift conversions noticeably.",
    "Schema markup is how you get stars, prices and FAQs in Google results.",
  ]);
  try {
    state.audit = await api("api/seo/audit", { url, keyword });
    // PageSpeed (mobile, desktop) and page weight run as separate, parallel requests so no single
    // request runs long on shared hosting; merge then adds their checks and re-scores.
    const one = (strategy) => api("api/seo/pagespeed", { url: state.audit.finalUrl, strategy }).catch((e) => ({ ok: false, strategy, error: e.message }));
    const ps = $("#seo-ps").checked;
    const [mobile, desktop, weight] = await Promise.all([ps ? one("mobile") : null, ps ? one("desktop") : null, api("api/seo/weight", { resources: state.audit.page.resources || {} }).catch(() => null)]);
    // If only this last step fails, still show the scan that is already done.
    let mergeError = null;
    state.audit = await api("api/seo/merge", { audit: state.audit, mobile, desktop, weight }).catch((e) => {
      mergeError = e.message;
      return state.audit;
    });
    state.advice = null;
    state.serpOverride = {};
    renderAudit();
    save("audit", state.audit.page.host + new URL(state.audit.finalUrl).pathname, { audit: state.audit });
    onAuditDone();
    if (mergeError) toast("Speed and page weight couldn't be added: " + mergeError, true);
  } catch (err) {
    toast(err.message, true);
  } finally {
    p.done();
    btn.disabled = false;
  }
});

const STATUS_ICON = { pass: "✓", warn: "!", fail: "✕", info: "i" };
let checkFilter = { status: "issues", cat: null };

function renderAudit() {
  const a = state.audit;
  $("#seo-result").classList.remove("hidden");
  $("#seo-url").value = a.finalUrl;
  const col = a.score >= 80 ? "var(--pass)" : a.score >= 55 ? "var(--warn)" : "var(--fail)";
  $("#ring-fg").style.stroke = col;
  requestAnimationFrame(() => ($("#ring-fg").style.strokeDashoffset = 327 - (327 * a.score) / 100));
  let n = 0;
  const tick = setInterval(() => {
    n = Math.min(a.score, n + 2);
    $("#score-num").textContent = n;
    if (n >= a.score) clearInterval(tick);
  }, 18);
  $("#score-grade").textContent = "Grade " + a.grade;
  $("#score-title").textContent = a.score >= 85 ? "Healthy site, a few tune-ups left" : a.score >= 65 ? "Decent, with clear wins available" : a.score >= 45 ? "Needs attention" : "Serious SEO problems";
  $("#score-sub").textContent = `${a.finalUrl} · scanned ${new Date(a.fetchedAt).toLocaleString()}`;
  $("#score-counts").innerHTML = `<span class="pill fail">${a.counts.fail} critical</span><span class="pill warn">${a.counts.warn} warnings</span><span class="pill pass">${a.counts.pass} passed</span>`;
  $("#cat-bars").innerHTML = Object.entries(a.categories)
    .filter(([, c]) => c.score !== null)
    .map(([k, c]) => {
      const cc = c.score >= 80 ? "var(--pass)" : c.score >= 55 ? "var(--warn)" : "var(--fail)";
      return `<div class="cat${checkFilter.cat === k ? " on" : ""}" data-cat="${k}"><span>${esc(c.label)}</span><div class="bar"><i style="width:${c.score}%;background:${cc}"></i></div><b>${c.score}</b></div>`;
    })
    .join("");
  renderSerp();
  renderShare();
  renderChecks();
  renderSpeed();
  $("#terms").innerHTML = [...a.page.topTerms.phrases, ...a.page.topTerms.single].slice(0, 24).map((t) => `<span class="chip">${esc(t.term)}<b>${t.count}</b></span>`).join("") || `<span class="muted">Not enough text.</span>`;
  $("#outline").innerHTML = a.page.headings.map((h) => `<li style="margin-left:${(h.level - 1) * 14}px"><span class="lv">H${h.level}</span>${esc(h.text)}</li>`).join("") || `<li class="muted">No headings found.</li>`;
  renderGeo();
  renderEntities();
  renderWeight();
  renderImages();
  renderLinks();
  if (state.advice) renderAdvice();
  else $("#ai-fix").classList.add("hidden");
}

$("#cat-bars").addEventListener("click", (e) => {
  const c = e.target.closest("[data-cat]");
  if (!c) return;
  checkFilter.cat = checkFilter.cat === c.dataset.cat ? null : c.dataset.cat;
  $$(".cat").forEach((x) => x.classList.toggle("on", x.dataset.cat === checkFilter.cat));
  renderChecks();
});
$("#filter-status").addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  checkFilter.status = b.dataset.s;
  $$("#filter-status button").forEach((x) => x.classList.toggle("active", x === b));
  renderChecks();
});

function checkList(v) {
  if (!Array.isArray(v) || !v.length || typeof v[0] !== "object") return "";
  const row = (x) => (x.url ? `${esc(x.url)} → ${esc(x.status || "no response")}` : `<code>${esc(x.text)}</code>`);
  return `<ul class="small">${v.map((x) => `<li>${row(x)}</li>`).join("")}</ul>`;
}

function renderChecks() {
  const a = state.audit;
  const order = { fail: 0, warn: 1, info: 2, pass: 3 };
  const imp = { high: 0, medium: 1, low: 2 };
  let list = a.checks.filter((c) => (checkFilter.status === "all" ? true : checkFilter.status === "pass" ? c.status === "pass" : c.status === "fail" || c.status === "warn"));
  if (checkFilter.cat) list = list.filter((c) => c.category === checkFilter.cat);
  list.sort((x, y) => order[x.status] - order[y.status] || imp[x.impact] - imp[y.impact]);
  $("#checks").innerHTML = list.length
    ? list.map((c) => `<details class="check-row"${c.status === "fail" ? " open" : ""}><summary><span class="st-dot st-${c.status}">${STATUS_ICON[c.status]}</span><span class="ttl">${esc(c.title)}</span>${c.status !== "pass" && c.status !== "info" ? `<span class="tag ${c.impact}">${c.impact} impact</span>` : ""}<span class="tag">${esc(a.categories[c.category]?.label || c.category)}</span></summary><div class="check-body">${esc(c.detail)}${c.fix ? `<div class="fix"><b>How to fix:</b> ${esc(c.fix)}</div>` : ""}${checkList(c.value)}</div></details>`).join("")
    : `<p class="muted">Nothing here. 🎉</p>`;
}

let serpMode = "mobile";
$("#serp-mode").addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  serpMode = b.dataset.m;
  $$("#serp-mode button").forEach((x) => x.classList.toggle("active", x === b));
  renderSerp();
});
function cutHtml(text, limit) {
  const chars = [...text];
  if (chars.length <= limit) return esc(text);
  return esc(chars.slice(0, limit).join("")) + `<span class="cut">${esc(chars.slice(limit).join(""))}</span>`;
}
function renderSerp() {
  const p = state.audit.page;
  const title = state.serpOverride.title ?? p.title ?? "";
  const desc = state.serpOverride.description ?? p.description ?? "";
  const tl = serpMode === "mobile" ? 70 : 60;
  const dl = serpMode === "mobile" ? 120 : 158;
  $("#serp").className = "serp " + serpMode;
  $("#serp").innerHTML = `<div class="site"><span class="fav"><img src="${esc(p.favicon)}" alt="" onerror="this.remove()"></span><div>${esc(p.og.title?.split(/[|\-–]/).pop()?.trim() || p.host)}<small>https://${esc(p.breadcrumb)}</small></div></div><div class="t">${title ? cutHtml(title, tl) : '<span class="cut">(no title: Google will make one up)</span>'}</div><div class="d">${desc ? cutHtml(desc, dl) : '<span class="cut">(no meta description: Google will pick random text from the page)</span>'}</div>`;
  $("#serp-note").innerHTML = `Title ${glen(title)} chars · Description ${glen(desc)} chars. <span class="cut">Red</span> = likely cut off.${state.serpOverride.title || state.serpOverride.description ? ' <button class="icon-btn" id="serp-reset">Show current</button>' : ""}`;
  $("#serp-reset")?.addEventListener("click", () => {
    state.serpOverride = {};
    renderSerp();
  });
}
let shareMode = "whatsapp";
$("#share-mode").addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  shareMode = b.dataset.m;
  $$("#share-mode button").forEach((x) => x.classList.toggle("active", x === b));
  renderShare();
});
function renderShare() {
  const p = state.audit.page;
  const tw = p.twitter || {};
  const x = shareMode === "x";
  const t = (x && tw.title) || p.og.title || p.title;
  const d = (x && tw.description) || p.og.description || p.description;
  const img = (x && tw.image) || p.og.image;
  const small = x && tw.card === "summary";
  const cls = { whatsapp: "wa", facebook: "", x: "x", linkedin: "li" }[shareMode];
  const host = shareMode === "facebook" ? p.host.toUpperCase() : p.host;
  $("#share-preview").className = "share " + cls;
  $("#share-preview").innerHTML = `<div class="img" ${img ? `style="background-image:url('${esc(img)}')${small ? ";aspect-ratio:1/1;max-width:130px" : ""}"` : ""}>${img ? "" : "No image set: shares will have no picture"}</div><div class="meta"><div class="host">${esc(host)}</div><div class="st">${esc(t || "(no title)")}</div>${shareMode === "linkedin" ? "" : `<div class="sd">${esc(d || "")}</div>`}</div>`;
  const miss = x ? ["card", "title", "image"].filter((k) => !tw[k]).map((k) => "twitter:" + k) : ["title", "description", "image"].filter((k) => !p.og[k]).map((k) => "og:" + k);
  $("#share-note").innerHTML = miss.length ? `Missing <code>${miss.join("</code>, <code>")}</code>${x ? " (X falls back to Open Graph tags)" : ""}.` : "All tags for this preview are set ✓";
}

function rate(metric, v) {
  const T = { lcp: [2500, 4000], inp: [200, 500], cls: [0.1, 0.25], fcp: [1800, 3000], tbt: [200, 600], ttfb: [800, 1800] };
  const [g, n] = T[metric] || [0, 0];
  return v <= g ? "good" : v <= n ? "ni" : "poor";
}
function renderSpeed() {
  const ps = state.audit.pagespeed || {};
  const box = (r, label) => {
    if (!r) return "";
    if (!r.ok) return `<div class="card"><h3>${label} speed</h3><p class="muted small">${esc(r.error)}</p></div>`;
    const f = r.field;
    const lab = r.lab;
    const m = (name, key, val, txt) => (val == null ? "" : `<div class="metric"><small>${name}</small><b class="${rate(key, val)}">${txt}</b></div>`);
    return `<div class="card"><div class="card-head"><h3>${label} speed</h3><span class="pill ${r.scores.performance >= 90 ? "pass" : r.scores.performance >= 50 ? "warn" : "fail"}">Performance ${r.scores.performance}</span></div>
      <p class="small muted" style="margin-bottom:8px">${f.overall ? "Real Chrome users (last 28 days)" : "Lab test (no real-user data yet)"}</p>
      <div class="metrics">
        ${f.lcp ? m("LCP", "lcp", f.lcp.value, (f.lcp.value / 1000).toFixed(1) + "s") : m("LCP (lab)", "lcp", lab.lcp?.value, lab.lcp?.display)}
        ${f.inp ? m("INP", "inp", f.inp.value, f.inp.value + "ms") : m("TBT (lab)", "tbt", lab.tbt?.value, lab.tbt?.display)}
        ${f.cls ? m("CLS", "cls", f.cls.value / 100, (f.cls.value / 100).toFixed(2)) : m("CLS (lab)", "cls", lab.cls?.value, lab.cls?.display)}
      </div>
      ${r.opportunities.length ? `<ul class="opps" style="margin-top:12px">${r.opportunities.map((o) => `<li><span>${esc(o.title)}</span><span class="muted small">${o.savingsMs ? "save ~" + (o.savingsMs / 1000).toFixed(1) + "s" : esc(o.display)}</span></li>`).join("")}</ul>` : ""}
      <p class="small muted" style="margin-top:8px">SEO ${r.scores.seo ?? "–"} · Accessibility ${r.scores.accessibility ?? "–"} · Best practices ${r.scores["best-practices"] ?? "–"}</p></div>`;
  };
  $("#speed-wrap").innerHTML = box(ps.mobile, "📱 Mobile") + box(ps.desktop, "🖥 Desktop");
}

/* ───────── entities, page weight, images, links ───────── */
let imgAll = false;
const OLD_SCAN = `<p class="muted small">Scan the site again to see this (older saved scans don't have it).</p>`;
const short = (t, n = 48) => (t.length > n ? t.slice(0, n - 1) + "…" : t);
const kb = (b) => (b == null ? "–" : b > 0 && b < 1024 ? "<1 KB" : b >= 1048576 ? (b / 1048576).toFixed(1) + " MB" : Math.round(b / 1024) + " KB");

function renderEntities() {
  const e = state.audit.page.entities;
  if (!e) return ($("#entities").innerHTML = OLD_SCAN);
  const chips = (list) => (list.length ? list.map((t) => `<span class="chip">${esc(t)}</span>`).join("") : `<span class="muted small">None found</span>`);
  const mentions = Object.fromEntries((e.mentions || []).map((m) => [m.term, m.count]));
  const col = e.density >= 1.5 ? "var(--pass)" : "var(--warn)";
  $("#entities").innerHTML = `<div class="metric" style="margin-bottom:12px"><small>Entity density</small><b style="color:${col}">${e.density}%</b> <span class="muted small">of words name specific brands, places or products</span></div>
    <h4 class="sub-h">From headings</h4><div class="chips">${e.headings.length ? e.headings.map((t) => `<span class="chip">${esc(t)}${mentions[t] ? `<b>${mentions[t]}</b>` : ""}</span>`).join("") : `<span class="muted small">None found</span>`}</div>
    <h4 class="sub-h">From internal links</h4><div class="chips">${chips(e.links)}</div>
    <h4 class="sub-h">In structured data</h4><div class="chips">${e.schema.length ? e.schema.map((x) => `<span class="chip ok">${esc(x.name)}<b>${esc(x.type)}</b></span>`).join("") : `<span class="muted small">No named entities in schema: add Organization / LocalBusiness / Product JSON-LD.</span>`}</div>
    <h4 class="sub-h">sameAs profiles</h4><div class="small">${e.sameAs.length ? e.sameAs.map((u) => `<div>${esc(u)}</div>`).join("") : `<span class="muted">None. Link your Google Business, Facebook, Instagram and LinkedIn pages with sameAs.</span>`}</div>`;
}

const WCOL = { html: "#64748B", img: "#16A34A", js: "#D97706", css: "#2563EB", font: "#9333EA" };
function renderWeight() {
  const a = state.audit;
  const w = a.weight;
  const tech = a.page.tech;
  $("#tech").innerHTML = tech ? (tech.length ? tech.map((t) => `<span class="chip tch">${esc(t.name)}<b>${esc(t.cat)}</b></span>`).join("") : `<span class="muted small">Nothing recognised (hand-written site?).</span>`) : OLD_SCAN;
  if (!w || !w.ok) return ($("#weight").innerHTML = a.page.tech ? `<p class="muted small">Page weight wasn't measured on this scan.</p>` : OLD_SCAN);
  const parts = { html: (a.page.htmlKb || 0) * 1024, ...w.totals };
  const total = Object.values(parts).reduce((x, y) => x + y, 0) || 1;
  const names = { html: "HTML", img: "Images", js: "JavaScript", css: "CSS", font: "Fonts" };
  const biggest = [...w.items].sort((x, y) => y.bytes - x.bytes).slice(0, 5);
  $("#weight").innerHTML = `<div class="metric"><small>Total download</small><b class="${total > 3145728 ? "poor" : total > 1572864 ? "ni" : "good"}">${kb(total)}</b></div>
    <div class="wbar">${Object.entries(parts).map(([k, v]) => `<i style="width:${(v / total) * 100}%;background:${WCOL[k]}" title="${names[k]} ${kb(v)}"></i>`).join("")}</div>
    <div class="wlegend">${Object.entries(parts).map(([k, v]) => `<span style="--c:${WCOL[k]}">${names[k]} ${kb(v)}${w.counts[k] ? ` <span class="muted">(${w.counts[k]})</span>` : ""}</span>`).join("")}</div>
    <h4 class="sub-h">Biggest files</h4><ul class="opps">${biggest.map((i) => `<li><span class="small" style="word-break:break-all">${esc(i.url.split("?")[0].split("/").slice(-2).join("/"))}</span><span class="muted small">${kb(i.bytes)}</span></li>`).join("")}</ul>
    ${w.capped ? `<p class="small muted">Large page: only the first 30 images and 25 scripts were weighed.</p>` : ""}`;
}

function renderImages() {
  const list = state.audit.page.imageList;
  if (!list) return (($("#img-table").innerHTML = `<tr><td>${OLD_SCAN}</td></tr>`), ($("#img-sum").textContent = ""));
  const sizes = Object.fromEntries((state.audit.weight?.items || []).filter((i) => i.type === "img").map((i) => [i.url, i.bytes]));
  const rows = (imgAll ? list : list.slice(0, 25)).map((im) => {
    const b = sizes[im.src];
    const flags = [];
    if (im.alt === null) flags.push(`<span class="flag bad">no alt</span>`);
    else if (im.alt === "") flags.push(`<span class="flag ok">decorative</span>`);
    if (b > 204800) flags.push(`<span class="flag bad">over 200 KB</span>`);
    if (["png", "jpg", "gif"].includes(im.format)) flags.push(`<span class="flag">${im.format}: use WebP</span>`);
    if (!im.width || !im.height) flags.push(`<span class="flag">no width/height</span>`);
    const bad = im.alt === null || b > 204800;
    return `<tr class="${bad ? "bad" : ""}"><td><img class="thumb" src="${esc(im.src)}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.style.visibility='hidden'"></td><td class="u"><a href="${esc(im.src)}" target="_blank" rel="noopener">${esc(short(im.src.split("?")[0].split("/").pop() || im.src))}</a></td><td>${b ? kb(b) : "–"}</td><td>${im.alt === null ? '<span class="muted">(missing)</span>' : esc(im.alt) || '<span class="muted">""</span>'}</td><td>${flags.join(" ")}</td></tr>`;
  });
  const noAlt = list.filter((i) => i.alt === null).length;
  const heavy = list.filter((i) => sizes[i.src] > 204800).length;
  $("#img-sum").textContent = `${list.length} images · ${noAlt} without alt · ${heavy} over 200 KB`;
  $("#img-table").innerHTML = list.length ? `<thead><tr><th></th><th>File</th><th>Size</th><th>Alt text</th><th>Notes</th></tr></thead><tbody>${rows.join("")}</tbody>${rows.length < list.length ? `<tfoot><tr><td colspan="5"><button class="icon-btn" id="img-more">Show all ${list.length} images</button></td></tr></tfoot>` : ""}` : `<tr><td class="muted">No images on this page.</td></tr>`;
  $("#img-more")?.addEventListener("click", () => {
    imgAll = true;
    renderImages();
  });
}

let linkFilter = "all";
let linkAll = false;
const linkStatus = {};
$("#link-filter").addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  linkFilter = b.dataset.f;
  $$("#link-filter button").forEach((x) => x.classList.toggle("active", x === b));
  renderLinks();
});
const statusFlag = (r) => (!r ? "" : r.status >= 200 && r.status < 300 ? `<span class="flag ok">${r.status}</span>` : r.status >= 300 && r.status < 400 ? `<span class="flag" title="${esc(r.location || "")}">${r.status} → redirect</span>` : [401, 403, 405, 429].includes(r.status) ? `<span class="flag" title="The site refused our checker. It probably works in a browser.">${r.status} blocks bots</span>` : `<span class="flag bad">${r.status || "no response"}</span>`);
function renderLinks() {
  const all = state.audit.page.links;
  if (!all) return ($("#link-table").innerHTML = `<tr><td>${OLD_SCAN}</td></tr>`);
  const list = all.filter((l) => (linkFilter === "int" ? l.internal : linkFilter === "ext" ? !l.internal : linkFilter === "flag" ? l.flags.length || (linkStatus[l.url] && linkStatus[l.url].status >= 400) : true));
  const shown = linkAll ? list : list.slice(0, 40);
  $("#link-table").innerHTML = list.length
    ? `<thead><tr><th>Link text</th><th>URL</th><th>Type</th><th>rel</th><th>Status</th><th>Notes</th></tr></thead><tbody>${shown
        .map((l) => `<tr class="${l.flags.length ? "bad" : ""}"><td>${esc(l.text) || '<span class="muted">(no text)</span>'}</td><td class="u"><a href="${esc(l.url)}" target="_blank" rel="noopener" title="${esc(l.url)}">${esc(short(l.url, 70))}</a></td><td>${l.internal ? "Internal" : "External"}</td><td>${esc(l.rel) || '<span class="muted">–</span>'}</td><td>${statusFlag(linkStatus[l.url])}</td><td>${l.flags.map((f) => `<span class="flag">${esc(f)}</span>`).join(" ")}</td></tr>`)
        .join("")}</tbody>${shown.length < list.length ? `<tfoot><tr><td colspan="6"><button class="icon-btn" id="link-more">Show all ${list.length} links</button></td></tr></tfoot>` : ""}`
    : `<tr><td class="muted">No links in this view.</td></tr>`;
  $("#link-more")?.addEventListener("click", () => {
    linkAll = true;
    renderLinks();
  });
}
async function checkUrls(urls, onBatch) {
  for (let i = 0; i < urls.length; i += 50) {
    const r = await api("api/tools/status", { urls: urls.slice(i, i + 50) });
    onBatch(r.results);
  }
}
$("#btn-link-status").addEventListener("click", async (e) => {
  const btn = e.currentTarget;
  const urls = (state.audit.page.links || []).filter((l) => /^https?:/.test(l.url)).map((l) => l.url).slice(0, 200);
  btn.disabled = true;
  btn.textContent = "Checking…";
  try {
    await checkUrls(urls, (res) => {
      res.forEach((r) => (linkStatus[r.url] = r));
      urls.forEach((u) => {
        if (!linkStatus[u]) {
          const hit = res.find((r) => r.url.replace(/\/$/, "") === u.replace(/\/$/, ""));
          if (hit) linkStatus[u] = hit;
        }
      });
      renderLinks();
    });
    const broken = urls.filter((u) => linkStatus[u] && (linkStatus[u].status >= 400 || !linkStatus[u].status)).length;
    toast(`${urls.length} links checked · ${broken} broken or not responding`);
  } catch (err) {
    toast(err.message, true);
  } finally {
    btn.disabled = false;
    btn.textContent = "Check every link";
  }
});

$("#btn-bulk").addEventListener("click", async (e) => {
  const btn = e.currentTarget;
  const urls = $("#bulk-urls").value.split(/\s+/).map((u) => u.trim()).filter(Boolean).slice(0, 50);
  if (!urls.length) return toast("Paste at least one URL", true);
  btn.disabled = true;
  btn.textContent = "Checking…";
  try {
    const rows = [];
    await checkUrls(urls, (res) => rows.push(...res));
    const ok = rows.filter((r) => r.status >= 200 && r.status < 300).length;
    const redir = rows.filter((r) => r.status >= 300 && r.status < 400).length;
    $("#bulk-sum").textContent = `${ok} OK · ${redir} redirect · ${rows.length - ok - redir} broken or no response`;
    $("#bulk-table").innerHTML = `<thead><tr><th>URL</th><th>Status</th><th>Redirects to</th><th>Response</th></tr></thead><tbody>${rows.map((r) => `<tr class="${r.status >= 400 || !r.status ? "bad" : ""}"><td class="u">${esc(r.url)}</td><td>${statusFlag(r)} ${esc(r.note || "")}</td><td class="u">${esc(r.location || "")}</td><td>${r.ms != null ? r.ms + " ms" : "–"}</td></tr>`).join("")}</tbody>`;
  } catch (err) {
    toast(err.message, true);
  } finally {
    btn.disabled = false;
    btn.textContent = "Check URLs";
  }
});

/* ───────── GEO / AEO analyzer ───────── */
function renderGeo() {
  const a = state.audit;
  const g = a.page.geo;
  $("#geo-card").classList.toggle("hidden", !g);
  if (!g) return;
  const col = (n) => (n >= 80 ? "var(--pass)" : n >= 55 ? "var(--warn)" : "var(--fail)");
  $("#geo-num").textContent = g.score;
  $("#geo-num").style.color = col(g.score);
  $("#geo-verdict").textContent = g.score >= 85 ? "AI engines can find, quote and cite this page well." : g.score >= 65 ? "Readable by AI, but it is not the easiest page to quote yet." : g.score >= 45 ? "AI engines will struggle to quote or recommend this page." : "This page is mostly invisible to AI answers.";
  $("#geo-pillars").innerHTML = Object.values(g.pillars)
    .filter((p) => p.score !== null)
    .map((p) => `<div class="cat"><span>${esc(p.label)}</span><div class="bar"><i style="width:${p.score}%;background:${col(p.score)}"></i></div><b>${p.score}</b></div>`)
    .join("");
  $("#geo-bots").innerHTML = `<thead><tr><th>Bot</th><th>Used for</th><th></th></tr></thead><tbody>${g.bots
    .map((b) => `<tr><td><b>${esc(b.bot)}</b><div class="muted small">${esc(b.owner)}</div></td><td>${esc(b.purpose)}${b.kind === "train" ? ' <span class="muted">(training)</span>' : ""}</td><td>${b.allowed ? '<span class="flag ok">allowed</span>' : `<span class="flag ${b.kind === "search" ? "bad" : ""}">blocked</span>`}</td></tr>`)
    .join("")}</tbody>`;
  const ids = new Set(Object.values(g.pillars).flatMap((p) => p.issues));
  const order = { fail: 0, warn: 1 };
  const imp = { high: 0, medium: 1, low: 2 };
  const fixes = a.checks.filter((c) => ids.has(c.id) && (c.status === "fail" || c.status === "warn")).sort((x, y) => order[x.status] - order[y.status] || imp[x.impact] - imp[y.impact]);
  $("#geo-fixes").innerHTML = fixes.length ? fixes.map((c) => `<div class="geo-fix"><span class="st-dot st-${c.status}">${STATUS_ICON[c.status]}</span><div><b>${esc(c.title)}</b> <span class="tag ${c.impact}">${c.impact}</span><p>${esc(c.fix || c.detail)}</p></div></div>`).join("") : `<p class="muted">Nothing to fix. 🎉</p>`;
  $("#geo-intro").innerHTML = g.intro?.text ? `${esc(g.intro.text)}<div class="muted small" style="margin-top:6px">${g.intro.words} words · aim for 40–60</div>` : `<span class="muted">No opening paragraph found. Add a 40–60 word summary under the H1.</span>`;
  $("#geo-qs").innerHTML = g.questions?.length ? g.questions.map((q) => `<li><span>${esc(q.q)}</span><span class="flag ${q.good ? "ok" : ""}">${q.words ? q.words + " word answer" : "no answer"}</span></li>`).join("") : `<li class="muted">No question headings yet. Add the questions customers ask, each with a short direct answer.</li>`;
}

/* ───────── AI referral traffic (GA4 CSV, read in the browser) ───────── */
const AI_SOURCES = [
  ["ChatGPT", /chatgpt\.com|chat\.openai\.com|openai/i],
  ["Perplexity", /perplexity/i],
  ["Gemini", /gemini\.google|bard\.google/i],
  ["Copilot", /copilot\.microsoft|copilot\.cloud\.microsoft|edgeservices\.bing|bing\.com\/chat/i],
  ["Claude", /claude\.ai|anthropic/i],
  ["DeepSeek", /deepseek/i],
  ["Meta AI", /meta\.ai/i],
  ["Grok", /grok\.com|x\.ai/i],
  ["Others (You, Phind, Poe, Mistral)", /you\.com|phind|poe\.com|mistral/i],
];
const GA4_REGEX = "^.*(chatgpt|openai|perplexity|gemini\\.google|bard\\.google|copilot|edgeservices\\.bing|claude\\.ai|anthropic|deepseek|meta\\.ai|grok|you\\.com|phind|poe\\.com|mistral).*$";
$("#btn-copy-regex").addEventListener("click", () => copy(GA4_REGEX));
$("#ai-csv-file").addEventListener("change", async (e) => {
  const f = e.target.files[0];
  if (!f) return;
  $("#ai-csv").value = await f.text();
  analyseAiTraffic();
});
$("#btn-ai-traffic").addEventListener("click", analyseAiTraffic);

function parseCsv(text) {
  const rows = [];
  let row = [], cell = "", q = false;
  for (let i = 0; i < text.length; i++) {
    const ch = text[i];
    if (q) {
      if (ch === '"' && text[i + 1] === '"') (cell += '"'), i++;
      else if (ch === '"') q = false;
      else cell += ch;
    } else if (ch === '"') q = true;
    else if (ch === "," || ch === "\t") row.push(cell), (cell = "");
    else if (ch === "\n" || ch === "\r") {
      if (ch === "\r" && text[i + 1] === "\n") i++;
      row.push(cell), rows.push(row), (row = []), (cell = "");
    } else cell += ch;
  }
  if (cell || row.length) row.push(cell), rows.push(row);
  return rows.filter((r) => r.some((c) => c.trim()) && !r[0].trim().startsWith("#"));
}
const num = (v) => Number(String(v ?? "").replace(/[,\s]/g, "")) || 0;

function analyseAiTraffic() {
  const out = $("#ai-traffic-out");
  const rows = parseCsv($("#ai-csv").value);
  const hi = rows.findIndex((r) => r.some((c) => /source|referr/i.test(c)) && r.some((c) => /sessions|users|views/i.test(c)));
  if (hi < 0) return (out.innerHTML = `<p class="muted small" style="margin-top:10px">Couldn't find a "Session source" column with Sessions or Users. Export the Traffic acquisition report with Session source as the first column.</p>`);
  const head = rows[hi].map((c) => c.trim().toLowerCase());
  const si = head.findIndex((c) => /source|referr/.test(c));
  const mi = [/^sessions$/, /sessions/, /active users/, /users/, /views/].map((re) => head.findIndex((c) => re.test(c))).find((i) => i >= 0);
  const ki = head.findIndex((c) => /key events|conversions/.test(c));
  const metric = rows[hi][mi].trim();
  let total = 0;
  const by = {};
  const seen = {};
  for (const r of rows.slice(hi + 1)) {
    const src = (r[si] || "").trim();
    if (!src || /^(grand )?total$/i.test(src)) continue;
    const v = num(r[mi]);
    total += v;
    const hit = AI_SOURCES.find(([, re]) => re.test(src));
    if (!hit) continue;
    const b = (by[hit[0]] ||= { v: 0, k: 0, src: [] });
    b.v += v;
    b.k += ki >= 0 ? num(r[ki]) : 0;
    if (!seen[src]) b.src.push(src), (seen[src] = 1);
  }
  const ai = Object.values(by).reduce((x, b) => x + b.v, 0);
  const pct = total ? ((ai / total) * 100).toFixed(2) : "0";
  const list = Object.entries(by).sort((x, y) => y[1].v - x[1].v);
  out.innerHTML = `<div class="ai-sum"><div class="metric"><small>AI ${esc(metric)}</small><b>${fmt(ai)}</b></div><div class="metric"><small>Share of all ${esc(metric)}</small><b>${pct}%</b></div><div class="metric"><small>AI assistants sending visits</small><b>${list.length}</b></div></div>
    ${list.length ? `<table class="clients inv"><thead><tr><th>Assistant</th><th>${esc(metric)}</th><th>Share of AI</th>${ki >= 0 ? `<th>${esc(rows[hi][ki])}</th>` : ""}<th>Sources</th></tr></thead><tbody>${list.map(([n, b]) => `<tr><td><b>${esc(n)}</b></td><td>${fmt(b.v)}</td><td>${ai ? Math.round((b.v / ai) * 100) : 0}%</td>${ki >= 0 ? `<td>${fmt(b.k)}</td>` : ""}<td class="u small">${esc(b.src.join(", "))}</td></tr>`).join("")}</tbody></table>` : `<p class="muted">No visits from AI assistants in this file.</p>`}
    <p class="small muted" style="margin-top:10px">Real AI traffic is higher than this: many ChatGPT and app visits arrive without a referrer and show up as Direct. Track the trend month by month, and grow it with the fixes in the AI search analyzer above.</p>`;
}

/* ───────── exports ───────── */
function downloadBlob(name, type, text) {
  const a = document.createElement("a");
  a.href = URL.createObjectURL(new Blob([text], { type }));
  a.download = name;
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}
const fileBase = () => "seo-" + state.audit.page.host.replace(/[^a-z0-9.-]/gi, "") + "-" + state.audit.fetchedAt.slice(0, 10);
$("#btn-json").addEventListener("click", () => downloadBlob(fileBase() + ".json", "application/json", JSON.stringify(state.audit, null, 2)));
$("#btn-csv").addEventListener("click", () => {
  const a = state.audit;
  const q = (v) => `"${String(v ?? "").replace(/"/g, '""')}"`;
  const lines = [["Category", "Check", "Status", "Impact", "Finding", "Details", "How to fix"].map(q).join(",")];
  for (const c of a.checks) lines.push([a.categories[c.category]?.label || c.category, c.id, c.status, c.status === "pass" || c.status === "info" ? "" : c.impact, c.title, c.detail, c.fix].map(q).join(","));
  downloadBlob(fileBase() + ".csv", "text/csv;charset=utf-8", "\ufeff" + lines.join("\r\n"));
});

$("#btn-print").addEventListener("click", () => window.print());
$("#btn-to-ads").addEventListener("click", () => {
  $("#sem-url").value = state.audit.finalUrl;
  showView("sem");
  $("#sem-url").focus();
});

$("#btn-ai-fix").addEventListener("click", async (e) => {
  const btn = e.currentTarget;
  btn.disabled = true;
  btn.textContent = isAI() ? "✨ Thinking…" : "⚙️ Building…";
  const p = progress($("#seo-progress"), ["Reading your audit", "Prioritising by impact vs effort", "Writing titles, descriptions and schema", "Finding keyword and content opportunities"]);
  try {
    state.advice = await api("api/seo/advice", { audit: state.audit, lang: state.lang });
    renderAdvice();
    save("audit", state.audit.page.host + new URL(state.audit.finalUrl).pathname, { audit: state.audit, advice: state.advice });
    $("#ai-fix").scrollIntoView({ behavior: "smooth" });
  } catch (err) {
    toast(err.message, true);
  } finally {
    p.done();
    btn.disabled = false;
    btn.textContent = isAI() ? "✨ Regenerate fix plan" : "⚙️ Rebuild fix plan";
  }
});

function faqSchema(faq) {
  return `<script type="application/ld+json">\n${JSON.stringify({ "@context": "https://schema.org", "@type": "FAQPage", mainEntity: faq.map((f) => ({ "@type": "Question", name: f.q, acceptedAnswer: { "@type": "Answer", text: f.a } })) }, null, 2)}\n</script>`;
}

function renderAdvice() {
  const v = state.advice;
  const el = $("#ai-fix");
  el.classList.remove("hidden");
  const opt = (list, kind, limit) => list.map((t) => `<div class="opt"><span class="t">${esc(t)}</span><span class="n">${glen(t)}/${limit}</span><button type="button" class="copy" data-preview="${kind}" data-text="${esc(t)}">Preview</button><button type="button" class="copy" data-copy="${esc(t)}">Copy</button></div>`).join("");
  el.innerHTML = `<div class="card ai-card">
    <div class="card-head"><h3>${v.source === "rules" ? "⚙️ Your fix plan" : "✨ Your AI fix plan"}</h3><span class="muted small">${v.source === "rules" ? "smart templates (no AI key) · edit the wording to sound like you" : v.source === "demo" ? "demo data" : "by Claude · check before publishing"}</span></div>
    <p class="ai-summary">${esc(v.summary)}</p>
    <div class="actions">${v.priorityActions.map((a, i) => `<div class="action"><h4>${i + 1}. ${esc(a.title)} <span class="badge ${a.impact}">${a.impact} impact</span><span class="badge">${a.effort}</span></h4><p><b>Why:</b> ${esc(a.why)}</p><p><b>How:</b> ${esc(a.how)}</p>${a.code ? `<pre class="code"><button type="button" class="copy" data-copy="${esc(a.code)}">Copy</button><code>${esc(a.code)}</code></pre>` : ""}</div>`).join("")}</div>
  </div>
  <div class="grid-2">
    <div class="card"><h3>Better titles <span class="muted small">click Preview to see it on Google above</span></h3>${opt(v.titleOptions, "title", 60)}<h3 style="margin-top:16px">Meta descriptions</h3>${opt(v.descriptionOptions, "description", 158)}<h3 style="margin-top:16px">Suggested H1</h3><div class="opt"><span class="t">${esc(v.h1Suggestion)}</span><button type="button" class="copy" style="background:var(--ink)" data-copy="${esc(v.h1Suggestion)}">Copy</button></div></div>
    <div class="card"><h3>Structured data (JSON-LD) <span class="muted small">paste inside &lt;head&gt;</span></h3><pre class="code"><button type="button" class="copy" data-copy="${esc(v.jsonLd)}">Copy</button><code>${esc(v.jsonLd)}</code></pre></div>
  </div>
  <div class="grid-2">
    <div class="card"><h3>Keyword opportunities</h3><table><thead><tr><th>Keyword</th><th>Intent</th><th>Why</th></tr></thead><tbody>${v.keywordOpportunities.map((k) => `<tr><td><b>${esc(k.keyword)}</b></td><td><span class="tag">${k.intent}</span></td><td class="small">${esc(k.why)}</td></tr>`).join("")}</tbody></table></div>
    <div class="card"><h3>Content ideas</h3><table><thead><tr><th>Idea</th><th>Keyword</th><th>Format</th></tr></thead><tbody>${v.contentIdeas.map((c) => `<tr><td>${esc(c.title)}</td><td class="small">${esc(c.targetKeyword)}</td><td class="small">${esc(c.format)}</td></tr>`).join("")}</tbody></table></div>
  </div>
  <div class="card"><div class="card-head"><h3>FAQ to add (great for Google AI Overviews &amp; ChatGPT)</h3><button type="button" class="btn btn-line btn-sm" data-copy="${esc(faqSchema(v.faq))}">Copy FAQ schema</button></div><dl class="faq">${v.faq.map((f) => `<dt>${esc(f.q)}</dt><dd>${esc(f.a)}</dd>`).join("")}</dl></div>`;
}
$("#ai-fix").addEventListener("click", (e) => {
  const b = e.target.closest("[data-preview]");
  if (!b) return;
  state.serpOverride[b.dataset.preview] = b.dataset.text;
  renderSerp();
  $("#serp").scrollIntoView({ behavior: "smooth", block: "center" });
});

/* ═════════════════ AD STUDIO ═════════════════ */
function setStep(n) {
  $$("#stepper li").forEach((li) => {
    const s = +li.dataset.step;
    li.classList.toggle("on", s === n);
    li.classList.toggle("done", s < n);
  });
}
$("#stepper").addEventListener("click", (e) => {
  const li = e.target.closest("li");
  if (!li || !li.classList.contains("done")) return;
  const s = +li.dataset.step;
  setStep(s);
  $("#sem-form").classList.toggle("hidden", s !== 1);
  $("#brief-step").classList.toggle("hidden", s !== 2 || !state.brief);
  $("#plan").classList.toggle("hidden", s !== 3);
});

function semSettings() {
  return {
    url: $("#sem-url").value.trim(),
    monthlyBudget: Number($("#sem-budget").value) || 30000,
    currency: $("#sem-cur").value,
    country: $("#sem-country").value.trim(),
    channels: $$('input[name="ch"]:checked').map((i) => i.value),
    adLang: $("#sem-adlang").value,
    explainLang: state.lang,
    notes: $("#sem-notes").value.trim(),
  };
}

$("#sem-form").addEventListener("submit", async (e) => {
  e.preventDefault();
  const s = semSettings();
  if (!s.channels.length) return toast("Pick at least one channel.", true);
  const btn = e.submitter || $("#sem-form button[type=submit]");
  btn.disabled = true;
  const p = progress($("#sem-progress"), ["Visiting your landing page", "Understanding what you sell and to whom", "Finding your selling points and seed keywords"]);
  try {
    const r = await api("api/sem/brief", { url: s.url, notes: s.notes, country: s.country });
    state.brief = r.brief;
    state.snapshot = r.snapshot;
    renderBrief();
    setStep(2);
    $("#sem-form").classList.add("hidden");
  } catch (err) {
    toast(err.message, true);
  } finally {
    p.done();
    btn.disabled = false;
  }
});

const GOALS = { leads: "Get leads / enquiries", sales: "Online sales", calls: "Phone calls", store_visits: "Store visits", app_installs: "App installs", awareness: "Brand awareness", traffic: "Website traffic" };

function tagEditor(id, items) {
  return `<div class="taglist" data-tags="${id}">${items.map((t) => `<span class="chip">${esc(t)}<button type="button" aria-label="remove">×</button></span>`).join("")}<input placeholder="add + Enter" /></div>`;
}
function readTags(id) {
  return $$(`[data-tags="${id}"] .chip`).map((c) => c.firstChild.textContent.trim()).filter(Boolean);
}
document.addEventListener("click", (e) => {
  if (e.target.matches(".taglist .chip button")) e.target.parentElement.remove();
});
document.addEventListener("keydown", (e) => {
  if (e.key === "Enter" && e.target.matches(".taglist input")) {
    e.preventDefault();
    const v = e.target.value.trim();
    if (v) e.target.insertAdjacentHTML("beforebegin", `<span class="chip">${esc(v)}<button type="button" aria-label="remove">×</button></span>`);
    e.target.value = "";
  }
});

function renderBrief() {
  const b = state.brief;
  const el = $("#brief-step");
  el.classList.remove("hidden");
  el.innerHTML = `<div class="card-head"><h3>Here's what the AI understood. Fix anything that's off.</h3><span class="muted small">Better brief = better ads</span></div>
  <div class="brief-grid">
    <label>Business name<input type="text" id="b-name" value="${esc(b.businessName)}"></label>
    <label>Category<input type="text" id="b-cat" value="${esc(b.category)}"></label>
    <label class="span2" style="grid-column:1/-1">What you sell<input type="text" id="b-offer" value="${esc(b.offering)}"></label>
    <label>Main goal<select id="b-goal">${Object.entries(GOALS).map(([k, v]) => `<option value="${k}"${k === b.primaryGoal ? " selected" : ""}>${v}</option>`).join("")}</select></label>
    <label>Tone<input type="text" id="b-tone" value="${esc(b.tone)}"></label>
    <label style="grid-column:1/-1">Target audience<textarea id="b-aud" rows="2">${esc(b.targetAudience)}</textarea></label>
    <label style="grid-column:1/-1">Selling points (USPs) <span class="muted small">(${b.usps.length ? "used in your ads, so keep only what is true" : "none found on your page. Add 2 or 3 true ones, e.g. “10 years in business”, for stronger ads"})</span>${tagEditor("usps", b.usps)}</label>
    <label style="grid-column:1/-1">Seed keywords <span class="muted small">(taken from your page; the first 4 become ad groups. Remove any a customer would not type into Google)</span>${tagEditor("seeds", b.seedKeywords)}</label>
    <label>Locations${tagEditor("locs", b.locations)}</label>
    <label>Competitors${tagEditor("comps", b.competitors)}</label>
    <label style="grid-column:1/-1">Prices / offers<input type="text" id="b-price" value="${esc(b.priceSignals)}"></label>
  </div>
  <div class="row gap" style="margin-top:18px"><button class="btn btn-solid" id="btn-build">🚀 Build my campaigns</button><span class="muted small">Takes about a minute: Google, Meta and the budget plan are written in parallel.</span></div>`;
  $("#btn-build").addEventListener("click", buildPlan);
}

function readBrief() {
  return {
    ...state.brief,
    businessName: $("#b-name").value.trim(),
    category: $("#b-cat").value.trim(),
    offering: $("#b-offer").value.trim(),
    primaryGoal: $("#b-goal").value,
    tone: $("#b-tone").value.trim(),
    targetAudience: $("#b-aud").value.trim(),
    usps: readTags("usps"),
    seedKeywords: readTags("seeds"),
    locations: readTags("locs"),
    competitors: readTags("comps"),
    priceSignals: $("#b-price").value.trim(),
  };
}

async function buildPlan(e) {
  const btn = e.currentTarget;
  btn.disabled = true;
  state.brief = readBrief();
  const s = semSettings();
  const p = progress($("#sem-progress"), ["Researching keywords and grouping by intent", "Writing Google responsive search ads", "Designing Meta audiences and creatives", "Planning budget, bids and rollout", "Reviewing your landing page", "Checking every character limit"], [
    "Everything is exported as PAUSED. Nothing spends until you switch it on.",
    "Tight ad groups (one theme each) usually mean higher Quality Score and cheaper clicks.",
    "Start with Maximize clicks for 1–2 weeks, then switch to Maximize conversions once tracking has data.",
    "On Meta, give each ad set 3–5 days before judging. Early numbers are noisy.",
  ]);
  try {
    // Each part (Google, Meta, strategy) is its own request, run in parallel, so each stays short.
    const parts = ["strategy", ...["google", "meta"].filter((c) => s.channels.includes(c))];
    const got = await Promise.all(parts.map((part) => api("api/sem/plan-part", { part, brief: state.brief, settings: s, snapshot: state.snapshot })));
    const by = Object.fromEntries(got.map((g) => [g.part, g.data]));
    state.plan = { source: got[0].source, createdAt: new Date().toISOString(), settings: got[0].settings, brief: state.brief, google: by.google || null, meta: by.meta || null, strategy: by.strategy };
    state.plan.done = {};
    save("plan", `${state.brief.businessName} · ${new Date().toLocaleDateString()}`, { plan: state.plan });
    $("#brief-step").classList.add("hidden");
    setStep(3);
    renderPlan();
  } catch (err) {
    toast(err.message, true);
  } finally {
    p.done();
    btn.disabled = false;
  }
}

/* ───────── plan rendering ───────── */
let planTab = "overview";
const COLORS = ["#0F5C4F", "#1877F2", "#9A3412", "#6B21A8", "#475569"];

function renderPlan() {
  const P = state.plan;
  const el = $("#plan");
  el.classList.remove("hidden");
  const tabs = [["overview", "📊 Overview"], P.google && ["google", "🔍 Google Search"], P.google && ["pmax", "🎯 Performance Max"], P.meta && ["meta", "📱 Facebook + Instagram"], ["landing", "🧭 Landing page"], ["launch", "✅ Launch checklist"], ["export", "⬇ Export & upload"]].filter(Boolean);
  const banner = P.source === "rules" ? `<div class="note">⚙️ <b>Smart templates mode.</b> This plan was built with rules and templates because no AI key is set yet. Keywords, ads and budgets follow best practice but are generic and in English only. Read every line before uploading. Add an AI key and rebuild for copy tailored to your business.</div>` : P.source === "demo" ? `<div class="note">🧪 Demo data: a sample business, not your website.</div>` : "";
  el.innerHTML = `${banner}<div class="plan-tabs">${tabs.map(([k, l]) => `<button data-pt="${k}" class="${k === planTab ? "active" : ""}">${l}</button>`).join("")}</div><div id="plan-body"></div>`;
  $$(".plan-tabs button", el).forEach((b) => b.addEventListener("click", () => {
    planTab = b.dataset.pt;
    renderPlan();
  }));
  const body = $("#plan-body");
  ({ overview: planOverview, google: planGoogle, pmax: planPmax, meta: planMeta, landing: planLanding, launch: planLaunch, export: planExport })[planTab](body, P);
}

function forecastFor(P, budget) {
  const e = P.strategy.estimates;
  const cl = budget / Math.max(e.cpcHigh, 0.01);
  const ch = budget / Math.max(e.cpcLow, 0.01);
  const vl = (cl * e.convRateLowPct) / 100;
  const vh = (ch * e.convRateHighPct) / 100;
  return { cl, ch, vl, vh, cpl: vh ? budget / vh : null, cph: vl ? budget / vl : null };
}

function planOverview(body, P) {
  const cur = P.settings.currency;
  const draw = (budget) => {
    const f = forecastFor(P, budget);
    $("#kpis").innerHTML = `
      <div class="kpi"><small>Monthly budget</small><b>${fmt(budget, cur)}</b><em>≈ ${fmt(budget / 30.4, cur)}/day</em></div>
      <div class="kpi"><small>Est. clicks / month</small><b>${fmt(f.cl)}–${fmt(f.ch)}</b><em>CPC ${cur} ${P.strategy.estimates.cpcLow}–${P.strategy.estimates.cpcHigh}</em></div>
      <div class="kpi"><small>Est. ${P.brief.primaryGoal === "sales" ? "sales" : "leads"} / month</small><b>${fmt(f.vl)}–${fmt(f.vh)}</b><em>conv. rate ${P.strategy.estimates.convRateLowPct}–${P.strategy.estimates.convRateHighPct}%</em></div>
      <div class="kpi"><small>Est. cost per result</small><b>${f.cpl ? fmt(f.cpl, cur) : "–"}${f.cph ? "–" + fmt(f.cph) : ""}</b><em>estimate, not live data</em></div>`;
  };
  body.innerHTML = `<div id="kpis" class="kpis"></div>
  <div class="card"><h3>What if I spend more or less?</h3><div class="slider"><span class="small muted">${cur}</span><input type="range" id="bud" min="${Math.round(P.settings.monthlyBudget * 0.25)}" max="${Math.round(P.settings.monthlyBudget * 4)}" step="${Math.max(1, Math.round(P.settings.monthlyBudget / 40))}" value="${P.settings.monthlyBudget}"><b id="bud-v">${fmt(P.settings.monthlyBudget)}</b></div><p class="small muted">${esc(P.strategy.estimates.assumptions)}</p></div>
  <div class="grid-2">
    <div class="card"><h3>Budget split</h3><div class="split">${P.strategy.budgetSplit.map((b, i) => `<div style="width:${b.percent}%;background:${COLORS[i % COLORS.length]}" title="${esc(b.channel)}">${b.percent}%</div>`).join("")}</div>${P.strategy.budgetSplit.map((b, i) => `<p class="small" style="margin-top:8px"><b style="color:${COLORS[i % COLORS.length]}">■ ${esc(b.channel)}: ${fmt((P.settings.monthlyBudget * b.percent) / 100, cur)}/mo</b><br>${esc(b.why)}</p>`).join("")}${P.google ? `<p class="small" style="margin-top:10px"><b>Google bid strategy:</b> ${esc(P.google.bidStrategy)}</p>` : ""}</div>
    <div class="card"><h3>Rollout plan</h3><div class="timeline">${P.strategy.rollout.map((r) => `<div class="tl"><b>${esc(r.period)}</b><div><b>${esc(r.focus)}</b><ul>${r.actions.map((a) => `<li>${esc(a)}</li>`).join("")}</ul></div></div>`).join("")}</div></div>
  </div>
  <div class="card"><h3>⚠️ Where money usually gets wasted</h3><ul style="padding-left:18px">${P.strategy.risks.map((r) => `<li>${esc(r)}</li>`).join("")}</ul></div>
  <div class="soon"><b>Coming in Phase 2:</b> connect Google Ads and Meta accounts to publish these campaigns directly, read live performance, and get AI optimisation suggestions you approve with one tap.</div>`;
  draw(P.settings.monthlyBudget);
  $("#bud").addEventListener("input", (e) => {
    $("#bud-v").textContent = fmt(+e.target.value);
    draw(+e.target.value);
  });
}

function txtRow(t, path, kind) {
  return `<div class="txt${t.ok === false ? " bad" : ""}"><span class="t">${esc(t.text)}</span><span class="cnt">${t.len}/${t.limit}</span><button class="icon-btn" data-rw="${path}" data-kind="${kind}" title="Rewrite with AI">✨</button><button class="icon-btn" data-copy="${esc(t.text)}">⧉</button></div>`;
}

function rsaPreview(ag, P, seed = 0) {
  const hs = ag.headlines.filter((h) => h.ok !== false);
  const ds = ag.descriptions.filter((d) => d.ok !== false);
  const pick = (arr, n) => arr.length ? Array.from({ length: n }, (_, i) => arr[(seed * 3 + i * 5) % arr.length].text).filter((v, i, a) => a.indexOf(v) === i) : [];
  let host = "";
  try { host = new URL(P.settings.url).host; } catch {}
  const links = (P.google.sitelinks || []).slice(0, 4).map((s) => esc(s.text)).join("</span><span>");
  return `<div class="gad"><div class="sp">Sponsored</div><div class="u">${esc(host)}${ag.path1 ? " › " + esc(ag.path1) : ""}${ag.path2 ? " › " + esc(ag.path2) : ""}</div><div class="h">${esc(pick(hs, 3).join(" | "))}</div><div class="ds">${esc(pick(ds, 2).join(" "))}</div>${links ? `<div class="sl"><span>${links}</span></div>` : ""}</div>`;
}

function planGoogle(body, P) {
  const g = P.google;
  body.innerHTML = `<div class="card"><div class="card-head"><h3>Campaign: ${esc(g.campaignName)}</h3><span class="tag">Search · ${esc(g.bidStrategy)}</span></div>
    <p class="small muted">Each ad group has one theme. Google mixes your 15 headlines and 4 descriptions to find the best combination. ✨ rewrites any line; red lines are over the limit and are left out of the export.</p></div>
  ${g.adGroups.map((ag, i) => `<details class="adgroup"${i === 0 ? " open" : ""}><summary>${esc(ag.name)} <span class="tag">${ag.keywords.length} keywords</span><span class="muted small">${esc(ag.theme)}</span></summary><div class="inner">
    <div class="grid-2"><div><h3>Ad preview <button class="icon-btn" data-shuffle="${i}">🔀 shuffle</button></h3><div id="rsa-${i}">${rsaPreview(ag, P)}</div></div>
    <div><h3>Keywords</h3><table><thead><tr><th>Keyword</th><th>Match</th><th>Intent</th><th>CPC*</th></tr></thead><tbody>${ag.keywords.map((k) => `<tr><td>${k.match === "exact" ? "[" + esc(k.text) + "]" : k.match === "phrase" ? '"' + esc(k.text) + '"' : esc(k.text)}${k.priority === "high" ? " ⭐" : ""}</td><td><span class="match ${k.match}">${k.match}</span></td><td class="small">${k.intent}</td><td class="small">${k.estCpcBand}</td></tr>`).join("")}</tbody></table>${ag.negatives.length ? `<p class="small" style="margin-top:8px"><b>Negatives:</b> ${ag.negatives.map(esc).join(", ")}</p>` : ""}</div></div>
    <div class="grid-2" style="margin-top:14px"><div><h3>Headlines (${ag.headlines.length}/15)</h3><div class="txtlist">${ag.headlines.map((h, j) => txtRow(h, `google.adGroups.${i}.headlines.${j}`, "headline")).join("")}</div></div>
    <div><h3>Descriptions (${ag.descriptions.length}/4)</h3><div class="txtlist">${ag.descriptions.map((d, j) => txtRow(d, `google.adGroups.${i}.descriptions.${j}`, "description")).join("")}</div><p class="small" style="margin-top:10px">Display path: /${esc(ag.path1)}/${esc(ag.path2)}</p></div></div>
  </div></details>`).join("")}
  <div class="grid-2">
    <div class="card"><h3>Sitelinks</h3>${g.sitelinks.map((s) => `<div class="txt${s.ok === false ? " bad" : ""}"><span class="t"><b>${esc(s.text)}</b> <span class="small muted">${esc(s.path)}</span><br><span class="small">${esc(s.line1)} · ${esc(s.line2)}</span></span></div>`).join("")}</div>
    <div class="card"><h3>Callouts</h3><div class="txtlist">${g.callouts.map((c) => txtRow(c, "", "headline")).join("")}</div><h3 style="margin-top:14px">Structured snippet: ${esc(g.snippet.header)}</h3><div class="chips">${g.snippet.values.map((v) => `<span class="chip">${esc(v.text)}</span>`).join("")}</div></div>
  </div>
  <div class="card"><h3>Campaign negative keywords</h3><div class="chips">${g.campaignNegatives.map((n) => `<span class="chip">−${esc(n)}</span>`).join("")}</div><p class="small muted" style="margin-top:8px">*CPC bands are AI estimates. Check real bids in Google Keyword Planner before launch.</p></div>`;
  let seed = 0;
  $$("[data-shuffle]", body).forEach((b) => b.addEventListener("click", () => {
    seed++;
    $("#rsa-" + b.dataset.shuffle).innerHTML = rsaPreview(g.adGroups[+b.dataset.shuffle], P, seed);
  }));
}

function planPmax(body, P) {
  const x = P.google.pmax;
  body.innerHTML = `<div class="note">Performance Max needs images and a logo, so build it inside Google Ads with these assets once your Search campaign has conversion data (usually after 2–4 weeks).</div>
  <div class="grid-2"><div class="card"><h3>Headlines</h3><div class="txtlist">${x.headlines.map((h, j) => txtRow(h, `google.pmax.headlines.${j}`, "headline")).join("")}</div><h3 style="margin-top:14px">Long headlines</h3><div class="txtlist">${x.longHeadlines.map((h, j) => txtRow(h, `google.pmax.longHeadlines.${j}`, "description")).join("")}</div></div>
  <div class="card"><h3>Descriptions</h3><div class="txtlist">${x.descriptions.map((h, j) => txtRow(h, `google.pmax.descriptions.${j}`, "description")).join("")}</div><h3 style="margin-top:14px">Image ideas</h3><ul style="padding-left:18px">${x.imageIdeas.map((i) => `<li>${esc(i)}</li>`).join("")}</ul><h3 style="margin-top:14px">Audience signals</h3><div class="chips">${x.audienceSignals.map((a) => `<span class="chip">${esc(a)}</span>`).join("")}</div></div></div>`;
}

const CTA_LABEL = { LEARN_MORE: "Learn more", SIGN_UP: "Sign up", SHOP_NOW: "Shop now", CONTACT_US: "Contact us", BOOK_TRAVEL: "Book now", GET_QUOTE: "Get quote", APPLY_NOW: "Apply now", DOWNLOAD: "Download", SUBSCRIBE: "Subscribe", WHATSAPP_MESSAGE: "Send WhatsApp message", CALL_NOW: "Call now", ORDER_NOW: "Order now", GET_OFFER: "Get offer" };

function planMeta(body, P) {
  const m = P.meta;
  let host = "";
  try { host = new URL(P.settings.url).host; } catch {}
  const initial = esc((P.brief.businessName || "?")[0]);
  body.innerHTML = `<div class="card"><div class="card-head"><h3>${esc(m.campaignName)}</h3><span class="tag">${esc(m.objective.replace("OUTCOME_", "").toLowerCase())} objective</span></div><p class="small">${esc(m.whyObjective)}</p><p class="small muted" style="margin-top:6px"><b>Placements:</b> ${esc(m.placementsAdvice)}</p></div>
  <h3>Audiences</h3><div class="grid-3" style="margin-bottom:18px">${m.adSets.map((s) => `<div class="audience"><h4>${esc(s.name)} <span class="tag">${s.budgetShare}%</span></h4><p class="small muted">${s.type} · ${s.ageMin}–${s.ageMax} · ${s.gender} · ${s.locations.map(esc).join(", ")}</p>${s.interests.length ? `<div class="chips" style="margin:8px 0">${s.interests.map((i) => `<span class="chip">${esc(i)}</span>`).join("")}</div>` : ""}<p class="small">${esc(s.notes)}</p></div>`).join("")}</div>
  <h3>Ads <span class="muted small">exactly how they'll look in the feed</span></h3>
  <div class="ads-grid">${m.ads.map((a, i) => `<div><div class="fb"><div class="hd"><div class="av">${initial}</div><div><div class="nm">${esc(P.brief.businessName)}</div><div class="sp2">Sponsored · 🌐</div></div></div><div class="pt">${esc(a.primaryText)}</div><div class="cr">🎨 ${esc(a.creativeBrief)}</div><div class="ft"><div><small>${esc(host)}</small><b>${esc(a.headline)}</b><small style="text-transform:none">${esc(a.description)}</small></div><button class="cta">${CTA_LABEL[a.cta] || a.cta}</button></div></div>
    <p class="small" style="margin-top:6px"><b>${esc(a.name)}</b> · ${esc(a.angle)} · ${a.format.replace("_", " ")} ${a.headlineOk === false ? '<span class="tag high">headline too long</span>' : ""} <button class="icon-btn" data-rw="meta.ads.${i}.headline" data-kind="metaHeadline">✨ headline</button> <button class="icon-btn" data-rw="meta.ads.${i}.primaryText" data-kind="metaPrimary">✨ text</button></p></div>`).join("")}</div>`;
}

function planLanding(body, P) {
  const l = P.strategy.landingPage;
  const col = l.messageMatchScore >= 75 ? "good" : l.messageMatchScore >= 50 ? "ni" : "poor";
  body.innerHTML = `<div class="grid-2"><div class="card"><h3>Ad ↔ page message match</h3><div class="lp-score ${col}">${l.messageMatchScore}<span class="small muted">/100</span></div><p class="small muted">How well your page delivers what the ads promise. Low match = paying for clicks that bounce.</p>
    <h3 style="margin-top:14px">Working well</h3><ul style="padding-left:18px">${l.strengths.map((s) => `<li>${esc(s)}</li>`).join("")}</ul></div>
    <div class="card"><h3>Suggested headline</h3><div class="opt"><span class="t">${esc(l.headlineSuggestion)}</span><button class="icon-btn" data-copy="${esc(l.headlineSuggestion)}">⧉</button></div><h3 style="margin-top:12px">Suggested call to action</h3><div class="opt"><span class="t">${esc(l.ctaSuggestion)}</span><button class="icon-btn" data-copy="${esc(l.ctaSuggestion)}">⧉</button></div>
    <p style="margin-top:14px"><button class="btn btn-line btn-sm" id="lp-audit">🩺 Run full SEO + speed scan on this page</button></p></div></div>
  <div class="card"><h3>Fix before spending</h3>${l.issues.map((x) => `<details class="check-row" open><summary><span class="st-dot st-${x.impact === "high" ? "fail" : "warn"}">!</span><span class="ttl">${esc(x.issue)}</span><span class="tag ${x.impact}">${x.impact}</span></summary><div class="check-body"><div class="fix"><b>Fix:</b> ${esc(x.fix)}</div></div></details>`).join("")}</div>
  <div class="card"><h3>Conversion tracking</h3><table><thead><tr><th>Conversion</th><th>How to set it up</th></tr></thead><tbody>${P.strategy.tracking.conversions.map((c) => `<tr><td><b>${esc(c.name)}</b></td><td class="small">${esc(c.how)}</td></tr>`).join("")}</tbody></table>
  <h3 style="margin-top:14px">UTM templates</h3><div class="opt"><span class="t small"><b>Google</b> ${esc(P.strategy.tracking.utm.google)}</span><button class="icon-btn" data-copy="${esc(P.strategy.tracking.utm.google)}">⧉</button></div><div class="opt"><span class="t small"><b>Meta</b> ${esc(P.strategy.tracking.utm.meta)}</span><button class="icon-btn" data-copy="${esc(P.strategy.tracking.utm.meta)}">⧉</button></div></div>`;
  $("#lp-audit").addEventListener("click", () => {
    $("#seo-url").value = P.settings.url;
    showView("seo");
    $("#seo-form").requestSubmit();
  });
}

function planLaunch(body, P) {
  P.done ||= {};
  const items = P.strategy.launchChecklist;
  const done = items.filter((_, i) => P.done[i]).length;
  body.innerHTML = `<div class="card"><div class="card-head"><h3>Launch checklist</h3><span class="pill ${done === items.length ? "pass" : "warn"}">${done}/${items.length} done</span></div><ul class="todo">${items.map((t, i) => `<li class="${P.done[i] ? "done" : ""}"><input type="checkbox" data-i="${i}" ${P.done[i] ? "checked" : ""} id="todo-${i}"><span><label for="todo-${i}" style="font-weight:400">${esc(t)}</label></span></li>`).join("")}</ul></div>`;
  $$(".todo input", body).forEach((c) => c.addEventListener("change", () => {
    P.done[c.dataset.i] = c.checked;
    save("plan", `${P.brief.businessName} · ${new Date(P.createdAt).toLocaleDateString()}`, { plan: P });
    planLaunch(body, P);
  }));
}

async function download(kind) {
  try {
    const res = await api(`api/sem/export/${kind}`, { plan: state.plan }, { raw: true });
    const blob = await res.blob();
    const name = (res.headers.get("content-disposition") || "").match(/filename="(.+?)"/)?.[1] || kind + ".csv";
    const a = Object.assign(document.createElement("a"), { href: URL.createObjectURL(blob), download: name });
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 2000);
  } catch (e) {
    toast(e.message, true);
  }
}

function planExport(body, P) {
  body.innerHTML = `<div class="note">🛡️ Every campaign, ad set and ad in these files is <b>PAUSED</b>. Review in Google Ads / Ads Manager, then switch on when ready. Platforms sometimes rename columns; both tools let you map columns during import.</div>
  <div class="export">
    ${P.google ? `<div class="card"><h3>Google Ads Editor</h3><p class="small muted">Campaign, ad groups, keywords, negatives, responsive search ads, sitelinks and callouts in one file.</p>
      <ol><li>Install <a href="https://ads.google.com/intl/en_in/home/tools/ads-editor/" target="_blank" rel="noopener">Google Ads Editor</a> and download your account.</li><li><b>Account → Import → From file…</b> and pick this CSV.</li><li>Review changes, set location &amp; language targeting on the campaign.</li><li>Click <b>Post</b>. The campaign stays paused until you enable it.</li></ol>
      <div class="row gap"><button class="btn btn-solid btn-sm" data-dl="google-ads-editor">⬇ Google Ads Editor CSV</button><button class="btn btn-line btn-sm" data-dl="keywords">⬇ Keyword sheet</button></div></div>` : ""}
    ${P.meta ? `<div class="card"><h3>Meta Ads Manager</h3><p class="small muted">Campaign, ad sets and ads with copy and CTAs. Images/videos are added in Ads Manager.</p>
      <ol><li>Open <a href="https://adsmanager.facebook.com/" target="_blank" rel="noopener">Ads Manager</a> → <b>⋯ (more)</b> → <b>Import ads in bulk</b>.</li><li>Upload this CSV and map any unmatched columns.</li><li>Add interests from the audience sheet, upload creatives, pick your Page.</li><li>Publish. Everything stays paused until you turn it on.</li></ol>
      <div class="row gap"><button class="btn btn-solid btn-sm" data-dl="meta-bulk">⬇ Meta bulk import CSV</button><button class="btn btn-line btn-sm" data-dl="meta-audiences">⬇ Audience sheet</button></div></div>` : ""}
    <div class="card"><h3>Full plan</h3><p class="small muted">Everything above as JSON, to keep or share.</p><button class="btn btn-line btn-sm" id="dl-json">⬇ Plan (JSON)</button></div>
    <div class="card soon" style="margin:0"><h3>🔌 Direct publishing (Phase 2)</h3><p>Connect Google Ads and Meta to push this plan in one click, with your approval required for every change and daily budget caps.</p></div>
  </div>`;
  $$("[data-dl]", body).forEach((b) => b.addEventListener("click", () => download(b.dataset.dl)));
  $("#dl-json").addEventListener("click", () => {
    const a = Object.assign(document.createElement("a"), { href: URL.createObjectURL(new Blob([JSON.stringify(P, null, 2)], { type: "application/json" })), download: "campaign-plan.json" });
    a.click();
  });
}

/* ───────── AI rewrite dialog ───────── */
let rw = null;
function getPath(obj, path) {
  return path.split(".").reduce((o, k) => o?.[k], obj);
}
function setPath(obj, path, val) {
  const ks = path.split(".");
  const last = ks.pop();
  ks.reduce((o, k) => o[k], obj)[last] = val;
}
document.addEventListener("click", (e) => {
  const b = e.target.closest("[data-rw]");
  if (!b || !b.dataset.rw) return;
  const cur = getPath(state.plan, b.dataset.rw);
  rw = { path: b.dataset.rw, kind: b.dataset.kind, text: typeof cur === "string" ? cur : cur.text };
  $("#rw-orig").textContent = "Original: " + rw.text;
  $("#rw-out").innerHTML = "";
  $("#rw-instr").value = "";
  $("#rewrite-dlg").showModal();
});
$("#rw-go").addEventListener("click", async (e) => {
  const btn = e.currentTarget;
  btn.disabled = true;
  btn.textContent = "Writing…";
  try {
    const adLang = state.plan.settings.adLang === "bilingual" ? "en" : state.plan.settings.adLang;
    const r = await api("api/ai/rewrite", { text: rw.text, kind: rw.kind, lang: adLang, instruction: $("#rw-instr").value, context: `${state.plan.brief.businessName}: ${state.plan.brief.offering}. USPs: ${state.plan.brief.usps.join("; ")}` });
    $("#rw-out").innerHTML = r.variants.map((v, i) => `<div class="txt${v.ok ? "" : " bad"}"><span class="t">${esc(v.text)}</span><span class="cnt">${v.len}/${v.limit}</span><button type="button" class="btn btn-solid btn-sm" data-use="${i}" ${v.ok ? "" : "disabled"}>Use</button></div>`).join("");
    $$("[data-use]", $("#rw-out")).forEach((u) => u.addEventListener("click", () => {
      const v = r.variants[+u.dataset.use];
      const cur = getPath(state.plan, rw.path);
      setPath(state.plan, rw.path, typeof cur === "string" ? v.text : { ...cur, text: v.text, len: v.len, ok: v.ok });
      if (rw.path.endsWith(".headline")) getPath(state.plan, rw.path.replace(/\.headline$/, "")).headlineOk = v.ok;
      $("#rewrite-dlg").close();
      save("plan", `${state.plan.brief.businessName} · ${new Date(state.plan.createdAt).toLocaleDateString()}`, { plan: state.plan });
      renderPlan();
      toast("Updated ✓");
    }));
  } catch (err) {
    toast(err.message, true);
  } finally {
    btn.disabled = false;
    btn.textContent = "Give me 5 options";
  }
});

/* ───────── mode (AI vs smart templates) ───────── */
const isAI = () => state.health?.mode === "ai";
const MODE_INFO = {
  ai: ["✨ AI mode", "Claude writes the fix plans, briefs and ads for your business."],
  rules: ["⚙️ Smart templates mode", "No AI key on the server yet. Everything still works using built-in rules and templates (English only). Add a Claude key in config.php and it switches to AI mode by itself."],
  demo: ["🧪 Demo mode", "Showing sample data (SEM_MOCK_AI=1), not real analysis."],
};
function applyMode() {
  const m = state.health?.mode || "rules";
  const [label, tip] = MODE_INFO[m];
  const b = $("#mode-badge");
  b.textContent = label;
  b.title = tip;
  b.className = "mode " + m;
  b.onclick = () => toast(tip);
  $("#foot-status").textContent = m === "ai" ? `AI ready (${state.health.model})` : tip;
  if (m === "rules") {
    $("#rules-hint").classList.remove("hidden");
    $("#rules-hint").textContent = "⚙️ Smart templates mode: ads will be written in English from your website's content. Copy tailored to your business switches on once an AI key is added.";
    $("#btn-ai-fix").textContent = "⚡ Get fix plan";
  }
}

/* ───────── boot ───────── */
setLang(state.lang);
fetch("api/health").then((r) => r.json()).then((h) => {
  state.health = h;
  applyMode();
  applyLocalMode();
}).catch(() => {});
const startView = location.hash.slice(1);
// local.js (loaded right after this file) adds the Maps, Clients and Report views.
if (["seo", "sem", "leak", "maps", "clients", "saved"].includes(startView)) document.addEventListener("DOMContentLoaded", () => showView(startView));
const qp = new URLSearchParams(location.search).get("url");
if (qp) $("#seo-url").value = qp;

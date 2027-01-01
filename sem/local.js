/* Thedal: Maps check, client list and the simple client report. Uses helpers from app.js ($, esc, api, toast, state, showView). */

state.maps = null; // the Maps listing picked for the report
state.client = null; // the client being worked on
state.agency = null;
let clientsCache = [];

/* ───────── Tamil lines for the client report ───────── */
const TA_CAT = {
  technical: "Google உங்கள் இணையதளத்தை சரியாக படிக்க முடியவில்லை. இதனால் தேடலில் பின்னால் போகிறீர்கள்.",
  onpage: "Google தேடல் முடிவில் உங்கள் பெயரும் விளக்கமும் சரியாக தெரியவில்லை. அதனால் குறைவானவர்களே கிளிக் செய்கிறார்கள்.",
  content: "பக்கத்தில் போதுமான தகவல் இல்லை. வாடிக்கையாளருக்கு நம்பிக்கை வருவது கடினம்.",
  performance: "மொபைலில் பக்கம் மெதுவாக திறக்கிறது. காத்திருக்காமல் பலர் வெளியேறுகிறார்கள்.",
  schema: "உங்கள் தொழில் விவரங்கள் (முகவரி, நேரம், சேவைகள்) Google-க்கு தெளிவாக சொல்லப்படவில்லை.",
  social: "WhatsApp, Facebook-ல் பகிரும்போது உங்கள் இணைப்பு படம் இல்லாமல் சாதாரணமாக தெரிகிறது.",
  ai: "ChatGPT, Google AI பதில்களில் உங்கள் தொழில் வரும் வாய்ப்பு குறைவு.",
  local: "அருகில் தேடுபவர்கள் உங்களை அழைக்கவோ, வழி கண்டுபிடிக்கவோ சிரமப்படுகிறார்கள்.",
};
const TA_LOCAL = {
  "tap-to-call": "மொபைலில் ஒரே தொடுதலில் அழைக்கும் வசதி இல்லை.",
  whatsapp: "WhatsApp-ல் தொடர்பு கொள்ளும் பட்டன் இல்லை.",
  "maps-link": "இணையதளத்தில் Google Maps வழிகாட்டி இணைப்பு இல்லை.",
  address: "முழு முகவரியும் PIN code-ம் பக்கத்தில் இல்லை.",
  hours: "திறக்கும் நேரம் பக்கத்தில் குறிப்பிடப்படவில்லை.",
};
const TA_MAPS = {
  status: "Google Maps-ல் கடை மூடப்பட்டதாக காட்டுகிறது. வாடிக்கையாளர்கள் வரமாட்டார்கள்.",
  rating: "Google மதிப்பீடு (rating) குறைவாக உள்ளது அல்லது இன்னும் இல்லை.",
  reviews: "Reviews குறைவு. அதிக reviews உள்ள கடைகளே Maps-ல் மேலே வருகின்றன.",
  phone: "Maps-ல் தொலைபேசி எண் இல்லை. வாடிக்கையாளர் நேரடியாக அழைக்க முடியாது.",
  website: "Maps-ல் இணையதள இணைப்பு இல்லை.",
  hours: "திறக்கும் நேரம் Maps-ல் இல்லை. மக்கள் வேறு கடைக்கு போகிறார்கள்.",
  photos: "Maps-ல் புகைப்படங்கள் குறைவு. கடையை அடையாளம் காண்பது கடினம்.",
};
const TA = {
  title: "உங்கள் Google ஆரோக்கிய அறிக்கை",
  web: "இணையதள மதிப்பெண்",
  maps: "Google Maps மதிப்பெண்",
  problems: "முக்கிய பிரச்சனைகள்",
  good: "நன்றாக உள்ளவை",
  next: "அடுத்த படி",
  nextLine: "இந்த பிரச்சனைகளை எப்படி சரி செய்வது என்று 15 நிமிடத்தில் இலவசமாக விளக்குகிறோம். அழைக்கவும் அல்லது WhatsApp செய்யவும்.",
  outOf: "/ 100",
  noSite: "இணையதளம் இல்லை. வாடிக்கையாளர்கள் உங்களை பற்றி அறிய ஒரு எளிய பக்கம் தேவை.",
};

/* ───────── modes ───────── */
function applyLocalMode() {
  const h = state.health || {};
  $("#maps-nokey").classList.toggle("hidden", !!h.placesKey);
  if ($("#view-clients").classList.contains("active")) loadClients(); // page opened straight on #clients
  fetch("api/agency").then((r) => r.json()).then((a) => (state.agency = a)).catch(() => {});
}

/* ───────── current client bar ───────── */
function setClient(c) {
  state.client = c;
  const bar = $("#client-bar");
  if (!c) return bar.classList.add("hidden");
  bar.classList.remove("hidden");
  bar.innerHTML = `<span>Working on <b>${esc(c.name)}</b>${c.town ? " · " + esc(c.town) : ""}. Scans and Maps checks are saved to this client.</span><button class="icon-btn" id="client-bar-x">Stop</button>`;
  $("#client-bar-x").onclick = () => setClient(null);
}

async function logToClient(entry) {
  if (!state.client || !state.health?.clients) return;
  try {
    const r = await api("api/clients/log", { id: state.client.id, ...entry });
    state.client = r.client;
    toast(`Saved to ${r.client.name} ✓`);
  } catch (e) {
    toast(e.message, true);
  }
}

function onAuditDone() {
  state.maps = state.maps && state.client ? state.maps : null;
  const a = state.audit;
  logToClient({ kind: "seo", score: a.score, url: a.finalUrl, issues: a.counts.fail + a.counts.warn });
}

/* ═════════════════ MAPS CHECK ═════════════════ */
$("#maps-form").addEventListener("submit", async (e) => {
  e.preventDefault();
  const btn = e.submitter || $("#maps-form button");
  btn.disabled = true;
  $("#maps-result").innerHTML = "";
  const p = progress($("#maps-progress"), ["Searching Google Maps", "Reading rating, reviews, hours and photos", "Scoring the listing"]);
  try {
    const r = await api("api/local/maps", { query: $("#maps-q").value.trim() });
    state.mapsResults = r.places;
    renderMaps();
  } catch (err) {
    toast(err.message, true);
  } finally {
    p.done();
    btn.disabled = false;
  }
});

function scoreColor(s) {
  return s >= 80 ? "var(--pass)" : s >= 55 ? "var(--warn)" : "var(--fail)";
}

function renderMaps() {
  const list = state.mapsResults || [];
  if (!list.length) {
    $("#maps-result").innerHTML = `<div class="card muted">No Google Maps listing found. Try the exact name on the shop board plus the area. If there really is none, that is the first thing to fix: create a Google Business Profile.</div>`;
    return;
  }
  $("#maps-result").innerHTML = (list.length > 1 ? `<p class="muted small" style="margin-bottom:10px">${list.length} matches. Pick the right one for the report.</p>` : "") + list.map((p, i) => `
    <div class="card maps-card">
      <div class="card-head">
        <div><h3>${esc(p.name)}</h3><p class="muted small">${esc(p.type ? p.type + " · " : "")}${esc(p.address)}</p></div>
        <div class="mini-score" style="--c:${scoreColor(p.score)}"><b>${p.score}</b><small>/100</small></div>
      </div>
      <div class="pills">
        <span class="pill">${p.rating ?? "–"} ★</span><span class="pill">${p.reviews} reviews</span><span class="pill">${p.photos}${p.photos >= 10 ? "+" : ""} photos</span>
        ${p.mapsUrl ? `<a class="pill" href="${esc(p.mapsUrl)}" target="_blank" rel="noopener">Open in Maps ↗</a>` : ""}
      </div>
      ${p.checks.map((c) => `<div class="check-row"><div class="row gap" style="flex-wrap:nowrap"><span class="st-dot st-${c.status}">${STATUS_ICON[c.status]}</span><span class="ttl">${esc(c.title)}</span></div><div class="check-body">${esc(c.detail)}${c.fix ? `<div class="fix"><b>How to fix:</b> ${esc(c.fix)}</div>` : ""}</div></div>`).join("")}
      <div class="row gap" style="margin-top:14px"><button class="btn btn-lime" data-pick="${i}">Use in client report →</button></div>
    </div>`).join("");
}

$("#maps-result").addEventListener("click", (e) => {
  const b = e.target.closest("[data-pick]");
  if (!b) return;
  state.maps = state.mapsResults[+b.dataset.pick];
  logToClient({ kind: "maps", score: state.maps.score, rating: state.maps.rating, reviews: state.maps.reviews });
  showView("report");
});

/* ═════════════════ CLIENTS ═════════════════ */
const STAGE_LABEL = { lead: "Lead", "audit-sent": "Audit sent", active: "Active", paused: "Paused", lost: "Lost" };
const PKG_LABEL = { "": "–", starter: "Starter", growth: "Growth", "website-growth": "Website + Growth", custom: "Custom" };

async function loadClients() {
  if (!state.health) return; // applyLocalMode calls this again once the server has answered
  const on = !!state.health?.clients;
  $("#clients-off").classList.toggle("hidden", on);
  $("#clients-on").classList.toggle("hidden", !on);
  if (!on) return;
  try {
    clientsCache = (await api("api/clients/list", {})).clients;
    renderClients();
  } catch (e) {
    toast(e.message, true);
  }
}

const last = (c, kind) => (c.history || []).find((h) => h.kind === kind);

function renderClients() {
  const active = clientsCache.filter((c) => c.stage === "active");
  const mrr = {}; // per currency, never added together
  for (const c of active) if (+c.fee) mrr[c.currency || "INR"] = (mrr[c.currency || "INR"] || 0) + +c.fee;
  const leads = clientsCache.filter((c) => c.stage === "lead" || c.stage === "audit-sent").length;
  $("#clients-stats").innerHTML = `
    <div class="card stat"><small>Active clients</small><b>${active.length}</b></div>
    <div class="card stat"><small>Monthly income (active)</small><b>${Object.entries(mrr).map(([cur, n]) => fmt(n, cur)).join(" + ") || "0"}</b></div>
    <div class="card stat"><small>Leads to follow up</small><b>${leads}</b></div>`;
  if (!clientsCache.length) {
    $("#clients-list").innerHTML = `<div class="card muted">No clients yet. Add your first lead: any shop, clinic or school you plan to visit.</div>`;
    return;
  }
  const order = { active: 0, "audit-sent": 1, lead: 2, paused: 3, lost: 4 };
  const list = [...clientsCache].sort((a, b) => order[a.stage] - order[b.stage] || a.name.localeCompare(b.name));
  $("#clients-list").innerHTML = `<div class="card table-wrap"><table class="clients">
    <thead><tr><th>Client</th><th>Stage</th><th>Package</th><th>Fee / month</th><th>Website</th><th>Maps</th><th></th></tr></thead>
    <tbody>${list.map((c) => {
      const s = last(c, "seo");
      const m = last(c, "maps");
      return `<tr>
        <td><b>${esc(c.name)}</b><div class="muted small">${esc([c.contact, c.phone, c.town].filter(Boolean).join(" · "))}</div>${c.notes ? `<div class="small note-line">${esc(c.notes)}</div>` : ""}</td>
        <td><span class="stage st-${c.stage}">${STAGE_LABEL[c.stage] || c.stage}</span></td>
        <td>${PKG_LABEL[c.package] ?? esc(c.package)}</td>
        <td>${c.fee ? esc(fmt(+c.fee, c.currency || "INR")) : "–"}</td>
        <td>${s ? `<b style="color:${scoreColor(s.score)}">${s.score}</b> <span class="muted small">${new Date(s.date).toLocaleDateString()}</span>` : `<span class="muted small">${c.website ? "not scanned" : "no site"}</span>`}</td>
        <td>${m ? `<b style="color:${scoreColor(m.score)}">${m.score}</b> <span class="muted small">${m.rating ?? "–"}★ ${m.reviews}</span>` : `<span class="muted small">not checked</span>`}</td>
        <td class="actions">
          ${c.website ? `<button class="btn btn-line btn-sm" data-act="scan" data-id="${c.id}">Scan site</button>` : ""}
          <button class="btn btn-line btn-sm" data-act="maps" data-id="${c.id}">Maps</button>
          <button class="btn btn-line btn-sm" data-act="report" data-id="${c.id}">Report</button>
          <button class="icon-btn" data-act="edit" data-id="${c.id}">Edit</button>
          <button class="icon-btn" data-act="del" data-id="${c.id}">Delete</button>
        </td></tr>`;
    }).join("")}</tbody></table></div>`;
}

function openClientForm(c = {}) {
  $("#client-form").classList.remove("hidden");
  $("#client-form-title").textContent = c.id ? `Edit ${c.name}` : "New client";
  const f = { id: c.id, name: c.name, contact: c.contact, phone: c.phone, town: c.town, website: c.website, maps: c.mapsQuery, stage: c.stage || "lead", package: c.package || "", fee: c.fee || 0, currency: c.id ? c.currency || "INR" : homeCur, notes: c.notes };
  for (const [k, v] of Object.entries(f)) $("#c-" + k).value = v ?? "";
  $("#c-name").focus();
}
$("#btn-add-client").addEventListener("click", () => openClientForm());
$("#btn-cancel-client").addEventListener("click", () => $("#client-form").classList.add("hidden"));
$("#client-form").addEventListener("submit", async (e) => {
  e.preventDefault();
  const v = (k) => $("#c-" + k).value.trim();
  try {
    const r = await api("api/clients/save", { id: v("id"), name: v("name"), contact: v("contact"), phone: v("phone"), town: v("town"), website: v("website"), mapsQuery: v("maps"), stage: v("stage"), package: v("package"), fee: +v("fee") || 0, currency: v("currency"), notes: v("notes") });
    toast(`Saved ${r.client.name} ✓`);
    $("#client-form").classList.add("hidden");
    if (state.client?.id === r.client.id) setClient(r.client);
    loadClients();
  } catch (err) {
    toast(err.message, true);
  }
});

$("#clients-list").addEventListener("click", async (e) => {
  const b = e.target.closest("[data-act]");
  if (!b) return;
  const c = clientsCache.find((x) => x.id === b.dataset.id);
  if (!c) return;
  const act = b.dataset.act;
  if (act === "edit") return openClientForm(c);
  if (act === "del") {
    if (!confirm(`Delete ${c.name} and its score history?`)) return;
    try {
      await api("api/clients/delete", { id: c.id });
      if (state.client?.id === c.id) setClient(null);
      loadClients();
    } catch (err) {
      toast(err.message, true);
    }
    return;
  }
  if (state.client?.id !== c.id) {
    state.maps = null;
    state.audit = null;
  }
  setClient(c);
  if (act === "scan") {
    showView("seo");
    $("#seo-url").value = c.website;
    $("#seo-form").requestSubmit();
  } else if (act === "maps") {
    showView("maps");
    $("#maps-q").value = c.mapsQuery || [c.name, c.town].filter(Boolean).join(" ");
    if (state.health?.placesKey) $("#maps-form").requestSubmit();
  } else if (act === "report") {
    showView("report");
  }
});

/* ═════════════════ CLIENT REPORT ═════════════════ */
let repLang = "en";
$("#rep-lang").addEventListener("click", (e) => {
  const b = e.target.closest("button");
  if (!b) return;
  repLang = b.dataset.l;
  $$("#rep-lang button").forEach((x) => x.classList.toggle("active", x === b));
  renderReport();
});
$("#rep-print").addEventListener("click", () => window.print());
$("#rep-back").addEventListener("click", () => showView(state.audit ? "seo" : state.maps ? "maps" : "clients"));
$("#btn-client-report").addEventListener("click", () => showView("report"));

// Fix text that is only code (meant for the web developer) is left out of the owner's report.
const plainFix = (f) => (f && !/[<>{}]/.test(f) ? f : "");

/** Two lines, English and Tamil, as the language switch asks. */
function bi(en, ta, tag = "span") {
  const out = [];
  if (repLang !== "ta" && en) out.push(`<${tag} class="en">${esc(en)}</${tag}>`);
  if (repLang !== "en" && ta) out.push(`<${tag} class="ta">${esc(ta)}</${tag}>`);
  return out.join("");
}

function reportProblems() {
  const imp = { high: 0, medium: 1, low: 2 };
  const out = [];
  if (state.maps) {
    for (const c of state.maps.checks) if (c.status !== "pass") out.push({ w: c.status === "fail" ? 0 : 1.5, en: c.title + ". " + c.detail, ta: TA_MAPS[c.id] || "", fix: c.fix, where: "Google Maps" });
  }
  if (state.audit) {
    const seen = new Set();
    for (const c of state.audit.checks.filter((x) => x.status === "fail" || x.status === "warn").sort((x, y) => imp[x.impact] - imp[y.impact])) {
      // One Tamil line per category is enough, except the local ones which each have their own.
      const ta = c.category === "local" ? TA_LOCAL[c.id] || TA_CAT.local : seen.has(c.category) ? "" : TA_CAT[c.category] || "";
      seen.add(c.category);
      out.push({ w: imp[c.impact] + (c.status === "warn" ? 0.5 : 0) + (c.category === "local" ? -0.5 : 0), en: c.title + ". " + c.detail, ta, fix: plainFix(c.fix), where: "Website" });
    }
  }
  return out.sort((a, b) => a.w - b.w).slice(0, 8);
}

function reportGood() {
  const out = [];
  if (state.maps) out.push(...state.maps.checks.filter((c) => c.status === "pass").map((c) => c.title));
  if (state.audit) {
    const pass = state.audit.checks.filter((c) => c.status === "pass" && c.category !== "technical");
    out.push(...pass.slice(0, 6).map((c) => c.title));
  }
  return out.slice(0, 8);
}

function ringSvg(score) {
  const off = 327 - (327 * score) / 100;
  return `<svg viewBox="0 0 120 120" class="rep-ring"><circle cx="60" cy="60" r="52" fill="none" stroke="#ECE9E1" stroke-width="11"/><circle cx="60" cy="60" r="52" fill="none" stroke="${scoreColor(score)}" stroke-width="11" stroke-linecap="round" stroke-dasharray="327" stroke-dashoffset="${off}" transform="rotate(-90 60 60)"/><text x="60" y="70" text-anchor="middle" font-size="34" font-weight="700" fill="#0E1512">${score}</text></svg>`;
}

function renderReport() {
  const a = state.audit;
  const m = state.maps;
  const c = state.client;
  const ag = state.agency || {};
  $("#rep-hint").textContent = !a && !m ? "" : !m ? "Tip: add a Maps check for a fuller report." : !a && c?.website ? "Tip: scan the website too." : "";
  if (!a && !m) {
    $("#report").innerHTML = `<div class="card muted">Run an SEO Doctor scan or a Maps check first (or both), then open the report.</div>`;
    return;
  }
  const name = c?.name || m?.name || a?.page.siteName || a?.page.host || "";
  const date = new Date().toLocaleDateString("en-GB", { day: "numeric", month: "long", year: "numeric" });
  const probs = reportProblems();
  const good = reportGood();
  const contact = [ag.phone && `📞 ${ag.phone}`, ag.whatsapp && `WhatsApp wa.me/${ag.whatsapp}`, ag.email && `✉ ${ag.email}`, ag.website && ag.website.replace(/^https?:\/\//, "")].filter(Boolean);
  $("#report").innerHTML = `
    <header class="rep-head">
      <div><div class="rep-brand"><span class="brand-mark">த</span>${esc(ag.name || "Thedal Digital")}</div><div class="muted small">${esc(ag.person || "")}</div></div>
      <div class="rep-date muted small">${esc(date)}</div>
    </header>
    <h1 class="rep-title">${bi("Your Google health report", TA.title, "span")}</h1>
    <p class="rep-for">${esc(name)}${a ? ` · <span class="muted">${esc(a.page.host)}</span>` : ""}${m?.address ? `<br><span class="muted small">${esc(m.address)}</span>` : ""}</p>

    <div class="rep-scores">
      ${a ? `<div class="rep-score">${ringSvg(a.score)}<div>${bi("Website score", TA.web, "b")}<p class="muted small">${a.counts.fail} critical · ${a.counts.warn} to improve · ${a.counts.pass} OK</p></div></div>` : `<div class="rep-score"><div>${bi("No website", TA.noSite, "b")}</div></div>`}
      ${m ? `<div class="rep-score">${ringSvg(m.score)}<div>${bi("Google Maps score", TA.maps, "b")}<p class="muted small">${m.rating ?? "–"} ★ · ${m.reviews} reviews · ${m.photos}${m.photos >= 10 ? "+" : ""} photos</p></div></div>` : ""}
    </div>

    <h2>${bi("Top problems", TA.problems)}</h2>
    ${probs.length ? `<ol class="rep-problems">${probs.map((p) => `<li><span class="rep-where">${p.where}</span>${bi(p.en, p.ta, "div")}${p.fix && repLang !== "ta" ? `<div class="rep-fix">Fix: ${esc(p.fix)}</div>` : ""}</li>`).join("")}</ol>` : `<p>${bi("No major problems found. Well done.", "பெரிய பிரச்சனைகள் இல்லை. நன்று.")}</p>`}

    ${good.length ? `<h2>${bi("What is working", TA.good)}</h2><ul class="rep-good">${good.map((g) => `<li>✓ ${esc(g)}</li>`).join("")}</ul>` : ""}

    <div class="rep-next">
      <h2>${bi("Next step", TA.next)}</h2>
      ${bi("We can explain how to fix these in a free 15-minute call. Call or message us.", TA.nextLine, "p")}
      ${contact.length ? `<p class="rep-contact">${contact.map(esc).join(" &nbsp;·&nbsp; ")}</p>` : `<p class="muted small no-print">Add AGENCY_PHONE and AGENCY_WHATSAPP in config.php to print your contact details here.</p>`}
    </div>
    <p class="rep-foot muted small">${bi("Checked with Thedal on " + date + ". Google results change over time.", "")}</p>`;
}

/* Ad Leak Finder: reads a Google Ads "Search terms" report in the browser and shows the spend
   that brought nothing, why, and a ready block list. Nothing is uploaded. No AI and no API key.
   The first half (Leak) is plain logic and is tested with: node --test tests/leak.test.js */
const Leak = (() => {
  /* ───────── reading the file ───────── */
  // Google's "Excel .csv" download is UTF-16 with tabs; the plain .csv is UTF-8 with commas.
  function decode(buf) {
    const b = new Uint8Array(buf);
    if (b[0] === 0x50 && b[1] === 0x4b) throw new Error("xlsx");
    const enc = b[0] === 0xff && b[1] === 0xfe ? "utf-16le" : b[0] === 0xfe && b[1] === 0xff ? "utf-16be" : b.length > 3 && b[1] === 0 && b[3] === 0 ? "utf-16le" : "utf-8";
    return new TextDecoder(enc).decode(b).replace(/^\ufeff/, "");
  }

  function split(text, d) {
    const rows = [];
    let row = [], cell = "", q = false;
    for (let i = 0; i < text.length; i++) {
      const ch = text[i];
      if (q) {
        if (ch === '"' && text[i + 1] === '"') (cell += '"'), i++;
        else if (ch === '"') q = false;
        else cell += ch;
      } else if (ch === '"' && cell === "") q = true;
      else if (ch === d) row.push(cell), (cell = "");
      else if (ch === "\n" || ch === "\r") {
        if (ch === "\r" && text[i + 1] === "\n") i++;
        row.push(cell), rows.push(row), (row = []), (cell = "");
      } else cell += ch;
    }
    if (cell || row.length) row.push(cell), rows.push(row);
    return rows;
  }

  // "₹1,23,456.50", "1.234,56" (European) and "--" all become numbers.
  function num(v) {
    let s = String(v ?? "").replace(/[^\d.,-]/g, "");
    if (/^-?[\d.]*,\d{1,2}$/.test(s)) s = s.replace(/\./g, "").replace(",", ".");
    return Number(s.replace(/,/g, "")) || 0;
  }

  const COLS = {
    term: /^search terms?$/i, status: /^added ?\/ ?excluded$/i, campaign: /^campaign$/i, keyword: /^keyword$/i, currency: /^currency( code)?$/i,
    clicks: /^clicks$/i, cost: /^(cost|spend|amount spent)( \(.*\))?$/i, conv: /^(conversions|conv\.)$/i,
  };

  function parse(text) {
    for (const d of ["\t", ",", ";"]) {
      const rows = split(text, d);
      const hi = rows.slice(0, 30).findIndex((r) => r.some((c) => COLS.term.test(c.trim())));
      if (hi < 0) continue;
      const head = rows[hi].map((c) => c.trim());
      if (head.length < 2) continue;
      const at = Object.fromEntries(Object.entries(COLS).map(([k, re]) => [k, head.findIndex((h) => re.test(h))]));
      if (at.cost < 0) throw new Error("nocost");
      const get = (r, k) => (at[k] >= 0 ? (r[at[k]] ?? "").trim() : "");
      const out = { rows: [], hasConv: at.conv >= 0, currency: "", period: "", hidden: 0 };
      const range = rows.slice(0, hi).map((r) => r.join(d === "\t" ? " " : d).trim()).find((l) => /\d{4}/.test(l) && /[-–]/.test(l));
      out.period = (range || "").slice(0, 80);
      for (const r of rows.slice(hi + 1)) {
        const term = get(r, "term");
        const first = (r.find((c) => c.trim()) || "").trim();
        if (/^total\b/i.test(first) || /^total:/i.test(term)) {
          if (/other search terms/i.test(r.join(" "))) out.hidden += num(get(r, "cost"));
          continue;
        }
        if (!term || term === "--") continue;
        out.currency ||= get(r, "currency");
        out.rows.push({ term: term.toLowerCase().replace(/\s+/g, " "), status: get(r, "status").toLowerCase(), campaign: get(r, "campaign"), keyword: get(r, "keyword").toLowerCase().replace(/["[\]+]/g, "").trim(), clicks: num(get(r, "clicks")), cost: num(get(r, "cost")), conv: num(get(r, "conv")) });
      }
      if (!out.rows.length) throw new Error("empty");
      return out;
    }
    throw new Error("notreport");
  }

  /* ───────── words that show the person is not a buyer ───────── */
  // `but` lists phrases that look the same but do come from buyers ("free delivery").
  const GROUPS = {
    jobs: { words: ["job", "jobs", "vacancy", "vacancies", "salary", "career", "careers", "hiring", "recruitment", "internship", "resume", "walk in interview", "velai vaippu", "velaivaippu", "வேலை", "வேலைவாய்ப்பு", "சம்பளம்"] },
    free: { words: ["free", "download", "pdf", "torrent", "apk", "crack", "ilavasam", "ilavasama", "இலவசம்", "இலவச", "இலவசமாக"], but: /\bfree (home )?(delivery|shipping|trial|consultation|demo|quote|estimate|pickup|installation|parking)\b|\b(sugar|gluten|egg|oil|dairy|dust|lead|interest|toll)[ -]free\b/ },
    learn: { words: ["how to", "how do", "what is", "meaning", "definition", "wikipedia", "youtube", "tutorial", "recipe", "diy", "eppadi", "எப்படி", "அர்த்தம்", "செய்முறை"] },
    used: { words: ["second hand", "secondhand", "olx", "quikr", "used"] },
  };
  const CITIES = ["chennai", "coimbatore", "madurai", "tiruchirappalli", "trichy", "salem", "tirunelveli", "nellai", "erode", "vellore", "thoothukudi", "tuticorin", "tiruppur", "pondicherry", "puducherry", "kanchipuram", "thanjavur", "nagercoil", "kanyakumari", "hosur", "dindigul", "karur", "tenkasi", "theni", "namakkal", "cuddalore", "bengaluru", "bangalore", "hyderabad", "mumbai", "delhi", "pune", "kolkata", "kochi", "trivandrum", "ahmedabad", "jaipur", "dubai", "singapore",
    "new york", "los angeles", "chicago", "houston", "dallas", "austin", "san antonio", "san diego", "san francisco", "san jose", "seattle", "denver", "boston", "atlanta", "miami", "philadelphia", "las vegas", "portland", "detroit", "minneapolis", "toronto", "vancouver", "montreal", "calgary", "ottawa", "manchester", "birmingham", "leeds", "liverpool", "glasgow", "edinburgh", "bristol", "dublin", "sydney", "melbourne", "brisbane", "perth", "adelaide", "auckland", "paris", "berlin", "munich", "hamburg", "madrid", "barcelona", "rome", "milan", "amsterdam", "brussels", "vienna", "zurich", "lisbon", "stockholm", "copenhagen", "abu dhabi", "sharjah", "riyadh", "jeddah", "doha", "cape town", "johannesburg", "nairobi", "lagos", "jakarta", "manila", "bangkok", "hong kong", "tokyo", "london", "kuala lumpur", "colombo"];
  const SAME = [["tiruchirappalli", "trichy"], ["tirunelveli", "nellai"], ["thoothukudi", "tuticorin"], ["pondicherry", "puducherry"], ["bengaluru", "bangalore"], ["nagercoil", "kanyakumari"]];

  // Whole-word match that also works for Tamil script (\b does not).
  const pad = (s) => " " + String(s).toLowerCase().replace(/[^\p{L}\p{N}\p{M}]+/gu, " ").trim() + " ";
  const has = (text, phrase) => pad(text).includes(pad(phrase));
  // Google rejects some symbols in negative keywords and allows at most 10 words / 80 characters.
  const clean = (s) => s.replace(/[^\p{L}\p{N}\p{M}&'.\- ]+/gu, " ").replace(/^[-.' ]+/, "").replace(/\s+/g, " ").trim();
  const usable = (s) => s && s.split(" ").length <= 10 && s.length <= 80;
  const list = (s) => String(s || "").split(/[,\n]/).map((x) => x.trim().toLowerCase()).filter(Boolean);

  /**
   * opts: brand (words never to block), cities (served; empty = don't judge places), sells (group ids the business does offer).
   * Every search lands in at most one bucket, so no rupee is counted twice:
   *   block = clearly not a buyer · check = spent more than one customer normally costs and brought none · rest = not enough data.
   */
  function analyse(data, opts = {}) {
    const brand = list(opts.brand), sells = new Set(opts.sells || []);
    // Places are judged only when every place typed is a city we know. "Texas" or a small town would
    // otherwise make searches from inside the service area look wrong.
    const places = list(opts.cities);
    const unknown = places.filter((c) => !CITIES.includes(c));
    const served = new Set(unknown.length ? [] : places);
    for (const pair of SAME) if (pair.some((c) => served.has(c))) pair.forEach((c) => served.add(c));

    const by = new Map();
    for (const r of data.rows) {
      const t = by.get(r.term) || { term: r.term, clicks: 0, cost: 0, conv: 0, live: 0, campaigns: new Set(), added: false, excluded: 0 };
      t.clicks += r.clicks, t.cost += r.cost, t.conv += r.conv;
      if (/excluded/.test(r.status)) t.excluded += r.cost;
      else t.live += r.cost, r.campaign && t.campaigns.add(r.campaign);
      if (/added/.test(r.status) || r.keyword === r.term) t.added = true;
      by.set(r.term, t);
    }
    const terms = [...by.values()];
    const sum = (a, k) => a.reduce((x, t) => x + t[k], 0);
    const total = sum(terms, "cost"), conv = sum(terms, "conv");
    const cpa = conv > 0 ? total / conv : null;
    const bought = [...new Set(data.rows.map((r) => r.keyword).filter(Boolean))].concat(terms.filter((t) => t.added).map((t) => t.term));
    const good = terms.filter((t) => t.conv > 0);

    const block = [], check = [], rest = [];
    for (const t of terms) {
      if (!t.live) continue; // already blocked earlier
      if (t.conv > 0 || brand.some((b) => has(t.term, b))) { rest.push(t); continue; }
      let hit = null;
      for (const [id, g] of Object.entries(GROUPS)) {
        if (sells.has(id) || (g.but && g.but.test(t.term))) continue;
        // A word inside a keyword the owner pays for on purpose is not a mistake.
        const w = g.words.find((w) => has(t.term, w) && !bought.some((k) => has(k, w)));
        if (w) { hit = { why: id, word: w }; break; }
      }
      if (!hit && served.size) {
        const c = CITIES.find((c) => has(t.term, c) && !served.has(c));
        if (c && ![...served].some((s) => has(t.term, s))) hit = { why: "place", word: c };
      }
      if (hit && t.live > 0) block.push({ ...t, ...hit });
      else if (cpa && t.live >= cpa && t.clicks >= 3) check.push(t);
      else rest.push(t);
    }
    block.sort((a, b) => b.live - a.live);
    check.sort((a, b) => b.live - a.live);

    /* Block list: one word can stop many searches, but only if it would not also stop a search that
       brought a customer, a brand search or a keyword the owner buys. Otherwise block the exact search. */
    const keep = [...good.map((t) => t.term), ...brand, ...bought, ...terms.filter((t) => GROUPS.free.but.test(t.term)).map((t) => t.term)];
    const neg = new Map();
    const add = (text, match, t, why, on) => {
      const k = match + text;
      const n = neg.get(k) || { text, match, why, on, cost: 0, count: 0, campaigns: new Set() };
      n.cost += t.live, n.count++;
      t.campaigns.forEach((c) => n.campaigns.add(c));
      neg.set(k, n);
    };
    for (const t of block) {
      if (!keep.some((k) => has(k, t.word))) add(t.word, "phrase", t, t.why, true);
      else if (usable(clean(t.term))) add(clean(t.term), "exact", t, t.why, true);
    }
    // "Check" searches may be good searches with a weak page, so these start unticked.
    for (const t of check) if (!t.added && usable(clean(t.term))) add(clean(t.term), "exact", t, "check", false);

    /* Words that keep costing money across several small searches. Hints only, never counted as waste. */
    const words = new Map();
    if (cpa) for (const t of rest) if (!t.conv) for (const w of new Set(pad(t.term).trim().split(" "))) if (w.length > 2) {
      const x = words.get(w) || { word: w, cost: 0, count: 0 };
      x.cost += t.live, x.count++;
      words.set(w, x);
    }
    const hints = [...words.values()].filter((w) => w.count >= 3 && w.cost >= 1.5 * cpa && !keep.some((k) => has(k, w.word))).sort((a, b) => b.cost - a.cost).slice(0, 6);

    return {
      unknown, total, conv, cpa, hasConv: data.hasConv, currency: data.currency, period: data.period, hidden: data.hidden,
      count: terms.length, block, check, hints, blockCost: sum(block, "live"), checkCost: sum(check, "live"), excludedCost: sum(terms, "excluded"),
      negatives: [...neg.values()].map((n) => ({ ...n, campaigns: [...n.campaigns] })).sort((a, b) => b.on - a.on || b.cost - a.cost),
      winners: good.map((t) => ({ ...t, cpa: t.cost / t.conv })).sort((a, b) => b.conv - a.conv || a.cpa - b.cpa).slice(0, 8),
    };
  }

  /* ───────── files for Google Ads ───────── */
  const wrap = (n) => (n.match === "exact" ? `[${n.text}]` : `"${n.text}"`);
  const pasteList = (negs) => negs.map(wrap).join("\n");
  function editorCsv(negs) {
    const q = (v) => `"${String(v).replace(/"/g, '""')}"`;
    const rows = [["Campaign", "Keyword", "Criterion Type"]];
    for (const n of negs) for (const c of n.campaigns) rows.push([c, n.text, n.match === "exact" ? "Campaign Negative Exact" : "Campaign Negative Phrase"]);
    return "\ufeff" + rows.map((r) => r.map(q).join(",")).join("\r\n") + "\r\n";
  }

  const SAMPLE = `Search terms report
December 1, 2026 - December 31, 2026
Search term,Match type,Added/Excluded,Campaign,Ad group,Keyword,Currency code,Clicks,Impr.,Cost,Conversions
baking classes in austin,Exact match,Added,Classes | Austin,Baking,baking classes in austin,USD,118,1410,271.40,11.00
cake making course,Phrase match,None,Classes | Austin,Baking,cake making course,USD,64,820,153.60,5.00
weekend baking class,Broad match,None,Classes | Austin,Baking,baking class,USD,31,390,71.30,3.00
baking classes free parking,Broad match,None,Classes | Austin,Baking,baking class,USD,4,40,9.20,0.00
baker jobs in austin,Broad match,None,Classes | Austin,Baking,baking class,USD,46,900,101.20,0.00
bakery job openings,Broad match,None,Classes | Austin,Baking,baking class,USD,29,610,63.80,0.00
free baking classes online,Broad match,None,Classes | Austin,Baking,baking class,USD,38,720,83.60,0.00
cake recipe pdf,Broad match,None,Classes | Austin,Baking,cake making course,USD,27,980,51.30,0.00
how to make cake at home,Broad match,None,Classes | Austin,Baking,cake making course,USD,52,2100,104.00,0.00
buttercream tutorial,Broad match,None,Classes | Austin,Baking,cake making course,USD,21,540,37.80,0.00
baking classes in dallas,Broad match,None,Classes | Austin,Baking,baking class,USD,19,210,43.70,0.00
baking classes in houston,Broad match,None,Classes | Austin,Baking,baking class,USD,24,260,55.20,0.00
chocolate making workshop,Broad match,None,Classes | Austin,Baking,baking class,USD,33,350,82.50,0.00
birthday cake shop near me,Broad match,None,Classes | Austin,Baking,cake making course,USD,41,880,94.30,0.00
second hand oven,Broad match,None,Classes | Austin,Baking,baking class,USD,9,150,17.10,0.00
baking course certificate,Phrase match,None,Classes | Austin,Baking,baking class,USD,8,90,18.40,0.00
Total: Other search terms,,,,,,USD,52,640,118.00,1.00
`;
  return { decode, parse, analyse, pasteList, editorCsv, num, wrap, SAMPLE };
})();
if (typeof module !== "undefined") module.exports = Leak;

/* ───────── screen ───────── */
if (typeof document !== "undefined") (() => {
  const TXT = {
    en: {
      h1: "Where is your ad money <em>leaking</em>?", sub: "Give it your Google Ads search terms report. It shows which searches took your money and brought nothing, and makes the block list for you. The file is read in this browser and is not uploaded anywhere.",
      s1: "1. Your report", steps: ["In Google Ads (set to English) open <b>Campaigns → Insights and reports → Search terms</b>.", "Pick the last 30 to 90 days. Keep the <b>Cost</b> and <b>Conversions</b> columns on. Adding <b>Keyword</b> (Columns → Attributes) makes the result better.", "Press <b>Download → .csv</b> and choose that file here."],
      sample: "Try with a sample report", s2: "2. About your business", brand: "Your brand and main words (never block these)", cities: "Cities you serve (big cities only; leave empty if you serve everywhere)", noplace: (x) => `We did not check places, because we only know big cities and not: ${x}. Type only big cities, or leave it empty and block other places by hand.`, sells: "Tick only what you really offer, so those searches are not called waste",
      g: { jobs: "Jobs / hiring", free: "Free items / downloads", learn: "How-to / tutorials", used: "Second-hand items" }, go: "Find the leaks",
      why: { jobs: "looking for a job", free: "wants it free", learn: "wants to learn or read, not buy", used: "wants second-hand", place: "outside the places you serve", check: "no customer yet" },
      loaded: (n) => `${n} loaded.`, demo: "Sample data: a made-up baking class in Austin, not your account.",
      big: (x, p) => `${x} went to people who were not going to buy`, bigSub: (p) => `That is ${p}% of the spend in this report. Blocking these searches stops it.`,
      none: "No clear leaks in this report. Good.", kTotal: "Spend in this report", kBlock: "Block now", kCheck: "Check these", kCpa: "Cost per customer action", kNoCpa: "not recorded",
      noconv: "This report has no conversions. Either nothing was sold or enquired, or tracking is not set up. So we only count searches that are clearly not buyers. Set up conversion tracking first: without it nobody can tell you which ads work.",
      hidden: (x) => `Google also spent ${x} on searches it does not name (too few people searched them). They are not included here.`,
      t1: "Block these", t1s: "These people were not looking to buy what you sell.", t2: "Check these", t2s: (x) => `Each one cost more than your usual ${x} per customer action and brought none. It may be a wrong search, or a right search with a weak landing page. Look before you block.`,
      added: "This is your own keyword. Check the ad and landing page, or lower its bid.", hint: "Words to watch", hints: "These words appear in many small searches that brought nobody. Not counted as waste.",
      win: "Put more money here", wins: "Searches that brought customers.", list: "Your block list", lists: "Untick anything you do want. “Quotes” block every search containing those words; [brackets] block only that exact search.",
      stops: (n, x) => `${n} search${n === 1 ? "" : "es"}, ${x}`, copy: "Copy block list", csv: "⬇ Google Ads Editor file", wa: "Copy summary to share", nocamp: "The report has no Campaign column, so use Copy block list.",
      how: "To use it: in Google Ads open <b>Campaigns → Audiences, keywords and content → Keywords → Negative keywords</b>, press <b>+</b>, choose the campaign and paste. Or open Google Ads Editor and import the file. Nothing in your account changes until you do this.",
      th: ["Search", "Why", "Clicks", "Cost"], thw: ["Search", "Customer actions", "Cost each"], note: "Sales can be recorded a few days after the click, so leave out the last few days when you pick dates.",
      sum: (r) => `Google Ads check${r.period ? ` (${r.period})` : ""}\nTotal spend: ${r.total}\nWent to people who would not buy: ${r.block} (${r.pct}%)\nTo check: ${r.check}\n\nBiggest leaks:\n${r.top}\n\nNext step: add ${r.n} words to the block list.`,
      err: { xlsx: "This is an Excel file. In Google Ads choose Download → .csv and try again.", nocost: "This report has no Cost column. Turn on the Cost column in Google Ads and download again.", empty: "There are no searches in this report. Pick a longer date range.", notreport: "This doesn't look like a search terms report. Set Google Ads to English, open Search terms and download it as .csv." }, pick: "Choose your report first, or try the sample.",
    },
    tanglish: {
      h1: "Unga ad kaasu enga <em>leak</em> aaguthu?", sub: "Google Ads search terms report-a kudunga. Entha search unga kaasa saaptuttu onnum kudukkala nu kaattum, block list-um ready-a tharum. File intha browser-laye padikka padum, engayum upload aagaathu.",
      s1: "1. Unga report", steps: ["Google Ads-la (English-la vechu) <b>Campaigns → Insights and reports → Search terms</b> open pannunga.", "Kadaisi 30 to 90 naal select pannunga. <b>Cost</b>, <b>Conversions</b> columns irukkanum. <b>Keyword</b> column-um (Columns → Attributes) serthaa result innum nalla irukkum.", "<b>Download → .csv</b> press panni, antha file-a inga kudunga."],
      sample: "Sample report vechu paarunga", s2: "2. Unga business pathi", brand: "Unga brand, mukkiyamaana words (ithai block panna maattom)", cities: "Neenga service panra periya oorgal (ellaa oorum na kaaliya vidunga)", noplace: (x) => `Oor check pannala. Periya cities mattum thaan theriyum, ithu theriyala: ${x}.`, sells: "Neenga nijama kudukkurathai mattum tick pannunga, appo athai waste nu solla maattom",
      g: { jobs: "Velai / hiring", free: "Free items / download", learn: "Eppadi seivathu / tutorial", used: "Second-hand items" }, go: "Leak-a kandupidi",
      why: { jobs: "velai theduraanga", free: "free-a kekkuraanga", learn: "kathukka / padikka vanthavanga, vaanga illa", used: "second-hand theduraanga", place: "unga service area-ku veliya", check: "innum customer varala" },
      loaded: (n) => `${n} load aayiduchu.`, demo: "Ithu sample data: Austin baking class nu oru karpanai business, unga account illa.",
      big: (x) => `${x} vaanga maattaatha aalungalukku poiduchu`, bigSub: (p) => `Intha report selavula ithu ${p}%. Intha searches-a block panna ithu nikkum.`,
      none: "Intha report-la theliva leak ethuvum illa. Super.", kTotal: "Report-la motha selavu", kBlock: "Ippove block pannunga", kCheck: "Check pannunga", kCpa: "Oru customer action-ku selavu", kNoCpa: "record aagala",
      noconv: "Intha report-la conversions illa. Onnu yaarum vaangala/enquiry pannala, illana tracking set pannala. Athanaala nichayama buyer illaatha searches-a mattum thaan kanakku edukkurom. Mudhalla conversion tracking podunga: athu illama entha ad work aaguthu nu yaaraalum solla mudiyaathu.",
      hidden: (x) => `Google peru sollaatha searches-kum ${x} selavu aagirukku (romba konja per thaan thedinaanga). Athu inga serkkala.`,
      t1: "Ithai block pannunga", t1s: "Ivanga neenga vikkurathai vaanga vanthavanga illa.", t2: "Ithai check pannunga", t2s: (x) => `Ovvonnum unga normal customer action selavu ${x}-a vida athigam saaptuchu, aana customer varala. Thappaana search-a irukkalaam, illana search sari, landing page weak-a irukkalaam. Paathuttu block pannunga.`,
      added: "Ithu neengale potta keyword. Ad-um landing page-um paarunga, illana bid-a kurainga.", hint: "Kavanikka vendiya words", hints: "Intha words niraya chinna searches-la varuthu, aana customer varala. Ithai waste kanakkula serkkala.",
      win: "Inga athiga kaasu podunga", wins: "Customer kondu vantha searches.", list: "Unga block list", lists: "Venum-na untick pannunga. “Quotes” na antha word irukka ella search-um block aagum; [brackets] na antha exact search mattum.",
      stops: (n, x) => `${n} search, ${x}`, copy: "Block list copy pannu", csv: "⬇ Google Ads Editor file", wa: "WhatsApp-ku summary copy pannu", nocamp: "Report-la Campaign column illa, athanaala Block list copy pannu use pannunga.",
      how: "Use panna: Google Ads-la <b>Campaigns → Audiences, keywords and content → Keywords → Negative keywords</b> open panni, <b>+</b> press panni, campaign select panni paste pannunga. Illana Google Ads Editor-la file-a import pannunga. Neenga ithai pannura varaikkum unga account-la ethuvum maaraathu.",
      th: ["Search", "Yen", "Clicks", "Selavu"], thw: ["Search", "Customer actions", "Onnukku selavu"], note: "Click panni sila naal kazhichu kooda sale record aagalaam. Athanaala date select pannum pothu kadaisi sila naal-a vittudunga.",
      sum: (r) => `Google Ads check${r.period ? ` (${r.period})` : ""}\nMotha selavu: ${r.total}\nVaanga maattaathavangalukku ponathu: ${r.block} (${r.pct}%)\nCheck panna vendiyathu: ${r.check}\n\nPeriya leaks:\n${r.top}\n\nAdutha step: ${r.n} words-a block list-la podanum.`,
      err: { xlsx: "Ithu Excel file. Google Ads-la Download → .csv choose panni thirumba try pannunga.", nocost: "Intha report-la Cost column illa. Google Ads-la Cost column on panni thirumba download pannunga.", empty: "Intha report-la searches ethuvum illa. Periya date range select pannunga.", notreport: "Ithu search terms report maathiri illa. Google Ads-a English-la vechu, Search terms open panni .csv-a download pannunga." }, pick: "Mudhalla report-a choose pannunga, illana sample-a try pannunga.",
    },
    ta: {
      h1: "உங்கள் விளம்பரப் பணம் எங்கே <em>கசிகிறது</em>?", sub: "Google Ads search terms report-ஐ கொடுங்கள். எந்தத் தேடல்கள் பணத்தைச் செலவழித்தும் பலன் தரவில்லை என்று காட்டும். தடுக்க வேண்டிய சொற்களின் பட்டியலையும் தரும். கோப்பு இந்த browser-லேயே படிக்கப்படும், எங்கும் பதிவேற்றப்படாது.",
      s1: "1. உங்கள் report", steps: ["Google Ads-ஐ ஆங்கிலத்தில் வைத்து <b>Campaigns → Insights and reports → Search terms</b> திறக்கவும்.", "கடைசி 30 முதல் 90 நாட்களைத் தேர்வு செய்யவும். <b>Cost</b>, <b>Conversions</b> columns இருக்க வேண்டும். <b>Keyword</b> column-ஐ (Columns → Attributes) சேர்த்தால் முடிவு இன்னும் சரியாக இருக்கும்.", "<b>Download → .csv</b> அழுத்தி, அந்தக் கோப்பை இங்கே தேர்வு செய்யவும்."],
      sample: "மாதிரி report-ஐ முயற்சிக்கவும்", s2: "2. உங்கள் தொழில் பற்றி", brand: "உங்கள் பெயர், முக்கிய சொற்கள் (இவற்றைத் தடுக்க மாட்டோம்)", cities: "நீங்கள் சேவை தரும் பெரிய நகரங்கள் (எல்லா ஊருக்கும் என்றால் காலியாக விடவும்)", noplace: (x) => `ஊர்களைச் சரிபார்க்கவில்லை. பெரிய நகரங்கள் மட்டுமே தெரியும், இவை தெரியவில்லை: ${x}.`, sells: "நீங்கள் உண்மையில் தருவதை மட்டும் தேர்வு செய்யவும். அந்தத் தேடல்களை வீண் என்று சொல்ல மாட்டோம்",
      g: { jobs: "வேலைவாய்ப்பு", free: "இலவசப் பொருட்கள் / download", learn: "செய்முறை / பாடங்கள்", used: "பழைய பொருட்கள்" }, go: "கசிவைக் கண்டுபிடி",
      why: { jobs: "வேலை தேடுகிறார்", free: "இலவசமாகக் கேட்கிறார்", learn: "கற்க அல்லது படிக்க வந்தவர், வாங்க அல்ல", used: "பழைய பொருள் தேடுகிறார்", place: "நீங்கள் சேவை தராத ஊர்", check: "இன்னும் வாடிக்கையாளர் வரவில்லை" },
      loaded: (n) => `${n} ஏற்றப்பட்டது.`, demo: "இது மாதிரித் தரவு: Austin-ல் ஒரு கற்பனை baking class, உங்கள் கணக்கு அல்ல.",
      big: (x) => `${x} வாங்காதவர்களுக்குச் செலவாகியுள்ளது`, bigSub: (p) => `இது இந்த report செலவில் ${p}%. இந்தத் தேடல்களைத் தடுத்தால் இது நிற்கும்.`,
      none: "இந்த report-ல் தெளிவான கசிவு எதுவும் இல்லை. நன்று.", kTotal: "Report-ல் மொத்தச் செலவு", kBlock: "இப்போதே தடுக்கவும்", kCheck: "சரிபார்க்கவும்", kCpa: "ஒரு வாடிக்கையாளர் செயலுக்கு ஆன செலவு", kNoCpa: "பதிவாகவில்லை",
      noconv: "இந்த report-ல் conversions இல்லை. யாரும் வாங்கவில்லை அல்லது விசாரிக்கவில்லை, இல்லையென்றால் tracking அமைக்கப்படவில்லை. அதனால் நிச்சயமாக வாங்காதவர்களின் தேடல்களை மட்டுமே கணக்கிடுகிறோம். முதலில் conversion tracking அமைக்கவும். அது இல்லாமல் எந்த விளம்பரம் பலன் தருகிறது என்று யாராலும் சொல்ல முடியாது.",
      hidden: (x) => `Google பெயர் சொல்லாத தேடல்களுக்கும் ${x} செலவாகியுள்ளது (மிகக் குறைவானவர்களே தேடியவை). அது இங்கே சேர்க்கப்படவில்லை.`,
      t1: "இவற்றைத் தடுக்கவும்", t1s: "இவர்கள் நீங்கள் விற்பதை வாங்க வந்தவர்கள் அல்ல.", t2: "இவற்றைச் சரிபார்க்கவும்", t2s: (x) => `ஒவ்வொன்றும் உங்கள் வழக்கமான ${x}-ஐ விட அதிகம் செலவழித்தும் வாடிக்கையாளர் வரவில்லை. தவறான தேடலாக இருக்கலாம், அல்லது தேடல் சரியாக இருந்து இணையப் பக்கம் பலவீனமாக இருக்கலாம். பார்த்த பிறகு தடுக்கவும்.`,
      added: "இது நீங்களே சேர்த்த keyword. விளம்பரத்தையும் இணையப் பக்கத்தையும் பார்க்கவும், அல்லது bid-ஐக் குறைக்கவும்.", hint: "கவனிக்க வேண்டிய சொற்கள்", hints: "இந்தச் சொற்கள் பல சிறிய தேடல்களில் வருகின்றன, ஆனால் வாடிக்கையாளர் வரவில்லை. வீண் கணக்கில் சேர்க்கவில்லை.",
      win: "இங்கே அதிகம் செலவிடவும்", wins: "வாடிக்கையாளர்களைக் கொண்டு வந்த தேடல்கள்.", list: "உங்கள் தடுப்புப் பட்டியல்", lists: "வேண்டியதை untick செய்யவும். “Quotes” என்றால் அந்தச் சொல் உள்ள எல்லாத் தேடலும் தடுக்கப்படும்; [brackets] என்றால் அந்தத் தேடல் மட்டும்.",
      stops: (n, x) => `${n} தேடல், ${x}`, copy: "பட்டியலை copy செய்", csv: "⬇ Google Ads Editor கோப்பு", wa: "WhatsApp சுருக்கத்தை copy செய்", nocamp: "Report-ல் Campaign column இல்லை. அதனால் பட்டியலை copy செய்து பயன்படுத்தவும்.",
      how: "பயன்படுத்த: Google Ads-ல் <b>Campaigns → Audiences, keywords and content → Keywords → Negative keywords</b> திறந்து, <b>+</b> அழுத்தி, campaign-ஐத் தேர்வு செய்து paste செய்யவும். அல்லது Google Ads Editor-ல் கோப்பை import செய்யவும். நீங்கள் இதைச் செய்யும் வரை உங்கள் கணக்கில் எதுவும் மாறாது.",
      th: ["தேடல்", "ஏன்", "Clicks", "செலவு"], thw: ["தேடல்", "வாடிக்கையாளர் செயல்கள்", "ஒன்றுக்குச் செலவு"], note: "Click செய்து சில நாட்கள் கழித்தும் விற்பனை பதிவாகலாம். அதனால் தேதி தேர்வில் கடைசி சில நாட்களை விட்டுவிடவும்.",
      sum: (r) => `Google Ads சோதனை${r.period ? ` (${r.period})` : ""}\nமொத்தச் செலவு: ${r.total}\nவாங்காதவர்களுக்குச் சென்றது: ${r.block} (${r.pct}%)\nசரிபார்க்க வேண்டியது: ${r.check}\n\nபெரிய கசிவுகள்:\n${r.top}\n\nஅடுத்த படி: ${r.n} சொற்களைத் தடுப்புப் பட்டியலில் சேர்க்கவும்.`,
      err: { xlsx: "இது Excel கோப்பு. Google Ads-ல் Download → .csv தேர்வு செய்து மீண்டும் முயற்சிக்கவும்.", nocost: "இந்த report-ல் Cost column இல்லை. அதை Google Ads-ல் சேர்த்து மீண்டும் download செய்யவும்.", empty: "இந்த report-ல் தேடல்கள் இல்லை. நீண்ட தேதி வரம்பைத் தேர்வு செய்யவும்.", notreport: "இது search terms report போல் இல்லை. Google Ads-ஐ ஆங்கிலத்தில் வைத்து, Search terms திறந்து .csv ஆக download செய்யவும்." }, pick: "முதலில் report-ஐத் தேர்வு செய்யவும், அல்லது மாதிரியை முயற்சிக்கவும்.",
    },
  };
  const L = () => TXT[state.lang] || TXT.en;
  let data = null, fileName = "", isSample = false, result = null, ticked = new Set();

  const SYMBOL = { INR: "₹", USD: "$", EUR: "€", GBP: "£", AUD: "A$", CAD: "C$", SGD: "S$", NZD: "NZ$" };
  // Reports without a currency column say only "Cost", so no currency is guessed.
  const money = (n) => {
    const c = result.currency;
    return (SYMBOL[c] || (c ? c + " " : "")) + Math.round(n).toLocaleString(c === "INR" ? "en-IN" : "en-US");
  };
  const key = (n) => n.match + "|" + n.text;
  const picked = () => result.negatives.filter((n) => ticked.has(key(n)));

  function drawForm() {
    const t = L();
    document.querySelectorAll("#view-leak [data-i]").forEach((e) => (e.innerHTML = t[e.dataset.i])); // our own fixed text
    $("#leak-steps").innerHTML = t.steps.map((s) => `<li>${s}</li>`).join("");
    const on = new Set($$("#leak-sells input:checked").map((i) => i.value));
    $("#leak-sells").innerHTML = Object.entries(t.g).map(([k, v]) => `<label class="check"><input type="checkbox" value="${k}"${on.has(k) ? " checked" : ""}> ${esc(v)}</label>`).join("");
    $("#leak-file-note").textContent = data ? (isSample ? t.demo : t.loaded(fileName)) : "";
  }

  function table(rows, cols, head) {
    const more = rows.length > 15;
    const tr = (r) => `<tr>${cols(r).map((c) => `<td>${c}</td>`).join("")}</tr>`;
    const th = `<thead><tr>${head.map((h) => `<th>${esc(h)}</th>`).join("")}</tr></thead>`;
    return `<div class="table-wrap"><table class="clients inv">${th}<tbody>${rows.slice(0, 15).map(tr).join("")}</tbody></table></div>${more ? `<details class="small"><summary>+ ${rows.length - 15}</summary><div class="table-wrap"><table class="clients inv">${th}<tbody>${rows.slice(15).map(tr).join("")}</tbody></table></div></details>` : ""}`;
  }

  function draw() {
    const out = $("#leak-out");
    if (!result) return (out.innerHTML = "");
    const t = L(), r = result;
    const pct = r.total ? Math.round((r.blockCost / r.total) * 100) : 0;
    const hasCamp = r.negatives.some((n) => n.campaigns.length);
    out.innerHTML = `
      ${isSample ? `<div class="note">🧪 ${esc(t.demo)}</div>` : ""}
      <div class="card leak-big${r.blockCost ? "" : " fine"}"><h2>${esc(r.blockCost ? t.big(money(r.blockCost)) : t.none)}</h2>${r.blockCost ? `<p>${esc(t.bigSub(pct))}</p>` : ""}${r.period ? `<p class="small">${esc(r.period)}</p>` : ""}</div>
      <div class="kpis">
        <div class="kpi"><small>${esc(t.kTotal)}</small><b>${money(r.total)}</b></div>
        <div class="kpi"><small>${esc(t.kBlock)}</small><b class="leak-red">${money(r.blockCost)}</b></div>
        <div class="kpi"><small>${esc(t.kCheck)}</small><b>${money(r.checkCost)}</b></div>
        <div class="kpi"><small>${esc(t.kCpa)}</small><b>${r.cpa ? money(r.cpa) : esc(t.kNoCpa)}</b></div>
      </div>
      ${r.unknown.length ? `<div class="note">📍 ${esc(t.noplace(r.unknown.join(", ")))}</div>` : ""}
      ${r.cpa ? "" : `<div class="note">⚠️ ${esc(t.noconv)}</div>`}
      ${r.block.length ? `<div class="card"><h3>🚫 ${esc(t.t1)}</h3><p class="small muted">${esc(t.t1s)}</p>${table(r.block, (x) => [`<b>${esc(x.term)}</b>`, esc(t.why[x.why]) + ` <span class="muted">(${esc(x.word)})</span>`, fmt(x.clicks), `<b>${money(x.live)}</b>`], t.th)}</div>` : ""}
      ${r.check.length ? `<div class="card"><h3>🔎 ${esc(t.t2)}</h3><p class="small muted">${esc(t.t2s(money(r.cpa)))}</p>${table(r.check, (x) => [`<b>${esc(x.term)}</b>`, esc(x.added ? t.added : t.why.check), fmt(x.clicks), `<b>${money(x.live)}</b>`], t.th)}</div>` : ""}
      ${r.negatives.length ? `<div class="card"><h3>📋 ${esc(t.list)}</h3><p class="small muted">${esc(t.lists)}</p>
        <div class="leak-negs">${r.negatives.map((n, i) => `<label class="check"><input type="checkbox" data-neg="${i}"${ticked.has(key(n)) ? " checked" : ""}> <code>${esc(Leak.wrap(n))}</code> <span class="small muted">${esc(t.stops(n.count, money(n.cost)))}</span></label>`).join("")}</div>
        <div class="row gap" style="margin:14px 0"><button class="btn btn-solid" data-leak="copy">${esc(t.copy)}</button>${hasCamp ? `<button class="btn btn-line" data-leak="csv">${esc(t.csv)}</button>` : ""}<button class="btn btn-line" data-leak="wa">${esc(t.wa)}</button></div>
        ${hasCamp ? "" : `<p class="small muted">${esc(t.nocamp)}</p>`}<p class="small">${t.how}</p></div>` : ""}
      <div class="grid-2">
        ${r.winners.length ? `<div class="card"><h3>✅ ${esc(t.win)}</h3><p class="small muted">${esc(t.wins)}</p>${table(r.winners, (x) => [`<b>${esc(x.term)}</b>`, String(+x.conv.toFixed(1)), money(x.cpa)], t.thw)}</div>` : ""}
        ${r.hints.length ? `<div class="card"><h3>👀 ${esc(t.hint)}</h3><p class="small muted">${esc(t.hints)}</p><div class="chips">${r.hints.map((w) => `<span class="chip">${esc(w.word)}<b>${money(w.cost)}</b></span>`).join("")}</div></div>` : ""}
      </div>
      <p class="small muted">${r.hidden ? esc(t.hidden(money(r.hidden))) + " " : ""}${esc(t.note)}</p>`;
  }

  function go() {
    if (!data) return toast(L().pick, true);
    result = Leak.analyse(data, { brand: $("#leak-brand").value, cities: $("#leak-cities").value, sells: $$("#leak-sells input:checked").map((i) => i.value) });
    ticked = new Set(result.negatives.filter((n) => n.on).map(key));
    draw();
    $("#leak-out").scrollIntoView({ behavior: "smooth", block: "start" });
  }

  function load(text, name, sample) {
    data = Leak.parse(text);
    fileName = name;
    isSample = sample;
    result = null;
    drawForm();
    draw();
  }

  $("#leak-file").addEventListener("change", async (e) => {
    const f = e.target.files[0];
    if (!f) return;
    try {
      load(Leak.decode(await f.arrayBuffer()), f.name, false);
    } catch (err) {
      data = result = null;
      drawForm();
      draw();
      toast(L().err[err.message] || L().err.notreport, true);
    }
  });
  $("#leak-sample").addEventListener("click", () => {
    $("#leak-file").value = "";
    $("#leak-brand").value = "";
    $("#leak-cities").value = "Austin";
    load(Leak.SAMPLE, "", true);
    go();
  });
  $("#leak-go").addEventListener("click", go);
  $("#leak-out").addEventListener("change", (e) => {
    const i = e.target.dataset.neg;
    if (i === undefined) return;
    const k = key(result.negatives[i]);
    e.target.checked ? ticked.add(k) : ticked.delete(k);
  });
  $("#leak-out").addEventListener("click", (e) => {
    const act = e.target.closest("[data-leak]")?.dataset.leak;
    if (!act) return;
    const n = picked(), r = result, t = L();
    if (act === "copy") copy(Leak.pasteList(n));
    if (act === "csv") downloadBlob("google-ads-block-list.csv", "text/csv;charset=utf-8", Leak.editorCsv(n));
    if (act === "wa") copy((isSample ? t.demo + "\n\n" : "") + t.sum({ period: r.period, total: money(r.total), block: money(r.blockCost), pct: r.total ? Math.round((r.blockCost / r.total) * 100) : 0, check: money(r.checkCost), n: n.length, top: r.block.concat(r.check).slice(0, 5).map((x) => `• ${x.term}: ${money(x.live)} (${t.why[x.why || "check"]})`).join("\n") || "-" }));
  });
  $("#lang-sel").addEventListener("change", () => (drawForm(), draw()));
  drawForm();
})();

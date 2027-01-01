// Offline tests for the Panam Leak Finder: node --test tests/leak.test.js
const test = require("node:test");
const ok = require("node:assert/strict");
const Leak = require("../leak.js");
const H = "Search term,Added/Excluded,Campaign,Keyword,Currency code,Clicks,Cost,Conversions\n";
const run = (body, opts) => Leak.analyse(Leak.parse(H + body), opts);

test("numbers: Indian, US, European, currency signs and blanks", () => {
  for (const [a, b] of [["₹1,23,456.50", 123456.5], ["1,234", 1234], ["1.234,56", 1234.56], ["12,5", 12.5], ["--", 0], ["", 0], ["0.00", 0]]) ok.equal(Leak.num(a), b, a);
});
test("sample report: every rupee is in one bucket only", () => {
  const r = Leak.analyse(Leak.parse(Leak.SAMPLE), { cities: "Austin" });
  ok.equal(r.period, "December 1, 2026 - December 31, 2026");
  ok.equal(Math.round(r.total * 100), 125840);
  ok.equal(r.conv, 19);
  ok.equal(r.hidden, 118);
  const names = [...r.block, ...r.check].map((t) => t.term);
  ok.equal(new Set(names).size, names.length);
  ok.equal(Math.round(r.blockCost * 100), 55770);
  ok.equal(Math.round(r.checkCost * 100), 17680);
  ok.ok(!names.includes("baking classes free parking"), "free parking is a buyer");
});
test("UTF-16 tab file (Google's Excel .csv) and totals rows", () => {
  const t = "Search terms report\nDec 1, 2026 - Dec 31, 2026\nSearch term\tCost\tConversions\nbaker jobs\t1,200.50\t0\nTotal: Account\t9,999\t4\n";
  const r = Leak.parse(Leak.decode(Uint8Array.from([0xff, 0xfe, ...Buffer.from(t, "utf16le")]).buffer));
  ok.equal(r.rows.length, 1);
  ok.equal(r.rows[0].cost, 1200.5);
});
test("a word is never blocked when it also brings customers, or when the owner buys it", () => {
  let r = run("baker jobs,None,C,,INR,9,500,0\njobs training course,None,C,,INR,9,100,2\n");
  ok.deepEqual(r.negatives.filter((n) => n.on).map(Leak.wrap), ["[baker jobs]"]);
  r = run("bakery jobs chennai,None,C,bakery jobs,INR,9,500,0\n");
  ok.equal(r.blockCost, 0);
  r = run("free cake,None,C,,INR,9,500,0\ncake free delivery,None,C,,INR,2,20,0\n");
  ok.deepEqual(r.negatives.filter((n) => n.on).map(Leak.wrap), ["[free cake]"]);
});
test("already excluded, brand, and things the business offers are left alone", () => {
  ok.equal(run("baker jobs,Excluded,C,,INR,9,500,0\n").blockCost, 0);
  ok.equal(run("anbu bakes free class,None,C,,INR,9,500,0\n", { brand: "Anbu Bakes" }).blockCost, 0);
  ok.equal(run("baker jobs,None,C,,INR,9,500,0\n", { sells: ["jobs"] }).blockCost, 0);
});
test("places are judged only when the owner says where they serve", () => {
  const b = "plumber madurai,None,C,,INR,9,500,0\nplumber nellai,None,C,,INR,9,300,0\n";
  ok.equal(run(b).blockCost, 0);
  ok.equal(run(b, { cities: "Tirunelveli" }).blockCost, 500);
});
test("a state, country or small town never makes nearby cities look wrong", () => {
  const b = "plumber san diego,None,C,,USD,9,50,0\nplumber dallas,None,C,,USD,9,30,0\n";
  const r = run(b, { cities: "San Diego, California" });
  ok.equal(r.blockCost, 0);
  ok.deepEqual(r.unknown, ["california"]);
  ok.equal(run(b, { cities: "San Diego" }).blockCost, 30);
});
test("no conversions recorded: searches are not called waste for having none", () => {
  const r = run("plumber,None,C,,INR,90,5000,0\nplumber jobs,None,C,,INR,9,500,0\n");
  ok.equal(r.cpa, null);
  ok.equal(r.check.length, 0);
  ok.equal(r.blockCost, 500);
});
test("a keyword the owner added is flagged to check, not put on the block list", () => {
  const r = run("plumber,Added,C,plumber,INR,90,5000,0\npipe repair,None,C,plumber,INR,90,1000,4\n");
  ok.equal(r.check[0].term, "plumber");
  ok.equal(r.negatives.length, 0);
});
test("whole words only, Tamil included", () => {
  ok.equal(run("freezer repair,None,C,,INR,9,500,0\n").blockCost, 0);
  ok.equal(run("கேக் செய்வது எப்படி,None,C,,INR,9,500,0\n").blockCost, 500);
});
test("Google Ads Editor file has one campaign-level row per campaign", () => {
  const r = run('plumber jobs,None,"A, one",,INR,9,500,0\nfitter jobs,None,B,,INR,9,100,0\n');
  const lines = Leak.editorCsv(r.negatives).trim().split("\r\n");
  ok.equal(lines.length, 3);
  ok.equal(lines[1], '"A, one","jobs","Campaign Negative Phrase"');
});
test("wrong files give a clear reason", () => {
  ok.throws(() => Leak.parse("a,b\n1,2\n"), /notreport/);
  ok.throws(() => Leak.parse("Search term,Clicks\nx,2\n"), /nocost/);
  ok.throws(() => Leak.parse("Search term,Cost\n"), /empty/);
  ok.throws(() => Leak.decode(Uint8Array.from([0x50, 0x4b, 3, 4]).buffer), /xlsx/);
});

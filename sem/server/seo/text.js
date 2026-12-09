// Text helpers: stopwords, keyword extraction, readability.
const STOP = new Set(
  `a about above after again against all am an and any are as at be because been before being below between both but by can could did do does doing down during each few for from further had has have having he her here hers herself him himself his how i if in into is it its itself just me more most my myself no nor not now of off on once only or other our ours ourselves out over own same she should so some such than that the their theirs them themselves then there these they this those through to too under until up very was we were what when where which while who whom why will with you your yours yourself yourselves also get got may might must shall us via per etc one two new use used using like make made see well way even many much every want need just can't don't won't it's we're you're i'm let's yes`.split(/\s+/)
);

export function words(text) {
  return (String(text).toLowerCase().match(/[\p{L}\p{N}][\p{L}\p{N}'-]*/gu) || []).filter((w) => w.length > 1);
}

export function topTerms(text, n = 15) {
  const ws = words(text).filter((w) => !STOP.has(w) && !/^\d+$/.test(w) && w.length > 2);
  const total = ws.length || 1;
  const uni = new Map();
  const bi = new Map();
  ws.forEach((w, i) => {
    uni.set(w, (uni.get(w) || 0) + 1);
    if (i < ws.length - 1) {
      const b = w + " " + ws[i + 1];
      bi.set(b, (bi.get(b) || 0) + 1);
    }
  });
  const fmt = (m, minCount) =>
    [...m.entries()]
      .filter(([, c]) => c >= minCount)
      .sort((a, b) => b[1] - a[1])
      .slice(0, n)
      .map(([term, count]) => ({ term, count, density: +((count / total) * 100).toFixed(2) }));
  return { single: fmt(uni, 2), phrases: fmt(bi, 2) };
}

function syllables(word) {
  const w = word.toLowerCase().replace(/[^a-z]/g, "");
  if (!w) return 0;
  if (w.length <= 3) return 1;
  const m = w.replace(/(?:[^laeiouy]es|ed|[^laeiouy]e)$/, "").replace(/^y/, "").match(/[aeiouy]{1,2}/g);
  return m ? m.length : 1;
}

// Flesch reading ease (English only; returns null when text is too short or mostly non-Latin).
export function readingEase(text) {
  const latin = (text.match(/[a-z]/gi) || []).length;
  if (latin < 200 || latin / Math.max(text.length, 1) < 0.5) return null;
  const sentences = Math.max(1, (text.match(/[.!?]+(\s|$)/g) || []).length);
  const ws = words(text);
  if (ws.length < 50) return null;
  if (ws.length / sentences > 40) return null; // no real sentences (menus, code, lists)
  const syl = ws.reduce((s, w) => s + syllables(w), 0);
  const score = 206.835 - 1.015 * (ws.length / sentences) - 84.6 * (syl / ws.length);
  return Math.max(0, Math.min(100, Math.round(score)));
}

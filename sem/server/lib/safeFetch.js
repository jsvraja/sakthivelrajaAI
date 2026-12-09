// Fetches a public URL with SSRF protection: only http(s), no private / loopback /
// link-local / metadata addresses, redirects re-checked at every hop, size and time limits.
import dns from "node:dns/promises";
import net from "node:net";

const MAX_BYTES = 4 * 1024 * 1024;
const UA =
  "Mozilla/5.0 (compatible; SEMStudioBot/0.1; +https://sakthivelraja.ai/sem/)";

function isPrivateIp(ip) {
  if (net.isIPv4(ip)) {
    const [a, b] = ip.split(".").map(Number);
    return (
      a === 10 ||
      a === 127 ||
      a === 0 ||
      (a === 169 && b === 254) ||
      (a === 172 && b >= 16 && b <= 31) ||
      (a === 192 && b === 168) ||
      (a === 100 && b >= 64 && b <= 127) ||
      a >= 224
    );
  }
  const v = ip.toLowerCase();
  if (v.startsWith("::ffff:")) return isPrivateIp(v.slice(7));
  return (
    v === "::1" ||
    v === "::" ||
    v.startsWith("fc") ||
    v.startsWith("fd") ||
    v.startsWith("fe80") ||
    v.startsWith("ff")
  );
}

export function normalizeUrl(input) {
  let s = String(input || "").trim();
  if (!s) throw new UserError("Please enter a website URL.");
  if (/^[a-z][a-z0-9+.-]*:\/\//i.test(s) && !/^https?:\/\//i.test(s))
    throw new UserError("Only http and https URLs are supported.");
  if (!/^https?:\/\//i.test(s)) s = "https://" + s;
  let u;
  try {
    u = new URL(s);
  } catch {
    throw new UserError("That doesn't look like a valid URL.");
  }
  if (!["http:", "https:"].includes(u.protocol))
    throw new UserError("Only http and https URLs are supported.");
  if (u.username || u.password) throw new UserError("URLs with passwords aren't allowed.");
  u.hash = "";
  return u;
}

export class UserError extends Error {
  constructor(msg, status = 400) {
    super(msg);
    this.status = status;
  }
}

async function assertPublicHost(hostname) {
  const host = hostname.replace(/^\[|\]$/g, "");
  if (host === "localhost" || host.endsWith(".localhost") || host.endsWith(".internal"))
    throw new UserError("Private or local addresses can't be scanned.");
  const addrs = net.isIP(host)
    ? [{ address: host }]
    : await dns.lookup(host, { all: true }).catch(() => {
        // Dev only: inside sandboxes where DNS goes through an egress proxy. Never set in production.
        if (process.env.SEM_DEV_PROXY_DNS === "1") return [];
        throw new UserError(`Couldn't find the website "${host}". Check the spelling.`);
      });
  if (addrs.some((a) => isPrivateIp(a.address)))
    throw new UserError("Private or local addresses can't be scanned.");
}

/**
 * @returns {Promise<{url:string, finalUrl:string, status:number, headers:Record<string,string>,
 *   body:string, bytes:number, ttfbMs:number, totalMs:number, redirects:{from:string,to:string,status:number}[]}>}
 */
export async function safeFetch(input, { method = "GET", timeoutMs = 15000, maxRedirects = 5, readBody = true } = {}) {
  let url = input instanceof URL ? input : normalizeUrl(input);
  const redirects = [];
  const started = performance.now();
  for (let hop = 0; hop <= maxRedirects; hop++) {
    await assertPublicHost(url.hostname);
    const ctrl = new AbortController();
    const timer = setTimeout(() => ctrl.abort(), timeoutMs);
    let res;
    const t0 = performance.now();
    try {
      res = await fetch(url, {
        method,
        redirect: "manual",
        signal: ctrl.signal,
        headers: {
          "user-agent": UA,
          accept: "text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8",
          "accept-language": "en-IN,en;q=0.9,ta;q=0.8",
        },
      });
    } catch (e) {
      clearTimeout(timer);
      if (e.name === "AbortError") throw new UserError("The website took too long to respond.", 504);
      throw new UserError(`Couldn't connect to ${url.hostname}: ${e.cause?.code || e.message}`, 502);
    }
    const ttfbMs = Math.round(performance.now() - t0);
    if (res.status >= 300 && res.status < 400 && res.headers.get("location")) {
      clearTimeout(timer);
      const next = new URL(res.headers.get("location"), url);
      redirects.push({ from: url.href, to: next.href, status: res.status });
      if (!["http:", "https:"].includes(next.protocol)) throw new UserError("Redirect to an unsupported URL.");
      url = next;
      continue;
    }
    let body = "";
    let bytes = 0;
    if (readBody && method !== "HEAD" && res.body) {
      const reader = res.body.getReader();
      const chunks = [];
      try {
        while (true) {
          const { done, value } = await reader.read();
          if (done) break;
          bytes += value.byteLength;
          if (bytes > MAX_BYTES) {
            ctrl.abort();
            break;
          }
          chunks.push(value);
        }
      } catch (e) {
        if (e.name !== "AbortError") throw e;
      }
      body = Buffer.concat(chunks).toString("utf8");
    } else {
      res.body?.cancel().catch(() => {});
    }
    clearTimeout(timer);
    return {
      url: String(input),
      finalUrl: url.href,
      status: res.status,
      headers: Object.fromEntries(res.headers.entries()),
      body,
      bytes,
      ttfbMs,
      totalMs: Math.round(performance.now() - started),
      redirects,
    };
  }
  throw new UserError("Too many redirects.");
}

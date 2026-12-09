// Phase 2 entry point. Not wired to a route yet: the UI shows "Connect Google Ads / Meta (coming soon)".
import crypto from "node:crypto";
import * as googleAds from "./googleAds.js";
import * as metaAds from "./metaAds.js";

export const ADAPTERS = { google: googleAds, meta: metaAds };

export function planHash(plan) {
  return crypto.createHash("sha256").update(JSON.stringify(plan)).digest("hex").slice(0, 16);
}

export function capBudget(amount) {
  const cap = Number(process.env.MAX_DAILY_BUDGET || 0);
  return cap > 0 ? Math.min(amount, cap) : amount;
}

/**
 * @param {object} plan          Plan from server/sem/planner.js
 * @param {{channel:'google'|'meta', approvedBy?:string, approvedHash?:string, dryRun?:boolean}} opts
 */
export async function publish(plan, { channel, approvedBy, approvedHash, dryRun = true }) {
  const adapter = ADAPTERS[channel];
  if (!adapter) throw new Error(`Unknown channel ${channel}`);
  const ops = adapter.toOperations(plan, { capBudget });
  if (dryRun) return { dryRun: true, operations: ops };
  if (!approvedBy || approvedHash !== planHash(plan)) throw new Error("Owner approval for this exact plan is required before publishing.");
  if (!adapter.isConfigured()) throw new Error(`${channel} API credentials are not configured.`);
  return adapter.send(ops);
}

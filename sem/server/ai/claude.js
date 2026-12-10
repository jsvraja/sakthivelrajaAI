// Thin wrapper around the Anthropic SDK: one place for model, effort, refusal fallbacks
// and structured (schema-validated) JSON output.
import Anthropic from "@anthropic-ai/sdk";
import { betaZodOutputFormat } from "@anthropic-ai/sdk/helpers/beta/zod";
import { UserError } from "../lib/safeFetch.js";
import { mockFor } from "./mock.js";

const MOCK = process.env.SEM_MOCK_AI === "1";

export const MODEL = process.env.CLAUDE_MODEL || "claude-opus-5-5";
const EFFORT = process.env.CLAUDE_EFFORT || "medium";

let client = null;
/** "ai" = Claude key set, "rules" = no key (smart templates), "demo" = SEM_MOCK_AI sample data. */
export function aiMode() {
  if (MOCK) return "demo";
  return process.env.ANTHROPIC_API_KEY || process.env.ANTHROPIC_AUTH_TOKEN ? "ai" : "rules";
}
export function aiEnabled() {
  return MOCK || Boolean(process.env.ANTHROPIC_API_KEY || process.env.ANTHROPIC_AUTH_TOKEN);
}
function getClient() {
  if (!aiEnabled()) throw new UserError("AI is not configured on this server (set ANTHROPIC_API_KEY).", 503);
  client ??= new Anthropic();
  return client;
}

export const LANG_NOTE = {
  en: "Write all explanations in simple, clear English for a small-business owner.",
  tanglish:
    "Write all explanations in Tanglish (Tamil words written in English letters, mixed naturally with English, the way people in Tamil Nadu chat on WhatsApp). Keep technical terms (meta description, H1, CPC) in English.",
  ta: "Write all explanations in Tamil script. Keep technical terms (meta description, H1, CPC) in English.",
};

/**
 * Ask Claude for JSON that matches a Zod schema.
 * @template T
 * @param {{system:string, prompt:string, schema:import('zod').ZodType<T>, effort?:string, maxTokens?:number}} opts
 * @returns {Promise<T>}
 */
export async function askJson({ system, prompt, schema, effort = EFFORT, maxTokens = 16000 }) {
  if (MOCK) return schema.parse(mockFor(schema));
  const anthropic = getClient();
  let res;
  try {
    res = await anthropic.beta.messages.parse({
      model: MODEL,
      max_tokens: maxTokens,
      betas: ["server-side-fallback-2026-07-01"],
      fallbacks: "default",
      system,
      output_config: { effort, format: betaZodOutputFormat(schema) },
      messages: [{ role: "user", content: prompt }],
    });
  } catch (e) {
    if (e instanceof Anthropic.AuthenticationError) throw new UserError("The AI key on the server is invalid.", 503);
    if (e instanceof Anthropic.RateLimitError) throw new UserError("AI is busy right now. Please try again in a minute.", 429);
    if (e instanceof Anthropic.APIConnectionError) throw new UserError("Couldn't reach the AI service. Try again.", 502);
    if (e instanceof Anthropic.APIError) throw new UserError(`AI error: ${e.message}`, 502);
    throw e;
  }
  if (res.stop_reason === "refusal") throw new UserError("The AI declined this request. Try rephrasing the inputs.", 422);
  if (res.stop_reason === "max_tokens") throw new UserError("The AI answer was too long. Try fewer keywords or ad groups.", 422);
  if (!res.parsed_output) throw new UserError("The AI returned an unexpected answer. Please try again.", 502);
  return res.parsed_output;
}

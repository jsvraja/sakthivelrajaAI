<?php
// Thin wrapper around the official Anthropic PHP SDK: model, effort, error mapping and
// schema-checked JSON output. The SDK is loaded only when a key is set (AI mode).

final class Claude
{
    public const LANG_NOTE = [
        'en' => 'Write all explanations in simple, clear English for a small-business owner.',
        'tanglish' => 'Write all explanations in Tanglish (Tamil words written in English letters, mixed naturally with English, the way people in Tamil Nadu chat on WhatsApp). Keep technical terms (meta description, H1, CPC) in English.',
        'ta' => 'Write all explanations in Tamil script. Keep technical terms (meta description, H1, CPC) in English.',
    ];

    private static $client = null;

    public static function model(): string
    {
        return (string) Config::get('CLAUDE_MODEL', 'claude-opus-5-5');
    }

    /** "ai" when a Claude key is configured, otherwise "rules" (smart templates). */
    public static function mode(): string
    {
        return Config::get('ANTHROPIC_API_KEY') ? 'ai' : 'rules';
    }

    private static function client()
    {
        if (self::$client) return self::$client;
        $autoload = dirname(__DIR__) . '/vendor/autoload.php';
        if (PHP_VERSION_ID < 80100 || !is_file($autoload)) {
            throw new UserError('AI mode needs PHP 8.1 or newer on the server. Remove the key to use smart templates.', 503);
        }
        require_once $autoload;
        self::$client = new \Anthropic\Client(
            apiKey: (string) Config::get('ANTHROPIC_API_KEY'),
            requestOptions: ['transporter' => new \GuzzleHttp\Client(['timeout' => 170.0]), 'maxRetries' => 1],
        );
        return self::$client;
    }

    /** Ask Claude for JSON matching one of the schemas in lib/schemas/<name>.json. */
    public static function json(string $system, string $prompt, string $schema, string $effort = '', int $maxTokens = 16000): array
    {
        $file = __DIR__ . "/schemas/$schema.json";
        $json = json_decode((string) file_get_contents($file), true);
        $client = self::client();
        try {
            $msg = $client->messages->create(
                model: self::model(),
                maxTokens: $maxTokens,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                outputConfig: [
                    'effort' => $effort ?: (string) Config::get('CLAUDE_EFFORT', 'medium'),
                    'format' => ['type' => 'json_schema', 'schema' => $json],
                ],
            );
        } catch (\Anthropic\Core\Exceptions\AuthenticationException $e) {
            throw new UserError('The AI key on the server is invalid.', 503);
        } catch (\Anthropic\Core\Exceptions\RateLimitException $e) {
            throw new UserError('AI is busy right now. Please try again in a minute.', 429);
        } catch (\Anthropic\Core\Exceptions\APIConnectionException $e) {
            throw new UserError("Couldn't reach the AI service. Try again.", 502);
        } catch (\Anthropic\Core\Exceptions\APIException $e) {
            throw new UserError('AI error: ' . $e->getMessage(), 502);
        }
        if ($msg->stopReason === 'refusal') throw new UserError('The AI declined this request. Try rephrasing the inputs.', 422);
        if ($msg->stopReason === 'max_tokens') throw new UserError('The AI answer was too long. Try fewer keywords or ad groups.', 422);
        foreach ($msg->content as $block) {
            if (($block->type ?? '') === 'text') {
                $data = json_decode($block->text, true);
                if (is_array($data)) return $data;
            }
        }
        throw new UserError('The AI returned an unexpected answer. Please try again.', 502);
    }
}

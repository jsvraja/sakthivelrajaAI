# Uzhavan AI voice demo

`https://sakthivelraja.ai/uzhavan/`: a visitor asks a farming question by voice in Tamil and hears a Tamil answer. Sarvam AI turns speech into text, Claude writes the answer, Sarvam AI reads it aloud.

The page shows "விரைவில் தொடங்கும்" until both keys are set.

## Setup

1. **Sarvam AI**: open an account at https://dashboard.sarvam.ai and create an API key. Under Settings → Workspace → Data policy, set **No retention (0 days)** for the Model APIs. Without this Sarvam keeps the data indefinitely.
2. **Anthropic**: open an account at https://platform.claude.com, add a small credit, set a monthly spend limit and create an API key.
3. In DirectAdmin's File Manager, open `domains/sakthivelraja.ai/course-store/config.php` and add these lines before the closing `];`:

   ```php
   'SARVAM_API_KEY' => 'paste here',
   'ANTHROPIC_API_KEY' => 'paste here',
   'VOICE_QUESTIONS_PER_DAY' => '50',
   ```

4. Open `/uzhavan/` on a phone and ask a question.

Never put a key in this repository: it is public.

## What limits the bill

- `VOICE_QUESTIONS_PER_DAY` for all visitors together (50 if not set; 0 closes the demo). The count is in `course-store/voice-usage.json`. If that file cannot be written, no question is answered.
- 10 questions an hour per visitor, 25 seconds per recording, answers under about 60 words.

Every question that reaches the paid services counts, including failed ones.

## Optional settings

| Key in `config.php` | Default |
| --- | --- |
| `VOICE_CLAUDE_MODEL` | `claude-haiku-5-5` |
| `SARVAM_STT_MODEL` | `saaras:v4` |
| `SARVAM_TTS_MODEL` | `bulbul:v3` |
| `SARVAM_SPEAKER` | `kavitha` (must belong to the speech model) |

What the assistant may and may not say is in `PROMPT` in `lib/Voice.php`.

## Tests

`php uzhavan/tests/run.php` runs the API against stand-ins for Sarvam and Claude, with no network or real keys. It does not check how good the real answers are.

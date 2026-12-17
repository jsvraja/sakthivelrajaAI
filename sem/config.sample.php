<?php
// Copy this file to config.php (same folder) on the server and fill in what you need.
// config.php is never committed to git, so keys stay private.
// Every value is optional: with no Claude key the tool runs in "smart templates" mode.
return [
    // Claude key -> AI mode. Get one at https://platform.claude.com (needs PHP 8.1+ on the host).
    'ANTHROPIC_API_KEY' => '',
    'CLAUDE_MODEL' => 'claude-opus-5-5',
    'CLAUDE_EFFORT' => 'medium',

    // Free Google key so PageSpeed / Core Web Vitals data is reliable:
    // https://developers.google.com/speed/docs/insights/v5/get-started
    'PAGESPEED_API_KEY' => '',

    // Shared password so strangers can't spend your AI budget (recommended once AI mode is on).
    'ACCESS_KEY' => '',

    // Google Maps check (Places API, New). Create a key in Google Cloud, enable "Places API (New)",
    // and restrict the key to that API. Google bills per request after a small free allowance;
    // results are cached for 6 hours so re-checks of the same business don't cost again.
    'GOOGLE_PLACES_API_KEY' => '',

    // Your details, printed on every client report.
    'AGENCY_NAME' => 'Thedal Digital',
    'AGENCY_PERSON' => 'Sakthivel Raja',
    'AGENCY_PHONE' => '',
    'AGENCY_WHATSAPP' => '',      // digits with country code, e.g. 919876543210
    'AGENCY_EMAIL' => 'hello@sakthivelraja.ai',
    'AGENCY_WEBSITE' => 'https://sakthivelraja.ai',

    // Where the client list is stored (needs ACCESS_KEY). Default: sem/data (blocked from the web).
    // 'DATA_DIR' => '/home/USER/thedal-data',

    // AI requests per visitor IP per hour.
    'AI_REQUESTS_PER_HOUR' => 40,
];

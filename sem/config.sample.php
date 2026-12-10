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

    // AI requests per visitor IP per hour.
    'AI_REQUESTS_PER_HOUR' => 40,
];

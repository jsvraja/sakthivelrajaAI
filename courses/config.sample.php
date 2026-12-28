<?php
// Copy this file to course-store/config.php, NEXT TO public_html (not inside it), and fill it in.
// Never put real keys in this repository: it is public.
return [
    // Razorpay Dashboard -> Account & Settings -> API Keys
    'RAZORPAY_KEY_ID' => '',
    'RAZORPAY_KEY_SECRET' => '',

    // The secret you type when adding the webhook in Razorpay (use a long random one).
    'RAZORPAY_WEBHOOK_SECRET' => '',

    // Only used with test keys (rzp_test_...). Test payments are free, so while test keys are in place
    // buying works only at /courses/ai-zero-to-builder/?test=<this code>.
    'TEST_CODE' => '',

    // Resend (https://resend.com) API key with "Sending access". Leave empty to send from the hosting server.
    // The domain of MAIL_FROM must be verified in Resend.
    'RESEND_API_KEY' => '',
    'MAIL_FROM' => 'hello@sakthivelraja.ai',

    // Tamil voice demo (/uzhavan/, see uzhavan/README.md). It stays closed until both keys are set.
    'SARVAM_API_KEY' => '',
    'ANTHROPIC_API_KEY' => '',
    // The most questions answered in one day, for all visitors together. This is what limits the bill.
    'VOICE_QUESTIONS_PER_DAY' => '50',

    // Gets a mail for every sale, and the replies buyers write. Use an inbox that you read.
    'SELLER_EMAIL' => 'hello@sakthivelraja.ai',

    // Opens https://sakthivelraja.ai/admin/ (buyers, free book readers, download counts). At least 12 characters,
    // used nowhere else. The page stays closed while this is empty or shorter.
    'ADMIN_PASSWORD' => '',
];

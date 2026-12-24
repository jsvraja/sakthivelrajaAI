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

    // Receives a mail for every sale; buyers see it as the sender of their download link.
    'SELLER_EMAIL' => 'hello@sakthivelraja.ai',
];

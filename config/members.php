<?php

return [
    // Off until the membership release (plan commits #4 + #8) is deployed together:
    // while false, Ses Ver / likes / polls behave exactly as before membership.
    'enforce' => (bool) env('MEMBERS_ENFORCE', false),

    // Test mode on the live site: opening /{store}?uyelik=<test_key> turns membership on for that
    // one browser only (cookie), ?uyelik=kapat turns it off again. Empty key = test mode disabled.
    'test_key' => env('MEMBERS_TEST_KEY'),
    'test_cookie' => 'qr_member_test',
    'test_cookie_days' => 30,

    // Bump when the membership part of /gizlilik changes; logins record which version was acknowledged.
    'privacy_notice_version' => '2026-11-06',

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'certs_url' => 'https://www.googleapis.com/oauth2/v3/certs',
        'issuers' => ['accounts.google.com', 'https://accounts.google.com'],
    ],
];

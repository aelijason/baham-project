<?php

return [
    // A synthetic local preview, never a production registration switch.
    'preview_enabled' => (bool) env('IDENTITY_PREVIEW_ENABLED', false),
    // Enable only after the public-account release checks have been completed.
    'accounts_enabled' => (bool) env('IDENTITY_ACCOUNTS_ENABLED', false),
    // Production reviewer access requires explicit release enablement.
    'production_admin_review_enabled' => (bool) env('IDENTITY_PRODUCTION_ADMIN_REVIEW_ENABLED', false),
    // Production always requires MFA; this opts non-production environments into the same gate.
    'admin_mfa_required' => (bool) env('IDENTITY_ADMIN_MFA_REQUIRED', false),
    'real_verification_enabled' => (bool) env('IDENTITY_REAL_VERIFICATION_ENABLED', false),
    // Separate opt-in for staging test submissions; this never enables production.
    'staging_verification_enabled' => (bool) env('IDENTITY_STAGING_VERIFICATION_ENABLED', false),
    // Local identity flow is enabled for synthetic test data only; production never reads this switch.
    'local_verification_enabled' => (bool) env('IDENTITY_LOCAL_VERIFICATION_ENABLED', env('APP_ENV') === 'local'),
    // Keep collection and production review closed until account deletion and backup retention are verified.
    'data_lifecycle_ready' => (bool) env('IDENTITY_DATA_LIFECYCLE_READY', false),
    'otp' => [
        'expire_minutes' => 10,
        'resend_seconds' => 60,
        'max_attempts' => 5,
    ],
];

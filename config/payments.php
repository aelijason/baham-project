<?php

// Manual payment verification (owner decision 2026-12-26): members pay Baham's own accounts directly,
// upload proof, and an administrator approves or rejects. No gateway, bank API or card payment exists.
return [
    // Local and testing environments are enabled; any other environment needs an explicit release switch.
    'manual_enabled' => (bool) env('PAYMENTS_MANUAL_ENABLED', false),

    // Supported account types. Members only see accounts an administrator has entered and activated.
    'methods' => ['jazzcash', 'easypaisa', 'nayapay', 'bank_transfer'],

    // Provisional default chosen by the owner ("keep default"); an order under review never expires.
    'order_expiry_hours' => (int) env('PAYMENTS_ORDER_EXPIRY_HOURS', 48),

    // Optional single alert inbox. When empty, every verified administrator account receives the alert email.
    'admin_alert_email' => env('PAYMENTS_ADMIN_ALERT_EMAIL'),

    'proof_max_kilobytes' => 5120,
    'currency' => 'PKR',
];

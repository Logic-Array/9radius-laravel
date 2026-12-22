<?php

return [
    /*
     * The API base URL including /v1, and an API key (rsk_live_… or rsk_test_…).
     * Keep the key in .env, never in this file.
     */
    'base_url' => env('NINERADIUS_URL', 'http://127.0.0.1:8080/v1'),
    'api_key' => env('NINERADIUS_API_KEY'),

    // Platform keys only: act on this tenant (Tenant-Id header).
    'tenant_id' => env('NINERADIUS_TENANT_ID'),

    // Prefixed to the SDK's User-Agent, e.g. "my-erp/2.3".
    'user_agent' => env('NINERADIUS_USER_AGENT', env('APP_NAME')),

    // HTTP timeouts in seconds (per attempt).
    'timeout' => (float) env('NINERADIUS_TIMEOUT', 10),
    'connect_timeout' => (float) env('NINERADIUS_CONNECT_TIMEOUT', 3),

    /*
     * Automatic retries inside one call: exponential backoff with full jitter,
     * Retry-After honoured, the same Idempotency-Key on every attempt.
     */
    'retry' => [
        'max_attempts' => (int) env('NINERADIUS_RETRY_ATTEMPTS', 5),
        'base_delay' => 0.5,   // seconds
        'max_delay' => 30.0,   // seconds, one backoff
        'max_elapsed' => 120.0, // seconds for the whole call; 0 = unbounded
    ],

    // Log channel for retries, rejected requests, outbox and webhook messages (null = default).
    'log_channel' => env('NINERADIUS_LOG_CHANNEL'),

    /*
     * Durable outbox: mutations stored in your database (same transaction as
     * your own change) and delivered by `php artisan radius:outbox:work`.
     * The table is shared with the Go SDK (same schema).
     */
    'outbox' => [
        'connection' => env('NINERADIUS_OUTBOX_CONNECTION'), // null = default connection
        'table' => 'radius_outbox',
        'max_attempts' => 25,
        'max_age_seconds' => 86400,
        'base_delay' => 1.0,     // seconds, first backoff
        'max_delay' => 3600.0,   // seconds, longest backoff
        'batch_size' => 50,
        'lease_seconds' => 120,
        'poll_interval' => 1.0,  // seconds between empty polls
        'purge_after_days' => 7, // radius:outbox:purge default
    ],

    /*
     * Incoming webhooks: POST {path} is verified (Standard Webhooks
     * signature), deduplicated, and dispatched as Laravel events
     * (WebhookReceived plus a typed event such as SessionStarted).
     */
    'webhook' => [
        'enabled' => (bool) env('NINERADIUS_WEBHOOK_ENABLED', true),
        'path' => env('NINERADIUS_WEBHOOK_PATH', 'radius/webhook'),
        // One secret, or several (comma-separated) while rotating: whsec_…
        'secrets' => array_values(array_filter(array_map('trim', explode(',', (string) env('NINERADIUS_WEBHOOK_SECRET', ''))))),
        'tolerance_seconds' => 300,
        'middleware' => [],      // the route is outside the "web" group, so no CSRF
        'dedupe_table' => 'radius_webhook_events',
        // Extra or replacement event classes: 'quota.80_percent' => App\Events\QuotaWarning::class
        'events' => [],
    ],
];

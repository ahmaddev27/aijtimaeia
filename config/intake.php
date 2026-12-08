<?php

return [
    /*
     * Secret of the HMAC that makes a ticket number searchable without storing it (docs/DEPLOYMENT.md).
     * It is separate from APP_KEY on purpose: rotating it would orphan every ticket, so it is never derived.
     */
    'ticket_key' => env('INTAKE_TICKET_KEY'),

    /** Days a ticket stays valid after it is generated. */
    'ticket_days' => (int) env('INTAKE_TICKET_DAYS', 30),

    /*
     * Host name of the public request link, e.g. the second name that points at the same server. Empty means the
     * link is switched off: its routes are not registered at all (fails closed). Never a real name in the repository.
     */
    'domain' => env('INTAKE_DOMAIN'),

    /** Wrong identities a ticket survives; the next one revokes it. */
    'max_failed_attempts' => (int) env('INTAKE_MAX_FAILED_ATTEMPTS', 3),

    /** Minutes a verified member may take to fill and send the form. */
    'verified_minutes' => (int) env('INTAKE_VERIFIED_MINUTES', 30),

    /** Every verification takes at least this long, so a hit and a miss answer in similar time. */
    'verify_min_ms' => (int) env('INTAKE_VERIFY_MIN_MS', 300),

    'limits' => [
        /** Verification attempts per client address per minute. */
        'verify_per_ip' => (int) env('INTAKE_VERIFY_PER_IP', 10),
        /** Every request of the public link, per client address per minute. */
        'requests_per_ip' => (int) env('INTAKE_REQUESTS_PER_IP', 60),
        /** Every request of the public link, whoever sends it, per minute. */
        'requests_global' => (int) env('INTAKE_REQUESTS_GLOBAL', 300),
        /** Verification attempts of the whole link per minute. */
        'verify_global' => (int) env('INTAKE_VERIFY_GLOBAL', 60),
    ],
];

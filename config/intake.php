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

    /**
     * Digits of a ticket number of a new ticket (10 by default, never fewer than 8). Tickets issued with 8 digits keep
     * verifying. Every page and export takes the length from the server.
     */
    'code_digits' => (int) env('INTAKE_CODE_DIGITS', 10),

    /** Wrong identities a ticket survives; the next one revokes it. */
    'max_failed_attempts' => (int) env('INTAKE_MAX_FAILED_ATTEMPTS', 3),

    /** Minutes a verified member may take to fill and send the form. */
    'verified_minutes' => (int) env('INTAKE_VERIFIED_MINUTES', 30),

    /** Minutes a family may take to fill and send the martyr form. */
    'martyr_verified_minutes' => (int) env('INTAKE_MARTYR_VERIFIED_MINUTES', 60),

    'limits' => [
        /** Failed verifications per national id per hour, whatever the address; over it every check of that id fails. */
        'failed_per_id_hour' => (int) env('INTAKE_FAILED_PER_ID_HOUR', 5),
        /** Failed verifications per client address (per /64 for IPv6) per hour, whatever the id; over it every check from that source fails. */
        'failed_per_source_hour' => (int) env('INTAKE_FAILED_PER_SOURCE_HOUR', 20),
        /** Failed verifications of the whole link in an hour that make a warning in the log (counts only). */
        'failed_alert_per_hour' => (int) env('INTAKE_FAILED_ALERT_PER_HOUR', 50),
        /** Verification attempts per client address per minute. */
        'verify_per_ip' => (int) env('INTAKE_VERIFY_PER_IP', 10),
        /** Submissions of the request form per client address per minute; separate from the checks above (#327). */
        'submit_per_ip' => (int) env('INTAKE_SUBMIT_PER_IP', 10),
        /** Every request of the public link, per client address per minute. */
        'requests_per_ip' => (int) env('INTAKE_REQUESTS_PER_IP', 60),
        /** Every request of the public link, whoever sends it, per minute. */
        'requests_global' => (int) env('INTAKE_REQUESTS_GLOBAL', 300),
        /** Verification attempts of the whole link per minute. */
        'verify_global' => (int) env('INTAKE_VERIFY_GLOBAL', 60),
        /** The martyr link has its own limits, so it never uses up the ticket link's budget. */
        'martyr_verify_per_ip' => (int) env('INTAKE_MARTYR_VERIFY_PER_IP', 10),
        'martyr_verify_global' => (int) env('INTAKE_MARTYR_VERIFY_GLOBAL', 120),
        'martyr_submit_per_ip' => (int) env('INTAKE_MARTYR_SUBMIT_PER_IP', 10),
        /** Unknown national ids per client source per hour; over it every check from that source fails. */
        'martyr_failed_per_source_hour' => (int) env('INTAKE_MARTYR_FAILED_PER_SOURCE_HOUR', 20),
    ],
];

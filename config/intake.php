<?php

return [
    /*
     * Secret of the HMAC that makes a ticket number searchable without storing it (docs/DEPLOYMENT.md).
     * It is separate from APP_KEY on purpose: rotating it would orphan every ticket, so it is never derived.
     */
    'ticket_key' => env('INTAKE_TICKET_KEY'),

    /** Days a ticket stays valid after it is generated. */
    'ticket_days' => (int) env('INTAKE_TICKET_DAYS', 30),
];

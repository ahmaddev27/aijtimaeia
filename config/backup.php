<?php

/**
 * Daily encrypted off-server database backup (docs/DEPLOYMENT.md, section 7).
 * The remote and the public key come only from the server's .env; nothing here names a provider or a host.
 */
return [
    /** rclone destination "<remote>:<path>", the remote itself is defined by RCLONE_CONFIG_<NAME>_* variables. */
    'remote' => env('BACKUP_RCLONE_REMOTE'),

    /** Public age key (age1...). The private key never lives on the server. */
    'age_recipient' => env('BACKUP_AGE_RECIPIENT'),

    /** Newest objects kept (never fewer than 30); older ones are deleted only after a successful upload. */
    'retention' => max(30, (int) env('BACKUP_RETENTION', 30)),

    /** Seconds the dump-compress-encrypt-upload pipeline may run; the queued job gets a few minutes more. */
    'timeout' => (int) env('BACKUP_TIMEOUT', 3000),

    /** Local time of the daily run, in the business timezone (a quiet hour). */
    'schedule_at' => env('BACKUP_SCHEDULE_AT', '02:30'),

    'prefix' => 'aijtimaeia',
];

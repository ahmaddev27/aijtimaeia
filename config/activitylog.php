<?php

use Spatie\Activitylog\Actions\CleanActivityLogAction;
use Spatie\Activitylog\Actions\LogActivityAction;
use Spatie\Activitylog\Models\Activity;

return [

    'enabled' => env('ACTIVITYLOG_ENABLED', true),

    // The audit trail is never pruned automatically (DATA_MODEL §9.1): nothing schedules
    // `activitylog:clean`, and a manual run is an exceptional, logged decision.
    'clean_after_days' => 365,

    // Every entry is written through App\Services\Audit\AuditLogger, which always names its log.
    'default_log_name' => 'default',

    'default_auth_driver' => null,

    'include_soft_deleted_subjects' => true,

    'activity_model' => Activity::class,

    // Fields that must never reach the audit trail, whichever code path logs them.
    'default_except_attributes' => [
        'search_name',
        'password',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'remember_token',
        'person_snapshot',
        'raw_data',
        'updated_at',
    ],

    // Entries are written inside the caller's transaction, so buffering them would break atomicity.
    'buffer' => [
        'enabled' => false,
    ],

    'actions' => [
        'log_activity' => LogActivityAction::class,
        'clean_log' => CleanActivityLogAction::class,
    ],
];

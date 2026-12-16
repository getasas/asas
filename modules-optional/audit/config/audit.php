<?php

declare(strict_types=1);

/**
 * Audit system configuration.
 *
 * Controls which models are audited, how long logs are retained,
 * and which fields are excluded from audit records.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Enable/Disable Auditing
    |--------------------------------------------------------------------------
    | Set to false to completely disable audit logging (e.g., during migrations).
    */
    'enabled' => env('AUDIT_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Default Retention Period (days)
    |--------------------------------------------------------------------------
    | Audit logs older than this will be pruned by the audit:prune command.
    */
    'retention_days' => env('AUDIT_RETENTION_DAYS', 90),

    /*
    |--------------------------------------------------------------------------
    | Sensitive Fields (excluded from audit records)
    |--------------------------------------------------------------------------
    | These fields will NEVER appear in old_values or new_values.
    */
    'sensitive_fields' => [
        'password',
        'token',
        'secret',
        'api_key',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ],

    /*
    |--------------------------------------------------------------------------
    | Excluded Models (never audited)
    |--------------------------------------------------------------------------
    | Models listed here will be completely excluded from auditing.
    */
    'excluded_models' => [
        # \App\Models\PersonalAccessToken::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-Model Retention Override (days)
    |--------------------------------------------------------------------------
    | Override the default retention for specific models.
    */
    'retention_per_model' => [
        # \App\Models\Setting::class => 365,
        # \App\Models\Transaction::class => 730,
    ],

];

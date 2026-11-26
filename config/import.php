<?php

/**
 * Settings of the Excel import readers (docs/DATA_MODEL.md section 6.3).
 */
return [
    /** How many leading rows are searched for the header row. */
    'header_scan_rows' => 5,

    /** The header row is on one of these rows at most (committee sheets use 2 or 3). */
    'max_header_row' => 3,

    /** A header row must match at least this many known headers, "name" among them. */
    'min_header_matches' => 2,

    /** Non-empty cells looked at when a column is resolved by its content. */
    'classifier_sample_cells' => 200,

    /** Share of the sampled cells that must agree before a column is classified. */
    'classifier_threshold' => 0.8,

    /** Data rows buffered per sheet so untitled columns can be classified before streaming on. */
    'content_sample_rows' => 1000,

    /** Value of the status column that marks a verified person. */
    'verified_status' => 'تم التحقق',

    /** The sheet of the leadership file that holds everyone and belongs to no committee. */
    'total_sheet' => 'كلي',

    /**
     * Leadership sheet names or committee values that name a group, not a committee (product-owner decision
     * 2026-11-26). Their members keep their roles without a committee. The names stay in the local .env
     * (comma separated) and never enter the repository.
     */
    'not_committees' => array_values(array_filter(array_map('trim', explode(',', (string) env('IMPORT_NOT_COMMITTEES', ''))))),

    /** Rows handled and written per batch (one transaction each). */
    'batch_size' => 1000,

    /** Default memory limit of the persons:import command. */
    'memory_limit' => '512M',

    /** How long the persons-import lock lives if the process dies without releasing it. */
    'lock_seconds' => 14400,

    /** File name patterns used to find the three workbooks inside --path (docs/DATA_MODEL.md 6.1). */
    'file_patterns' => [
        'main' => 'المحافظات*.xlsx',
        'allowance' => 'يتقاضى*.xlsx',
        'leadership' => 'هيئة قيادة*.xlsx',
    ],

    /** Reference cache keys dropped after a real run (docs/DATA_MODEL.md section 8). */
    'lookup_cache_keys' => [
        'lookup:governorates', 'lookup:sectors', 'lookup:regions', 'lookup:org_tasks', 'lookup:committees', 'lookup:tree',
    ],
];

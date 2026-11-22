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
];

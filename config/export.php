<?php

/**
 * Look of every Excel export (ExcelStreamWriter). The font name is only written into the file, never embedded:
 * Excel uses the copy installed on the viewer's machine (Sakkal Majalla ships with Windows).
 */
return [
    'excel' => [
        'font_name' => env('EXPORT_EXCEL_FONT_NAME', 'Sakkal Majalla'),
        'font_size' => (int) env('EXPORT_EXCEL_FONT_SIZE', 16),
        'header_fill' => 'FFFF00',

        /** Thin black border on every cell of the table, the header row included. */
        'border_color' => '000000',

        /** Column widths, in characters of the default font. */
        'column_widths' => [
            'text' => 40,
            'medium' => 24,
            'short' => 16,
        ],

        /**
         * The width kind of a column, by its column key (ExportDefinition::columnKeys()): names, descriptions and free
         * text are `text`, lookup names and date-times are `medium`. Any key not listed here is `short` (dates, numbers,
         * status, currency).
         */
        'column_kinds' => [
            'full_name' => 'text', 'person_name' => 'text', 'name' => 'text', 'person' => 'text',
            'org_task' => 'text', 'task' => 'text', 'item' => 'text', 'details' => 'text', 'subject' => 'text',
            'causer' => 'text', 'title' => 'text', 'address' => 'text', 'creator' => 'text', 'sender' => 'text', 'note' => 'text', 'existing_value' => 'text', 'incoming_value' => 'text',
            'governorate' => 'medium', 'sector' => 'medium', 'region' => 'medium', 'committee' => 'medium',
            'list' => 'medium', 'section' => 'medium', 'log' => 'medium', 'event' => 'medium', 'type' => 'medium',
            'field' => 'medium', 'resolution' => 'medium', 'existing_source' => 'medium', 'incoming_source' => 'medium',
            'time' => 'medium', 'created_at' => 'medium', 'used_at' => 'medium', 'revoked_at' => 'medium', 'last_failed_at' => 'medium', 'revoker' => 'text',
            'column' => 'medium', 'format' => 'text', 'allowed' => 'text', 'example' => 'text', 'housing_type' => 'medium', 'marital_status' => 'medium', 'task_title' => 'text', 'housing_condition' => 'text', 'case_description' => 'text',
            'studies' => 'medium', 'external' => 'medium', 'spent' => 'medium',
            'file_name' => 'text', 'registry_name' => 'text', 'notes' => 'text', 'reason' => 'text', 'review_reason' => 'text', 'candidates' => 'text',
            'dates' => 'medium', 'amounts' => 'medium', 'numbers' => 'medium', 'types' => 'medium',
            'method' => 'text', 'registry_id' => 'medium', 'structure_governorate' => 'medium', 'structure_task' => 'text', 'aid_last' => 'medium',
        ],
    ],

    /** Look of the report PDF (ReportPdfRenderer); the font itself is the letter's (config/letter.php). */
    'pdf' => [
        'font_size_pt' => (int) env('EXPORT_PDF_FONT_SIZE_PT', 11),

        /** More columns than this and the page turns landscape. */
        'landscape_from_columns' => 6,
    ],

    /** The SQL copy (mysqldump | gzip), streamed to the browser. */
    'data_copy' => [
        /** Seconds the dump may run; the connection of a slow download stays within it. */
        'timeout' => (int) env('DATA_COPY_TIMEOUT', 900),

        /** Downloads per user per hour, Excel and SQL together. */
        'per_hour' => (int) env('DATA_COPY_PER_HOUR', 4),
    ],
];

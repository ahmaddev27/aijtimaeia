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

        /** Column width limits, in characters of the default font; the heading length picks a value in between. */
        'min_column_width' => 18,
        'max_column_width' => 60,
    ],

    /** Look of the report PDF (ReportPdfRenderer); the font itself is the letter's (config/letter.php). */
    'pdf' => [
        'font_size_pt' => (int) env('EXPORT_PDF_FONT_SIZE_PT', 11),

        /** More columns than this and the page turns landscape. */
        'landscape_from_columns' => 6,
    ],
];

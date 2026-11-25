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

    /**
     * Most rows a PDF may hold (FR-EXP-03); a bigger list is refused before anything is generated and the user is
     * pointed to Excel. Clamped to 100..5000 here, the settings screen may override it later.
     */
    'max_pdf_rows' => max(100, min(5000, (int) env('EXPORT_MAX_PDF_ROWS', 1000))),

    /** Look of the report PDF (ReportPdfRenderer); the font itself is the letter's (config/letter.php). */
    'pdf' => [
        'font_size_pt' => (int) env('EXPORT_PDF_FONT_SIZE_PT', 11),

        /** More columns than this and the page turns landscape. */
        'landscape_from_columns' => 6,
    ],
];

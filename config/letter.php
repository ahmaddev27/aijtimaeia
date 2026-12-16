<?php

/*
 * Defaults of the case-study letter. The settings screen (M5-06) overrides the
 * signatory, the correspondence recipient and second signatory, the header and the paper size; a key with no stored row falls
 * back to the value here. The signatory is read from the current settings
 * when the letter is printed. Neutral text only, never real names.
 */
return [
    /** The addressee of the correspondence (#247); the case-study letter does not print it. */
    'recipient_name' => 'المرسل إليه',

    'recipient_title' => '',

    'signatory_name' => 'الموقّع',

    /** The first signatory's title on the correspondence. */
    'signatory_title' => 'أمين سر لجنة الشؤون الاجتماعية',

    /** The optional second signatory of the correspondence; empty prints one signature only. */
    'second_signatory_name' => '',

    'second_signatory_title' => '',

    /** `blank` keeps the space for pre-printed paper; `image` prints the uploaded header image. */
    'header_mode' => 'blank',

    /**
     * Default of the `export.max_pdf_rows` setting (FR-EXP-03), clamped to 100..5000. ExportManager reads the setting
     * through SettingsService, so the settings screen overrides this.
     */
    'max_pdf_rows' => max(100, min(5000, (int) env('EXPORT_MAX_PDF_ROWS', 1000))),

    /** A4 (default) or A5. */
    'paper' => env('LETTER_PAPER', 'A4'),

    /** Blank space kept at the top for pre-printed letterhead paper, and the most an uploaded picture may take (mm). */
    'letterhead_height_mm' => (int) env('LETTER_LETTERHEAD_HEIGHT_MM', 45),

    /**
     * Optional server-side TTF (e.g. a licensed font from the owner's own
     * copy). It is never committed; a missing file falls back to the bundled
     * open-licence font.
     */
    'font_path' => env('LETTER_FONT_PATH'),

    /** Bundled Lateef (SIL OFL), see resources/fonts/Lateef-OFL.txt. */
    'bundled_font_path' => resource_path('fonts/LateefRegOT.ttf'),

    'font_size_pt' => (int) env('LETTER_FONT_SIZE_PT', 17),

    /** How many previous letters the table lists at most. */
    'previous_letters_limit' => 50,
];

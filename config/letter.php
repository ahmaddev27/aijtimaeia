<?php

/*
 * Defaults of the case-study letter. The settings screen (M5-06) overrides the
 * recipient, the signatory, the header and the paper size; a key with no
 * stored row falls back to the value here. The recipient and the signatory are
 * frozen on each study when it is created (FR-LTR-09). Neutral text only,
 * never real names.
 */
return [
    'recipient_name' => 'المرسل إليه',

    'recipient_title' => '',

    'signatory_name' => 'الموقّع',

    /** `blank` keeps the space for pre-printed paper; `image` prints the uploaded header image. */
    'header_mode' => 'blank',

    /** Default of `export.max_pdf_rows` (100..5000); its consumer is M7. */
    'max_pdf_rows' => 1000,

    /** A4 (default) or A5. */
    'paper' => env('LETTER_PAPER', 'A4'),

    /** Blank space kept at the top for pre-printed letterhead paper, in millimetres. */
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

    /*
     * Who the letter is addressed to and who signs it, until the settings
     * screen (M5-06) takes over. A study copies these when it is created.
     * The defaults are neutral placeholders; set the real values in .env.
     */
    'recipient_name' => env('LETTER_RECIPIENT_NAME', 'المرسل إليه'),
    'recipient_title' => env('LETTER_RECIPIENT_TITLE', ''),
    'signatory_name' => env('LETTER_SIGNATORY_NAME', 'الموقّع'),
];

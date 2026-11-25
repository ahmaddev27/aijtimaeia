<?php

/*
 * Defaults of the case-study letter until the settings screen (M5-06) takes
 * them over. The recipient and the signatory are NOT here: they are frozen on
 * each study when it is created (FR-LTR-09).
 */
return [
    /** A4 (default) or A5. */
    'paper' => env('LETTER_PAPER', 'A4'),

    /** Absolute path of a letterhead image; empty keeps the blank space for pre-printed paper. */
    'letterhead_image' => env('LETTER_LETTERHEAD_IMAGE'),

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
];

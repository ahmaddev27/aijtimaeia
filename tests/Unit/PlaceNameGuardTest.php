<?php

/*
 * The real names are written as unicode escapes on purpose: the repository must hold no real place name in plain
 * text, and the guard under test is itself blind to these escape sequences.
 */

/** @return array{0: int, 1: string} exit status and the combined output of the check run on one line */
function runPlaceNameCheck(string $line): array
{
    $path = tempnam(sys_get_temp_dir(), 'place-guard-');
    file_put_contents($path, $line."\n");

    exec(escapeshellarg(PHP_BINARY).' '.escapeshellarg(base_path('scripts/check-sensitive-data.php')).' --file='.escapeshellarg($path).' 2>&1', $output, $status);
    unlink($path);

    return [$status, implode("\n", $output)];
}

const PLACE_GUARD_FIRST = "\u{063A}\u{0632}\u{0629}";
const PLACE_GUARD_SECOND = "\u{062E}\u{0627}\u{0646}\u{064A}\u{0648}\u{0646}\u{0633}";
const PLACE_GUARD_SECOND_SPACED = "\u{062E}\u{0627}\u{0646} \u{064A}\u{0648}\u{0646}\u{0633}";
const PLACE_GUARD_THIRD = "\u{0631}\u{0641}\u{062D}";
const PLACE_GUARD_COMMON_PHRASE = "\u{0645}\u{062D}\u{0627}\u{0641}\u{0638}\u{0629} \u{0627}\u{0644}\u{0634}\u{0645}\u{0627}\u{0644}";
const PLACE_GUARD_COMMON_WORD = "\u{0627}\u{0644}\u{0634}\u{0645}\u{0627}\u{0644}";

it('fails on a real place name and never echoes it', function (string $line) {
    [$status, $output] = runPlaceNameCheck($line);

    expect($status)->toBe(1)
        ->and($output)->toContain('possible real place name')
        ->and($output)->not->toContain($line);
})->with([
    'single name' => [PLACE_GUARD_FIRST],
    'name with a prefix letter' => ["\u{0628}".PLACE_GUARD_FIRST],
    'name in a sentence' => ['حي في '.PLACE_GUARD_THIRD.' القديمة'],
    'one-word spelling' => [PLACE_GUARD_SECOND],
    'two-word spelling' => [PLACE_GUARD_SECOND_SPACED],
    'with tatweel and diacritics' => ["\u{063A}\u{064E}\u{0632}\u{0651}\u{0640}\u{0629}"],
    'with ya instead of alef maqsura and ha instead of ta marbuta' => ["\u{063A}\u{0632}\u{0647}"],
    'governorate phrase of a common word' => [PLACE_GUARD_COMMON_PHRASE],
]);

it('passes on invented names and on the bare common words', function (string $line) {
    [$status] = runPlaceNameCheck($line);

    expect($status)->toBe(0);
})->with([
    'invented governorate' => ['محافظة السهل'],
    'invented two-word name' => ['بير سالم وبيرسالم'],
    'bare common word' => [PLACE_GUARD_COMMON_WORD],
    'common word as a direction' => [PLACE_GUARD_COMMON_WORD.' الغربي'],
]);

it('lets a true false positive through with the marker', function () {
    [$status] = runPlaceNameCheck(PLACE_GUARD_FIRST.' // @fake-place');

    expect($status)->toBe(0);
});

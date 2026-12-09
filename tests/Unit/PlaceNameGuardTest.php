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
const PLACE_GUARD_LATIN_FIRST = "\u{47}\u{61}\u{7A}\u{61}";
const PLACE_GUARD_LATIN_SECOND = "\u{4B}\u{68}\u{61}\u{6E} \u{59}\u{6F}\u{75}\u{6E}\u{69}\u{73}";
const PLACE_GUARD_LATIN_SECOND_JOINED = "\u{6B}\u{68}\u{61}\u{6E}\u{79}\u{75}\u{6E}\u{69}\u{73}";
const PLACE_GUARD_LATIN_THIRD = "\u{52}\u{61}\u{66}\u{61}\u{68}";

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
    'english single name' => [PLACE_GUARD_LATIN_FIRST],
    'english zone id' => ['Asia/'.PLACE_GUARD_LATIN_FIRST],
    'english camelCase identifier' => ['class Audit'.PLACE_GUARD_LATIN_FIRST.'TimeTest'],
    'english snake_case identifier' => ['$this->'.strtolower(PLACE_GUARD_LATIN_FIRST).'_line'],
    'english two-word spelling' => [PLACE_GUARD_LATIN_SECOND],
    'english one-word spelling' => ['// '.PLACE_GUARD_LATIN_SECOND_JOINED],
    'english third name in a sentence' => ['the office in '.PLACE_GUARD_LATIN_THIRD.' opened'],
]);

it('passes on invented names and on the bare common words', function (string $line) {
    [$status] = runPlaceNameCheck($line);

    expect($status)->toBe(0);
})->with([
    'invented governorate' => ['محافظة السهل'],
    'invented two-word name' => ['بير سالم وبيرسالم'],
    'bare common word' => [PLACE_GUARD_COMMON_WORD],
    'common word as a direction' => [PLACE_GUARD_COMMON_WORD.' الغربي'],
    'english invented names and ordinary words' => ['the business time zone of Plainville and a gazette'],
]);

it('lets a true false positive through with the marker', function () {
    [$status] = runPlaceNameCheck(PLACE_GUARD_FIRST.' // @fake-place');

    expect($status)->toBe(0);
});

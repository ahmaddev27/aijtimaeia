<?php

declare(strict_types=1);

/*
 * Blocks real personal data from entering the repository.
 *
 *   php scripts/check-sensitive-data.php --all          every tracked file (CI)
 *   php scripts/check-sensitive-data.php --staged       staged content of staged files (pre-commit hook)
 *   php scripts/check-sensitive-data.php --file=PATH    one file, e.g. a commit message (commit-msg hook)
 *
 * Matched values are never printed, so the check itself cannot leak data into logs.
 * A line that deliberately holds fake test data opts out with the marker "@fake-pii".
 *
 * Real place names (governorates, sectors, regions, cities, camps; Arabic and English spellings) are blocked too. The list holds only SHA-256 hashes
 * of normalized forms (no tatweel or diacritics; alef forms, ta marbuta and ya unified; the leading article and one
 * prefix letter dropped), compared with every single word and every two-word window of a line, so this file never
 * spells a name. Words that are also common (a direction, "middle") are listed only inside their place phrase.
 * A true false positive opts out with the marker "@fake-place" on its line. To add a name, hash its normalized form
 * with sha256 and append the digest; never write the name here.
 */

const FAKE_DATA_MARKER = '@fake-pii';

const FAKE_PLACE_MARKER = '@fake-place';

const REAL_PLACE_NAME_HASHES = [
    '45ea7ddd48bb2d51f8cf87b9988ddd343d988476ab4657ba792976fe116b6e46',
    '396b4d1d50ef1e81e4a2962a776ba4efb8af8498c5ae1cda4e67281ded9c6baa',
    '3f51db2d1f09fc4a537b7ba9060dd13671842cde34564b10e0ae8edf15fd4803',
    'e6a237d0a335d9646ada6e4fd97e84baa7a366b8dca1d80929c60003b81b4fc9',
    '7b38895a3a5415f7f061b4d670b187b7113d27d6ff5495693e1fb3f27735a94a',
    '2c4d8bc1f90fd077ef80150d8ad7e502d3f3e11e8668ee723af19ad1322b88b3',
    // English spellings, lowercase, camelCase and snake_case split into words.
    '4d7a59061bf78add2ec5598a00a86ae2fa554d99c20e7cbfde6c1ab7025027a4',
    '46ea1f6b6d1061ab0548b01a77b3448f54aa41bbb5b11364586e341dfeba4f16',
    'eb502131647b7348274e4d77beb993a060df710a069ce256b4535f21d4f63202',
    'a4454d586042bc99aa9ee324d4c4e0155536305b15ebc88125bac48fd3c5dc9d',
    '877046726f7f5ee8f75a490aa6493c27010fc24183d423b2d8c3edc3c7f7afe7',
    '31837fcdf86c7ccf0e7e65630f9b426662c692e6620834ccd53ce7f748a35706',
    'bb8b2611f31dd259cb8f02e41bf3ef5af966a3c376fe5be4502217223d594319',
    '13788f008a57fc9ce20e9efb8020b8ea941630b78b15429181cbe26628060852',
    '35cc0e9dcbd1546df80555a002409e2d7868e8e144df39a53fb1392e9a642846',
    'be8480ed6d6a907246934140bad4a0c82acc87bf274dd5f2fd05823e5a8cf68a',
    '3a50c03d36ea3a956fa8c14b6bc50d684d1873f8779a214fbedda9627f82ccea',
];

const MAX_SCANNED_BYTES = 5 * 1024 * 1024;

const FORBIDDEN_EXTENSIONS = [
    'xlsx', 'xlsm', 'xlsb', 'xls', 'ods', 'csv', 'tsv',
    'docx', 'doc', 'odt', 'rtf', 'pdf',
    'sql', 'dump', 'bak', 'sqlite', 'sqlite3', 'db',
    'zip', 'rar', '7z', 'gz', 'tgz', 'tar',
];

// Planning documents generated from reviewed sources in docs/; they hold no personal data.
const ALLOWED_DOCUMENTS = ['docs/SRS.docx', 'docs/milestones.xlsx'];

// Office, PDF and database files are caught even when renamed to an innocent extension.
const FORBIDDEN_SIGNATURES = [
    "PK\x03\x04" => 'zip archive or office document',
    "\xD0\xCF\x11\xE0" => 'legacy office document',
    '%PDF' => 'PDF document',
    "SQLite format 3\x00" => 'SQLite database',
];

const NOT_SCANNED_FILES = ['composer.lock', 'package-lock.json'];
const NOT_SCANNED_DIRECTORIES = ['public/build/', 'vendor/', 'node_modules/'];
const NOT_SCANNED_EXTENSIONS = ['png', 'jpg', 'jpeg', 'gif', 'webp', 'ico', 'svg', 'woff', 'woff2', 'ttf', 'otf', 'eot'];

const PHONE_PATTERNS = [
    '/(?<!\d)05\d{8}(?!\d)/',                 // local mobile: 05xxxxxxxx
    '/(?<!\d)5[69]\d{7}(?!\d)/',              // mobile that lost its leading zero in Excel
    '/(?<!\d)(?:\+|00)97[02]5\d{8}(?!\d)/',   // international form
];

exit(main($argv));

function main(array $arguments): int
{
    $option = $arguments[1] ?? '';

    if ($option === '--all') {
        return report(scanFiles(gitFileList(['ls-files', '-z']), readFromWorkingTree(...)));
    }

    if ($option === '--staged') {
        $stagedFiles = gitFileList(['diff', '--cached', '--name-only', '-z', '--diff-filter=ACMR']);

        return report(scanFiles($stagedFiles, readFromIndex(...)));
    }

    if (str_starts_with($option, '--file=')) {
        $path = substr($option, strlen('--file='));

        return report(scanContent($path, (string) @file_get_contents($path)));
    }

    fwrite(STDERR, "Usage: php scripts/check-sensitive-data.php --all | --staged | --file=PATH\n");

    return 2;
}

/** @return list<string> */
function gitFileList(array $gitArguments): array
{
    // shell_exec() returns null both when git fails and when it prints nothing, and nothing staged is normal
    // (an amend that only rewrites the message), so the exit code decides. Git's stderr goes straight through.
    $process = proc_open(['git', ...$gitArguments], [1 => ['pipe', 'w']], $pipes);

    if (! is_resource($process)) {
        gitListFailed();
    }

    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    if (proc_close($process) !== 0) {
        gitListFailed();
    }

    return array_values(array_filter(explode("\0", $output), static fn (string $path): bool => $path !== ''));
}

function gitListFailed(): never
{
    fwrite(STDERR, "Could not list files with git.\n");
    exit(2);
}

function readFromWorkingTree(string $path): ?string
{
    $content = @file_get_contents($path);

    return $content === false ? null : $content;
}

function readFromIndex(string $path): ?string
{
    $content = shell_exec('git show ' . escapeshellarg(':' . $path));

    return is_string($content) ? $content : null;
}

/**
 * @param  list<string>  $paths
 * @param  callable(string): ?string  $read
 * @return list<string>
 */
function scanFiles(array $paths, callable $read): array
{
    $violations = [];

    foreach ($paths as $path) {
        $path = str_replace('\\', '/', $path);

        if (in_array($path, ALLOWED_DOCUMENTS, true)) {
            continue;
        }

        if (in_array(extensionOf($path), FORBIDDEN_EXTENSIONS, true)) {
            $violations[] = "{$path}  data file type is not allowed in the repository";

            continue;
        }

        if (isNotScanned($path)) {
            continue;
        }

        $content = $read($path);

        if ($content !== null) {
            array_push($violations, ...scanContent($path, $content));
        }
    }

    return $violations;
}

/** @return list<string> */
function scanContent(string $path, string $content): array
{
    foreach (FORBIDDEN_SIGNATURES as $signature => $description) {
        if (str_starts_with($content, $signature)) {
            return ["{$path}  looks like a {$description}"];
        }
    }

    if (strlen($content) > MAX_SCANNED_BYTES) {
        return ["{$path}  file is too large to be source code; data dumps are not allowed"];
    }

    if (str_contains(substr($content, 0, 8000), "\0")) {
        return [];
    }

    $violations = [];

    // Not \R: without the /u flag it also splits at the byte 0x85, which sits inside Arabic letters such as the one for m.
    foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $index => $line) {
        if (str_contains($line, FAKE_DATA_MARKER)) {
            continue;
        }

        $line = toWesternDigits($line);
        $location = $path . ':' . ($index + 1);

        if (containsNationalId($line)) {
            $violations[] = "{$location}  possible national ID number";
        }

        if (containsPhoneNumber($line)) {
            $violations[] = "{$location}  possible phone number";
        }

        if (containsRealPlaceName($line)) {
            $violations[] = "{$location}  possible real place name (use an invented one)";
        }
    }

    return $violations;
}

function containsNationalId(string $line): bool
{
    preg_match_all('/(?<!\d)\d{9}(?!\d)/', $line, $matches);

    foreach ($matches[0] as $candidate) {
        if ($candidate !== '000000000' && passesCheckDigit($candidate)) {
            return true;
        }
    }

    return false;
}

// Palestinian ID check digit: weights 1,2,1,2,... from the left, products above 9 lose 9, total divisible by 10.
function passesCheckDigit(string $digits): bool
{
    $sum = 0;

    foreach (str_split($digits) as $position => $digit) {
        $product = (int) $digit * ($position % 2 === 0 ? 1 : 2);
        $sum += $product > 9 ? $product - 9 : $product;
    }

    return $sum % 10 === 0;
}

function containsPhoneNumber(string $line): bool
{
    foreach (PHONE_PATTERNS as $pattern) {
        if (preg_match($pattern, $line) === 1) {
            return true;
        }
    }

    return false;
}

function containsRealPlaceName(string $line): bool
{
    if (str_contains($line, FAKE_PLACE_MARKER)) {
        return false;
    }

    return hasPlaceHashInWords(array_map(placeWordForms(...), englishPlaceWords($line)))
        || (preg_match('/\p{Arabic}/u', $line) === 1 && hasPlaceHashInWords(array_map(placeWordForms(...), placeWords($line))));
}

/** @param  list<list<string>>  $words  the forms of each word of a line */
function hasPlaceHashInWords(array $words): bool
{
    foreach ($words as $index => $forms) {
        $window = isset($words[$index + 1]) ? joinForms($forms, $words[$index + 1]) : [];

        if (hasPlaceHash([...$forms, ...$window])) {
            return true;
        }
    }

    return false;
}

/** @return list<string> lowercase Latin words; camelCase, snake_case and kebab-case split into words */
function englishPlaceWords(string $line): array
{
    $spaced = preg_replace('/(?<=[a-z])(?=[A-Z])/', ' ', $line) ?? '';

    return preg_split('/[^a-z]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/** @return list<string> */
function placeWords(string $line): array
{
    $text = preg_replace('/[\x{0640}\x{064B}-\x{065F}\x{0670}]/u', '', $line) ?? '';
    $text = strtr($text, ['أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا', 'ة' => 'ه', 'ى' => 'ي']);

    return preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/** @return list<string> the word, and the word without one prefix letter and/or the article */
function placeWordForms(string $word): array
{
    $forms = [$word];

    if (preg_match('/^[وفبلك](.+)$/u', $word, $match) === 1) {
        $forms[] = $match[1];
    }

    foreach ($forms as $form) {
        if (str_starts_with($form, 'ال')) {
            $forms[] = mb_substr($form, 2);
        }
    }

    return array_values(array_unique($forms));
}

/**
 * @param  list<string>  $first
 * @param  list<string>  $second
 * @return list<string>
 */
function joinForms(array $first, array $second): array
{
    $joined = [];

    foreach ($first as $head) {
        foreach ($second as $tail) {
            $joined[] = $head . ' ' . $tail;
        }
    }

    return $joined;
}

/** @param  list<string>  $candidates */
function hasPlaceHash(array $candidates): bool
{
    foreach ($candidates as $candidate) {
        if (in_array(hash('sha256', $candidate), REAL_PLACE_NAME_HASHES, true)) {
            return true;
        }
    }

    return false;
}

function toWesternDigits(string $text): string
{
    return strtr($text, [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ]);
}

function extensionOf(string $path): string
{
    return strtolower(pathinfo($path, PATHINFO_EXTENSION));
}

function isNotScanned(string $path): bool
{
    if (in_array($path, NOT_SCANNED_FILES, true) || in_array(extensionOf($path), NOT_SCANNED_EXTENSIONS, true)) {
        return true;
    }

    foreach (NOT_SCANNED_DIRECTORIES as $directory) {
        if (str_starts_with($path, $directory)) {
            return true;
        }
    }

    return false;
}

/** @param  list<string>  $violations */
function report(array $violations): int
{
    if ($violations === []) {
        fwrite(STDOUT, "Sensitive-data check passed.\n");

        return 0;
    }

    fwrite(STDERR, "Sensitive-data check FAILED. Real personal data must never enter the repository.\n");

    foreach ($violations as $violation) {
        fwrite(STDERR, "  {$violation}\n");
    }

    fwrite(STDERR, "If a line holds deliberately fake test data, add the marker " . FAKE_DATA_MARKER . " to that line.\n");

    return 1;
}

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
 */

const FAKE_DATA_MARKER = '@fake-pii';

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

    foreach (preg_split('/\R/', $content) ?: [] as $index => $line) {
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

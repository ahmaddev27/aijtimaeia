<?php

namespace App\Services\SheetCheck;

use App\Services\Import\CaseStudies\CaseImportColumns;

/**
 * Finds the header row and what each column holds. Only the name, the ID and the serial are also guessed from the
 * content; the other columns are taken by their header, and the user can set any of them by hand.
 */
final class SheetColumnDetector
{
    private const SAMPLE_ROWS = 500;

    private const SAMPLES = 3;

    private const SAMPLE_LENGTH = 50;

    public function __construct(
        private readonly SheetCellParser $cells,
        private readonly SheetHeaderDetector $headers,
        private readonly SheetHeaderRowDetector $headerRows,
        private readonly SheetContentDetector $content,
        private readonly SheetOtherColumnsFinder $others,
    ) {}

    /** @param  array<string, int>  $forced  role => zero-based column, SheetColumns::NONE for «none» (SheetCheckOptions::$columns) */
    public function detect(RawSheet $sheet, array $forced = [], ?SheetProfileColumns $profile = null): SheetColumns
    {
        $profile ??= SheetProfileColumns::payments();
        $headerRow = $this->headerRows->headerRow($sheet, $profile);
        $header = $headerRow === null ? [] : $sheet->rows[$headerRow];
        $body = array_filter($sheet->rows, fn (int $number): bool => $number > ($headerRow ?? 0), ARRAY_FILTER_USE_KEY);
        $sample = array_slice($body, 0, self::SAMPLE_ROWS, true);
        [$name, $id, $names, $profile] = $this->nameAndId($sample, $header, $sheet->width, $forced, $profile);
        $free = $this->without($this->without($this->freeColumns($sheet->width, $forced), $name), $id);
        $people = $this->peopleRows($sample, $name, $id);
        $serial = $this->content->serialColumn($people, $header, $free, $profile);
        $free = $this->without($free, $serial);
        // In a saved list one filled cell is enough, wherever it stands: what a column holds is kept, not weighed.
        $rows = $profile->isList() ? $body : $people;
        $optional = $this->optionalColumns($rows, $header, $free, $sheet->width, $forced, $names, $profile);

        return new SheetColumns(
            $headerRow,
            $name,
            $id,
            $serial,
            $optional['governorate'],
            $optional['amount'] ?? null,
            $optional['currency'] ?? null,
            $optional['date'],
            $this->columnList($header, $body, $sheet->width),
            array_diff_key($optional, array_flip(SheetColumns::ROLES)),
        );
    }

    /**
     * A saved list keeps the ID and the phone it reads, and whose they are is told by the name they stand behind: there
     * the name is found first.
     *
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  array<string, int>  $forced
     * @return array{int|null, int|null, SheetNameColumns, SheetProfileColumns}
     */
    private function nameAndId(array $rows, array $header, int $width, array $forced, SheetProfileColumns $profile): array
    {
        $free = $this->freeColumns($width, $forced);
        $findName = fn (array $free): ?int => $this->choose('name', $width, $forced, fn (): ?int => $this->content->nameColumn($rows, $header, $free, $profile));
        $findId = fn (array $free, SheetProfileColumns $profile, ?SheetNameColumns $names): ?int => $this->choose('id', $width, $forced, fn (): ?int => $this->content->idColumn($rows, $header, $free, $profile, $names));

        $name = $profile->isList() ? $findName($free) : null;
        if ($name === null) {
            $id = $findId($free, $profile, null);
            $name = $findName($this->without($free, $id));

            return [$name, $id, new SheetNameColumns($name ?? $id ?? 0), $profile];
        }
        $profile = $this->headers->about($header[$name] ?? null, $profile);
        $names = $this->others->find($name, $rows, $header, $free, $profile);

        return [$name, $findId($this->without($free, $name), $profile, $names), $names, $profile];
    }

    /**
     * @param  array<string, int>  $forced
     * @return list<int>
     */
    private function freeColumns(int $width, array $forced): array
    {
        $all = $width > 0 ? range(0, $width - 1) : [];

        return array_values(array_diff($all, $forced));
    }

    /**
     * @param  list<int>  $free
     * @return list<int>
     */
    private function without(array $free, ?int $column): array
    {
        return array_values(array_filter($free, fn (int $candidate): bool => $candidate !== $column));
    }

    /**
     * What the user set wins; a column beyond the sheet is ignored.
     *
     * @param  array<string, int>  $forced
     * @param  callable(): ?int  $guess
     */
    private function choose(string $role, int $width, array $forced, callable $guess): ?int
    {
        $column = $forced[$role] ?? null;
        if ($column === SheetColumns::NONE) {
            return null;
        }

        return $column !== null && $column >= 0 && $column < $width ? $column : $guess();
    }

    /**
     * Rows with a name or an ID and something beside it: signature lines must not thin out the optional columns.
     *
     * @param  array<int, list<mixed>>  $rows
     * @return array<int, list<mixed>>
     */
    private function peopleRows(array $rows, ?int $name, ?int $id): array
    {
        if ($name === null && $id === null) {
            return $rows;
        }

        return array_filter($rows, function (array $cells) use ($name, $id): bool {
            $named = ($name !== null && ! $this->cells->blank($cells[$name] ?? null))
                || ($id !== null && ! $this->cells->blank($cells[$id] ?? null));

            return $named && count(array_filter($cells, fn (mixed $cell): bool => ! $this->cells->blank($cell))) > 1;
        });
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     * @param  array<string, int>  $forced
     * @return array<string, int|null> by optional role of the profile
     */
    private function optionalColumns(array $rows, array $header, array $free, int $width, array $forced, SheetNameColumns $names, SheetProfileColumns $profile): array
    {
        $chosen = [];
        foreach ($profile->optionalRoles() as $role) {
            $chosen[$role] = $this->choose($role, $width, $forced, fn (): ?int => $this->byHeader($role, $rows, $header, $free, $names, $profile));
            $free = $this->without($free, $chosen[$role]);
        }

        return $chosen;
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    private function byHeader(string $role, array $rows, array $header, array $free, SheetNameColumns $names, SheetProfileColumns $profile): ?int
    {
        $matching = array_filter($free, fn (int $column): bool => $this->headers->matches($role, $header[$column] ?? null, $profile)
            && (! $profile->isList() || $this->belongsToListed($role, $header[$column] ?? null, $column, $names, $profile))
            && $this->filledEnough($role, $rows, $column, $profile));
        // A heading that says it is a date beats a nearer one that only shares a word with it, and in a list one that
        // names the listed person beats a plain one.
        $rank = fn (int $column): array => [
            $role === 'date' && ! $this->headers->saysDate($header[$column] ?? null),
            $profile->isList() && ! $this->headers->namesListed($role, $header[$column] ?? null, $profile),
            $profile->isList() && ! $names->standsWithListed($column),
            abs($column - $names->listed),
            $column,
        ];
        usort($matching, fn (int $a, int $b): int => $rank($a) <=> $rank($b));

        return $matching[0] ?? null;
    }

    private function belongsToListed(string $role, mixed $header, int $column, SheetNameColumns $names, SheetProfileColumns $profile): bool
    {
        if (! $this->headers->tellsOfListed($role, $header, $profile)) {
            return false;
        }

        return match (true) {
            $this->headers->namesListed($role, $header, $profile) => true,
            $profile->goesByPlace($role) => $names->standsWithListed($column),
            // Behind the name of a clerk stands the phone of the clerk, while that of a wife is still the family's.
            default => $role !== 'phone' || ! $names->standsWithStranger($column),
        };
    }

    /**
     * For the sheet check half of the rows at least, which leaves a side table out; an amount column must also hold
     * numbers.
     *
     * @param  array<int, list<mixed>>  $rows
     */
    private function filledEnough(string $role, array $rows, int $column, SheetProfileColumns $profile): bool
    {
        $filled = array_filter(array_column($rows, $column), fn (mixed $cell): bool => ! $this->cells->blank($cell));
        if ($filled === [] || (! $profile->isList() && 2 * count($filled) < count($rows))) {
            return false;
        }
        if ($role !== 'amount') {
            return true;
        }
        $numbers = array_filter($filled, fn (mixed $cell): bool => $this->cells->amount($cell) !== null);

        return count($numbers) >= 0.6 * count($filled);
    }

    /**
     * @param  list<mixed>  $header
     * @param  array<int, list<mixed>>  $body
     * @return list<array{index: int, letter: string, header: string|null, samples: list<string>}>
     */
    private function columnList(array $header, array $body, int $width): array
    {
        $list = [];
        for ($column = 0; $column < $width; $column++) {
            $title = $this->cells->text($header[$column] ?? null);
            $samples = $this->samples($body, $column);
            if ($title !== null || $samples !== []) {
                $list[] = ['index' => $column, 'letter' => CaseImportColumns::letter($column), 'header' => $title, 'samples' => $samples];
            }
        }

        return $list;
    }

    /**
     * @param  array<int, list<mixed>>  $body
     * @return list<string>
     */
    private function samples(array $body, int $column): array
    {
        $samples = [];
        foreach ($body as $cells) {
            $text = $this->cells->text($cells[$column] ?? null);
            if ($text !== null) {
                $samples[mb_substr($text, 0, self::SAMPLE_LENGTH)] = mb_substr($text, 0, self::SAMPLE_LENGTH);
                if (count($samples) === self::SAMPLES) {
                    break;
                }
            }
        }

        return array_values($samples);
    }
}

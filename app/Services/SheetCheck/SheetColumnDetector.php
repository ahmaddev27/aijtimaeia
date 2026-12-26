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
        private readonly SheetContentDetector $content,
    ) {}

    /** @param  array<string, int>  $forced  role => zero-based column, SheetColumns::NONE for «none» (SheetCheckOptions::$columns) */
    public function detect(RawSheet $sheet, array $forced = [], ?SheetProfileColumns $profile = null): SheetColumns
    {
        $profile ??= SheetProfileColumns::payments();
        $headerRow = $this->headers->headerRow($sheet, $profile);
        $header = $headerRow === null ? [] : $sheet->rows[$headerRow];
        $body = array_filter($sheet->rows, fn (int $number): bool => $number > ($headerRow ?? 0), ARRAY_FILTER_USE_KEY);
        $sample = array_slice($body, 0, self::SAMPLE_ROWS, true);
        $free = $this->freeColumns($sheet->width, $forced);

        $id = $this->choose('id', $sheet->width, $forced, fn (): ?int => $this->content->idColumn($sample, $header, $free, $profile));
        $free = $this->without($free, $id);
        $name = $this->choose('name', $sheet->width, $forced, fn (): ?int => $this->content->nameColumn($sample, $header, $free, $profile));
        $free = $this->without($free, $name);
        $people = $this->peopleRows($sample, $name, $id);
        $serial = $this->content->serialColumn($people, $header, $free, $profile);
        $free = $this->without($free, $serial);
        // In a saved list one filled cell is enough, wherever it stands: what a column holds is kept, not weighed.
        $rows = $profile->isList() ? $body : $people;
        $optional = $this->optionalColumns($rows, $header, $free, $sheet->width, $forced, $name ?? $id ?? 0, $profile);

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
    private function optionalColumns(array $rows, array $header, array $free, int $width, array $forced, int $anchor, SheetProfileColumns $profile): array
    {
        $chosen = [];
        foreach ($profile->optionalRoles() as $role) {
            $chosen[$role] = $this->choose($role, $width, $forced, fn (): ?int => $this->byHeader($role, $rows, $header, $free, $anchor, $profile));
            $free = $this->without($free, $chosen[$role]);
        }

        return $chosen;
    }

    /**
     * @param  array<int, list<mixed>>  $rows
     * @param  list<mixed>  $header
     * @param  list<int>  $free
     */
    private function byHeader(string $role, array $rows, array $header, array $free, int $anchor, SheetProfileColumns $profile): ?int
    {
        $matching = array_filter($free, fn (int $column): bool => $this->headedAs($role, $header[$column] ?? null, $profile)
            && $this->filledEnough($role, $rows, $column, $profile));
        // A heading that says it is a date beats a nearer one that only shares a word with it.
        $rank = fn (int $column): array => [
            $role === 'date' && ! $this->headers->saysDate($header[$column] ?? null),
            abs($column - $anchor),
            $column,
        ];
        usort($matching, fn (int $a, int $b): int => $rank($a) <=> $rank($b));

        return $matching[0] ?? null;
    }

    /** A saved list keeps what it reads about a person, so «جوال الزوجة» or «جوال ولي الأمر» must not pass for their own phone. */
    private function headedAs(string $role, mixed $header, SheetProfileColumns $profile): bool
    {
        return $this->headers->matches($role, $header, $profile)
            && ! ($profile->isList() && $this->headers->aboutOtherPerson($header))
            && ! ($role === 'phone' && $this->headers->aboutRelative($header))
            && ! ($role === 'date' && $this->headers->aboutSomethingElseThanDate($header));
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

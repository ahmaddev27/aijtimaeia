<?php

namespace App\Services\Persons;

use App\Services\Search\OtherNamesResult;
use App\Support\ArabicNormalizer;
use Illuminate\Support\Facades\DB;

/**
 * Keeps `persons.other_names` and `persons.other_search_names` (#385): the distinct spellings of a person's name found
 * in the rows imported from the files, other than the approved one. The approved name is never touched.
 *
 * It works on a batch of people with one read of the people, one read of their source rows and one upsert, so no query
 * runs in a loop. Bulk import writes skip model events, so the import and the observer both call it explicitly.
 */
final class PersonOtherNamesService
{
    public const CHUNK = 1000;

    /** At most this many spellings are kept per person, so a damaged file cannot grow a row without limit. */
    public const MAX_NAMES = 10;

    private const MAX_LENGTH = 190;

    /** Imported headers differ («الاسم»، «الاسم رباعي»...): every key holding this word is a name cell. */
    private const NAME_KEY_MARKER = 'الاسم';

    /**
     * @param  list<int>  $personIds
     */
    public function refresh(array $personIds, bool $dryRun = false): OtherNamesResult
    {
        $totals = new OtherNamesResult;

        foreach (array_chunk(array_values(array_unique($personIds)), self::CHUNK) as $chunk) {
            $totals = $totals->plus($dryRun ? $this->refreshChunk($chunk, true) : DB::transaction(fn (): OtherNamesResult => $this->refreshChunk($chunk, false)));
        }

        return $totals;
    }

    /** @param  list<int>  $ids */
    private function refreshChunk(array $ids, bool $dryRun): OtherNamesResult
    {
        $query = DB::table('persons')->whereIn('id', $ids)
            ->select(['id', 'full_name', 'search_name', 'other_names', 'other_search_names']);
        $dryRun || $query->lockForUpdate();

        $people = $query->get();
        $records = $this->recordsByPerson($people->pluck('id')->all());
        $rows = [];
        $withNames = 0;

        foreach ($people as $person) {
            $names = $this->spellings($person->search_name, $records[$person->id] ?? []);
            $withNames += $names === [] ? 0 : 1;
            $this->differs($person, $names) && $rows[] = $this->row($person, $names);
        }

        $dryRun || $rows === [] || DB::table('persons')->upsert($rows, ['id'], ['other_names', 'other_search_names']);

        return new OtherNamesResult($people->count(), $withNames, count($rows));
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int, list<string>> person id => the raw_data JSON of each of its source rows, oldest first
     */
    private function recordsByPerson(array $ids): array
    {
        $byPerson = [];

        foreach (DB::table('source_records')->whereIn('person_id', $ids)->orderBy('id')->select(['person_id', 'raw_data'])->get() as $record) {
            $byPerson[(int) $record->person_id][] = (string) $record->raw_data;
        }

        return $byPerson;
    }

    /**
     * @param  list<string>  $rawRows
     * @return list<string> the first written form of each distinct normalized name other than the approved one
     */
    private function spellings(string $approvedSearchName, array $rawRows): array
    {
        $found = [];

        foreach ($rawRows as $json) {
            foreach ($this->namesIn($json) as $name) {
                $key = ArabicNormalizer::forSearch($name);
                $key === '' || $key === $approvedSearchName || isset($found[$key]) || $found[$key] = $name;
            }
        }

        return array_slice(array_values($found), 0, self::MAX_NAMES);
    }

    /** @return list<string> */
    private function namesIn(string $json): array
    {
        $cells = json_decode($json, true);
        $names = [];

        foreach (is_array($cells) ? $cells : [] as $key => $value) {
            if (is_string($value) && str_contains((string) $key, self::NAME_KEY_MARKER)) {
                $names[] = mb_substr(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, self::MAX_LENGTH);
            }
        }

        return array_values(array_filter($names, fn (string $name): bool => $name !== ''));
    }

    /** @param  list<string>  $names */
    private function differs(object $person, array $names): bool
    {
        $stored = $person->other_names === null ? [] : json_decode($person->other_names, true);

        return $stored !== $names || (string) $person->other_search_names !== $this->searchText($names);
    }

    /**
     * The insert half of the upsert needs the not-null columns; the update half only writes the two new ones.
     *
     * @param  list<string>  $names
     * @return array<string, mixed>
     */
    private function row(object $person, array $names): array
    {
        return [
            'id' => $person->id,
            'full_name' => $person->full_name,
            'search_name' => $person->search_name,
            'other_names' => $names === [] ? null : json_encode($names, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'other_search_names' => $names === [] ? null : $this->searchText($names),
        ];
    }

    /** @param  list<string>  $names */
    private function searchText(array $names): string
    {
        return implode(' ', array_map(ArabicNormalizer::forSearch(...), $names));
    }
}

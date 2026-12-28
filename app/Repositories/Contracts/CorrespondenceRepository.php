<?php

namespace App\Repositories\Contracts;

use App\Models\Correspondence;
use App\Services\Correspondences\EditableLetterLine;
use App\Services\Correspondences\StudyCorrespondence;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * The `correspondences` table and its pivots: `correspondence_case_studies` and, for a humanitarian case's letter,
 * `correspondence_external_cases`. The second table may not exist yet (the owner runs the migration by hand after the
 * deploy), so only the methods named for external cases read it, and the study methods never do.
 */
interface CorrespondenceRepository
{
    /** @param  array<string, mixed>  $attributes */
    public function create(array $attributes): Correspondence;

    /**
     * Writes the pivot rows in one statement.
     *
     * @param  list<array{case_study_id: int, amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null, task: string|null}>  $studies
     */
    public function addStudies(int $correspondenceId, array $studies): void;

    /**
     * Writes the pivot rows of the humanitarian cases in one statement.
     *
     * @param  list<array{external_case_id: int, amount: string, currency: string, full_name: string, national_id: string, phone: string|null, gender: string|null}>  $cases
     */
    public function addExternalCases(int $correspondenceId, array $cases): void;

    public function find(int $id): ?Correspondence;

    /**
     * One page of the list, newest first (the primary key serves the order).
     *
     * @return LengthAwarePaginator<int, Correspondence>
     */
    public function paginate(int $perPage): LengthAwarePaginator;

    /**
     * The studies of one correspondence in the order they were added, read from the pivot snapshots only: nothing
     * of the study or the person is read again, so a reprint changes only after an edit of a disbursed study wrote its
     * row anew (`updateStudyLine()`). A letter of a humanitarian case has no study rows and is read from its own pivot,
     * only then, so a study letter never touches the newer table.
     *
     * @return list<array{amount: string, currency: string, full_name: string, national_id: string, phone: string, gender: string|null, task: string|null, governorate_id: int|null, sender_name: string|null, person_id: int|null, study_task: string|null}> the governorate and the sender are the study's own
     */
    public function lines(int $correspondenceId): array;

    /**
     * The lines of one correspondence as its page and its save read them, in the order they were added: what the letter
     * holds and, for a study's line, what the study and its person have today (a soft-deleted study included). With
     * `$lock` the letter's own rows are locked, and they alone, so the stored values are the latest committed ones. The
     * caller of a locking read has locked the studies or the case first.
     *
     * @return list<EditableLetterLine>
     */
    public function editableLines(int $correspondenceId, bool $lock = false): array;

    /** The letter under a row lock until the transaction ends, or null when it is gone. */
    public function lockById(int $id): ?Correspondence;

    /** Writes the text of a letter without moving `updated_at`: a text edit must never make an old letter current again. */
    public function writeReason(int $letterId, string $reason): void;

    /**
     * Writes the role, ID and phone of study lines in one statement.
     *
     * @param  list<array{id: int, task: string|null, national_id: string, phone: string|null}>  $lines
     */
    public function updateLineTexts(array $lines): void;

    /**
     * Which of these letters hold studies, in one query; the others are a humanitarian case's.
     *
     * @param  list<int>  $letterIds
     * @return list<int>
     */
    public function lettersWithStudies(array $letterIds): array;

    /**
     * The current letter of each of these studies, in one query: its latest correspondence made at or after the
     * study's last disbursement (any letter while it has no disbursement date). A study with none is absent.
     * With `$lock` the read is a locking read, so it sees the latest committed rows whatever the transaction's
     * snapshot (the create path uses it after locking the studies).
     *
     * @param  list<int>  $studyIds
     * @return array<int, array{id: int, number: string}> study id => the letter's id and «number/year»
     */
    public function currentLetters(array $studyIds, bool $lock = false): array;

    /**
     * The same for humanitarian cases: the current letter of each, in one query (a case's disbursement date decides).
     * Reads the pivot table, so a caller checks `externalLettersAvailable()` first.
     *
     * @param  list<int>  $caseIds
     * @return array<int, array{id: int, number: string}> case id => the letter's id and «number/year»
     */
    public function currentExternalLetters(array $caseIds, bool $lock = false): array;

    /**
     * The letters one study appears in, with how many studies each holds: the check before a study's letter is deleted
     * with it (a letter shared with other studies is never deleted).
     *
     * @return list<array{id: int, number: string, date: string, studies: int}>
     */
    public function lettersOfStudy(int $studyId): array;

    /**
     * Every letter one study is in, newest first, each with the study's own row on it. With `$lock` the study's rows and
     * the letters are locked, never the rows of the other studies, so two edits in one letter wait for each other on the
     * letter and both see its latest total. The caller has locked the study first.
     *
     * @return list<StudyCorrespondence>
     */
    public function lettersWithLine(int $studyId, bool $lock = false): array;

    /**
     * Writes columns of one study's row on a letter.
     *
     * @param  array<string, string|null>  $values
     */
    public function updateStudyLine(int $lineId, array $values): void;

    /**
     * Writes columns of a letter and stamps its `updated_at`, also with no columns at all: the stamp says when the letter
     * last followed its study (App\Support\CurrentLetter).
     *
     * @param  array<string, string>  $values
     */
    public function updateLetter(int $letterId, array $values): void;

    /**
     * The letters any of these studies appear in, read in one statement: each with how many studies it holds in all
     * and which of the given studies are among them (the bulk delete deletes a letter only when all of its studies go).
     *
     * @param  list<int>  $studyIds
     * @return list<array{id: int, number: string, date: string, studies: int, study_ids: list<int>}>
     */
    public function lettersOfStudies(array $studyIds): array;

    /**
     * Locks letter rows in id order and returns the ids that still exist, so a letter deleted meanwhile is skipped.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    public function lockLetters(array $ids): array;

    /**
     * The numbers of the studies each letter holds besides the given ones, to name them when a letter is only partly selected.
     *
     * @param  list<int>  $letterIds
     * @param  list<int>  $exceptStudyIds
     * @return array<int, list<string>> numbers by letter id
     */
    public function otherStudyNumbers(array $letterIds, array $exceptStudyIds): array;

    /**
     * The letters one humanitarian case appears in, with how many cases each holds: the check before a case's letter
     * is deleted with it (a letter shared with other cases is never deleted). Reads the pivot table, so a caller
     * checks `externalLettersAvailable()` first.
     *
     * @return list<array{id: int, number: string, date: string, cases: int}>
     */
    public function lettersOfExternalCase(int $caseId): array;

    /**
     * Deletes letters; their pivot rows go with them (cascade). The outgoing number stays reserved: the sequence never goes back.
     *
     * @param  list<int>  $ids
     */
    public function deleteMany(array $ids): void;

    /** Whether `correspondence_external_cases` exists: until the migration runs, no humanitarian case can get a letter. */
    public function externalLettersAvailable(): bool;
}

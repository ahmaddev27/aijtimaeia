<?php

namespace App\Repositories\Contracts;

use App\Enums\CaseStudyStatus;
use App\Models\CaseStudy;
use App\Models\Person;
use Illuminate\Support\Collection;

interface CaseStudyRepository
{
    /**
     * The person's live studies created before the given one (smaller id), any status, the last $limit of them,
     * oldest first.
     *
     * @return Collection<int, CaseStudy>
     */
    public function previousForPerson(int $personId, int $beforeId, int $limit): Collection;

    /**
     * Every other live study of the person (any id, any status), the last $limit of them, oldest first. The
     * disbursement card uses it: a newer study that was already paid is as relevant as an older one.
     *
     * @return Collection<int, CaseStudy>
     */
    public function othersForPerson(int $personId, int $exceptId, int $limit): Collection;

    /**
     * The person's live studies with this status, newest first.
     *
     * @return Collection<int, CaseStudy>
     */
    public function ofPersonWithStatus(int $personId, CaseStudyStatus $status, int $limit): Collection;

    /** @param  array<string, mixed>  $attributes */
    public function insert(array $attributes): CaseStudy;

    /**
     * Saves many studies in chunks. Every row carries the same keys; `person_snapshot` is an array here.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    public function insertMany(array $rows): void;

    /**
     * The studies of one year whose outgoing numbers lie in a block, by the unique (number, year) key, with the
     * columns the created audit entry records.
     *
     * @return Collection<int, CaseStudy>
     */
    public function ofNumberBlock(int $year, int $first, int $last): Collection;

    /**
     * The live studies the requests of one governorate letter made, two keyed reads (the letter's requests, then
     * their studies by id). Each carries `request_id` beside the status, the approved amount and the proposed
     * amount, and nothing else: the page shows the governorate no more than that.
     *
     * @return Collection<int, CaseStudy>
     */
    public function outcomesOfLetter(int $letterId): Collection;

    /** The study with the names of the users who created, disbursed or rejected it; null when missing or deleted. */
    public function findForShow(int $id): ?CaseStudy;

    /**
     * The study a «صرف جديد» copies, with the columns it copies and the money of its disbursement; null when missing or deleted.
     * The locked one is for the transaction that creates the copy: the source cannot change under it.
     */
    public function findForRepeat(int $id): ?CaseStudy;

    public function lockForRepeat(int $id): ?CaseStudy;

    /**
     * How many live disbursed studies the person has. The locked read sees the last commit, not the transaction's old
     * snapshot, so a «صرف جديد» can tell that another disbursement landed after its dialog was opened.
     */
    public function countDisbursedOfPerson(int $personId, bool $lock = false): int;

    /** Whether the person has a live study, in any status: such a person cannot apply through the public link. */
    public function existsForPerson(int $personId): bool;

    /** The person who holds this normalized national id, a soft-deleted one included (the form must tell them apart). */
    public function personByNationalId(string $nationalId): ?Person;

    /** The person, a soft-deleted one included. */
    public function personById(int $id): ?Person;
}

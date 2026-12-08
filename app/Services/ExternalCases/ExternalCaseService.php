<?php

namespace App\Services\ExternalCases;

use App\Enums\AuditLogName;
use App\Enums\ExternalCaseStatus;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Services\Audit\AuditLogger;
use App\Services\OutgoingNumberService;
use App\Services\SettingsService;
use App\Support\BusinessTime;
use App\Support\DataVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates, edits and deletes an external-cases request. One transaction each, in this order for a create: the
 * person is upserted, the snapshot built, the outgoing number reserved as the last step before the insert (so the
 * row lock stays short), the request inserted and audited. The data-version bump waits for the commit.
 *
 * Edit and delete are allowed only while the request is pending the governorate, and that is checked here on the
 * locked row: the super admin skips the policy's status check, so the service is the last gate.
 */
class ExternalCaseService
{
    private const AUDITED = [
        'external_person_id', 'governorate_id', 'outgoing_number', 'outgoing_year', 'letter_date', 'family_size',
        'housing_type', 'rent_amount', 'rent_currency', 'amount', 'currency', 'status',
    ];

    /** Two simultaneous creates for one new id can deadlock on the person's unique index; the loser runs once more. */
    private const DEADLOCK_ATTEMPTS = 2;

    public function __construct(
        private readonly ExternalPersonUpsertService $people,
        private readonly ExternalPersonRepository $persons,
        private readonly ExternalCaseRepository $cases,
        private readonly OutgoingNumberService $numbers,
        private readonly ExternalPersonSnapshotBuilder $snapshots,
        private readonly SettingsService $settings,
        private readonly AuditLogger $audit,
    ) {}

    /** @throws ValidationException */
    public function create(NewExternalCase $input, User $user): ExternalCase
    {
        return DB::transaction(function () use ($input, $user): ExternalCase {
            $person = $this->people->upsert($input, $user);
            $moment = CarbonImmutable::now();
            $snapshot = $this->snapshots->build($person);
            $number = $this->numbers->next($moment, OutgoingNumberService::EXTERNAL_CASE_SEQUENCE);

            $case = $this->cases->create([
                ...$input->case,
                'external_person_id' => $person->getKey(),
                'governorate_id' => $person->governorate_id,
                'outgoing_number' => $number->number,
                'outgoing_year' => $number->year,
                'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
                'person_snapshot' => $snapshot,
                'signatory_name' => $this->settings->letter()->signatoryName,
                'status' => ExternalCaseStatus::PendingGovernorate->value,
                'created_by' => $user->getKey(),
            ]);

            $this->audit->created(AuditLogName::ExternalCase, $case, Arr::only($case->getAttributes(), self::AUDITED));
            DataVersion::bumpAfterCommit();

            return $case;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * @param  array<string, mixed>  $fields  the validated case fields (ExternalCaseFieldRules::caseRules)
     *
     * @throws ValidationException when the request is no longer pending the governorate
     * @throws ModelNotFoundException when it does not exist
     */
    public function update(int $id, array $fields, User $user): ExternalCase
    {
        return DB::transaction(function () use ($id, $fields, $user): ExternalCase {
            $case = $this->lockPending($id, 'not_pending_update');
            $attributes = [...array_fill_keys(array_keys(ExternalCaseFieldRules::caseRules()), null), ...$fields];
            $person = $this->persons->find($case->external_person_id);
            $attributes['person_snapshot'] = $person === null ? $case->person_snapshot : $this->snapshots->build($person);

            $case->fill($attributes);
            $new = array_diff_key($case->getDirty(), ['person_snapshot' => true]);
            $old = array_intersect_key($case->getRawOriginal(), $new);

            $this->cases->update($case, ['updated_by' => $user->getKey()]);

            if ($new !== []) {
                $this->audit->updated(AuditLogName::ExternalCase, $case, $old, $new);
            }
            DataVersion::bumpAfterCommit();

            return $case;
        });
    }

    /**
     * Soft-deletes a pending request; its outgoing number stays reserved.
     *
     * @throws ValidationException when the request is no longer pending the governorate
     * @throws ModelNotFoundException when it does not exist
     */
    public function delete(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $case = $this->lockPending($id, 'not_pending_delete');

            $this->cases->delete($case);
            $this->audit->deleted(AuditLogName::ExternalCase, $case);
            DataVersion::bumpAfterCommit();
        });
    }

    private function lockPending(int $id, string $errorKey): ExternalCase
    {
        $case = $this->cases->lockById($id) ?? throw (new ModelNotFoundException)->setModel(ExternalCase::class, [$id]);

        $case->status === ExternalCaseStatus::PendingGovernorate
            || throw ValidationException::withMessages(['status' => __('external_cases.errors.'.$errorKey)]);

        return $case;
    }
}

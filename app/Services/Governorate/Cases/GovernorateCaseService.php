<?php

namespace App\Services\Governorate\Cases;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MemberRequestSource;
use App\Models\MemberRequest;
use App\Models\User;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds one case by national id (#263). The person is read from the registry, inside the governorate of the account,
 * and the case is saved accepted with no ticket and no review step. The audit entry holds internal ids only.
 */
class GovernorateCaseService
{
    public function __construct(
        private readonly GovernorateCasePeople $people,
        private readonly GovernorateCaseAttributes $attributes,
        private readonly GovernorateCaseLock $lock,
        private readonly MemberRequestRepository $requests,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input  national_id, optional gender and marital_status, and the case fields
     *
     * @throws ValidationException the id is not addable, the person lacks a field the form did not give, or another add is running
     */
    public function add(User $account, array $input): MemberRequest
    {
        $governorateId = $account->portalGovernorateId();

        return $this->lock->run($governorateId, 'national_id', fn (): MemberRequest => DB::transaction(
            fn (): MemberRequest => $this->save($account, $governorateId, $input),
        ));
    }

    /** @param  array<string, mixed>  $input */
    private function save(User $account, int $governorateId, array $input): MemberRequest
    {
        $person = $this->people->addable($governorateId, (string) ($input['national_id'] ?? ''));
        $missing = $this->attributes->missing($person, $input);
        $missing === [] || throw ValidationException::withMessages(
            array_fill_keys($missing, (string) __('governorate_cases.errors.required_person_blank')),
        );

        $request = $this->requests->create($this->attributes->row($person, $input, $input, $governorateId, (int) $account->getKey(), MemberRequestSource::Manual));
        $this->audit->event(AuditLogName::Intake, AuditEvent::Created, $request, [
            'person_id' => $request->person_id, 'governorate_id' => $governorateId, 'source' => MemberRequestSource::Manual->value,
        ]);

        return $request;
    }
}

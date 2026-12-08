<?php

namespace App\Services\Intake;

use App\Enums\AuditLogName;
use App\Enums\IntakeTicketStatus;
use App\Models\IntakeTicket;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Support\NationalId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The check behind the public link (FR-INT-10): a ticket number and a national id. Every wrong input ends in the same
 * failed result. To keep the time alike, every call does the same reads (hash, ticket, person, request, switch) with
 * stand-in values where the input was unusable, and then waits out a minimum duration. The typed number and id are
 * never logged, cached or audited: a failed id is counted on the ticket row.
 */
class IntakeVerificationService
{
    /** Stand-ins that match nothing: a number of six zeros is drawn like any other, so the id one has no valid form. */
    private const NO_CODE = '000000';

    private const NO_NATIONAL_ID = '000000000';

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
        private readonly GovernorateIntakeRepository $governorates,
        private readonly TicketCodeCodec $codec,
        private readonly AuditLogger $audit,
    ) {}

    public function verify(string $code, string $nationalId): IntakeVerificationResult
    {
        $started = hrtime(true);
        $result = $this->check($code, $nationalId);
        $this->waitForFloor($started);

        return $result;
    }

    private function check(string $code, string $nationalId): IntakeVerificationResult
    {
        $ticket = $this->usableTicket($code);
        $governorateId = $ticket?->governorate_id ?? 0;
        $personId = $this->persons->activeIdInGovernorateByNationalId($this->normalized($nationalId), $governorateId);
        $taken = $this->requests->existsActiveForPerson($personId ?? 0);
        $open = $this->governorates->isOpen($governorateId);

        return match (true) {
            $ticket === null => IntakeVerificationResult::failed(),
            ! $open => IntakeVerificationResult::closed(),
            $personId === null || $taken => $this->rejectIdentity($ticket),
            default => IntakeVerificationResult::verified((int) $ticket->getKey(), $personId),
        };
    }

    /** The expiry is checked here: an expired ticket keeps its number until the daily release. */
    private function usableTicket(string $code): ?IntakeTicket
    {
        $ticket = $this->tickets->findActiveByHash($this->codec->hash($this->codec->isWellFormed($code) ? $code : self::NO_CODE));
        $usable = $ticket !== null && $ticket->status === IntakeTicketStatus::Active && $ticket->expires_at->greaterThan(CarbonImmutable::now());

        return $usable ? $ticket : null;
    }

    private function normalized(string $nationalId): string
    {
        return NationalId::inspect($nationalId)->normalized ?? self::NO_NATIONAL_ID;
    }

    /** Counts the failed id on the locked row; the last allowed attempt revokes the ticket and frees its number. */
    private function rejectIdentity(IntakeTicket $ticket): IntakeVerificationResult
    {
        DB::transaction(function () use ($ticket): void {
            $locked = $this->tickets->lockById((int) $ticket->getKey());
            if ($locked->status !== IntakeTicketStatus::Active) {
                return;
            }

            $locked->failed_attempts++;
            $revoke = $locked->failed_attempts >= (int) config('intake.max_failed_attempts');
            $revoke && $locked->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null, 'revoked_at' => CarbonImmutable::now()]);
            $this->tickets->save($locked);
            $revoke && $this->audit->statusChanged(AuditLogName::Intake, $locked, IntakeTicketStatus::Active->value, IntakeTicketStatus::Revoked->value);
        });

        return IntakeVerificationResult::failed();
    }

    private function waitForFloor(int $startedNs): void
    {
        $remainingMs = (int) config('intake.verify_min_ms') - (hrtime(true) - $startedNs) / 1_000_000;

        if ($remainingMs > 0) {
            usleep((int) ($remainingMs * 1000));
        }
    }
}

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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The check behind the public link (FR-INT-10): a ticket number and a national id. Every wrong input ends in the same
 * failed result, and every call does the same work, with no waiting: the hash, the ticket, the person by the unique
 * national id index, the request and the switch are read with stand-in values where the input was unusable, and a
 * miss also takes a locked read like a counted failure does. The typed number and id are never logged, cached or
 * audited: a failed id is counted on the ticket row and, as an HMAC, in the limiter of that id.
 */
class IntakeVerificationService
{
    /** A national id that matches nobody: the stand-in of an id of the wrong shape. */
    private const NO_NATIONAL_ID = '000000000';

    private const HOUR_SECONDS = 3600;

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
        $normalized = $this->normalized($nationalId);
        $brake = 'intake-failed-id:'.$this->codec->hashIdentity($normalized);
        $braked = RateLimiter::tooManyAttempts($brake, (int) config('intake.limits.failed_per_id_hour'));

        $result = $this->check($code, $normalized, $braked);
        $result->isVerified() || $this->countFailure($brake);

        return $result;
    }

    /** An id that failed too often in the hour fails here whatever it is paired with; the reads still all happen. */
    private function check(string $code, string $normalized, bool $braked): IntakeVerificationResult
    {
        $ticket = $this->usableTicket($code);
        $governorateId = $ticket->governorate_id ?? 0;
        $personId = $this->persons->activeIdInGovernorateByNationalId($normalized, $governorateId);
        $taken = $this->requests->existsActiveForPerson($personId ?? 0);
        $open = $this->governorates->isOpen($governorateId);

        return match (true) {
            $ticket === null || $braked => $this->miss(),
            $personId === null || $taken => $this->rejectIdentity($ticket),
            ! $open => IntakeVerificationResult::closed(),
            default => IntakeVerificationResult::verified((int) $ticket->getKey(), $personId),
        };
    }

    private function miss(): IntakeVerificationResult
    {
        DB::transaction(fn () => $this->tickets->lockNothing());

        return IntakeVerificationResult::failed();
    }

    /** Counts the failure per id and for the whole link; the site count only warns, with no id and no number in it. */
    private function countFailure(string $brake): void
    {
        RateLimiter::hit($brake, self::HOUR_SECONDS);
        $site = RateLimiter::hit('intake-failed-site', self::HOUR_SECONDS);
        $alert = (int) config('intake.limits.failed_alert_per_hour');

        $alert > 0 && $site % $alert === 0 && Log::warning('intake.verify.failures_high', ['failures_this_hour' => $site]);
    }

    /** The expiry is checked here: an expired ticket keeps its number until the daily release. */
    private function usableTicket(string $code): ?IntakeTicket
    {
        $ticket = $this->tickets->findActiveByHash($this->codec->hash($this->codec->isWellFormed($code) ? $code : $this->codec->standIn()));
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
}

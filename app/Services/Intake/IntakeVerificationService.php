<?php

namespace App\Services\Intake;

use App\Enums\AuditLogName;
use App\Enums\IntakeTicketStatus;
use App\Models\IntakeTicket;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Services\Audit\AuditLogger;
use App\Support\NationalId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The check behind the public link (FR-INT-10): a ticket number and a national id. The first id that verifies binds the
 * ticket (`verified_person_id`); any other id on it is a wrong id. Every wrong input ends in the same failed result,
 * with no waiting. The reads are the same on every path: the hash, the ticket, the person by the unique national id
 * index, the request, the case study and the switch are read with stand-in values where the input was unusable, and
 * every outcome ends in one locked ticket read. The writes differ by outcome (a first success binds, a failure counts, a miss writes
 * nothing). The typed number and id are never logged, cached or audited: a failed id is counted on the ticket row and,
 * as an HMAC, in the limiter of that id (only when the ticket exists) and by source address in the limiter of the source.
 */
class IntakeVerificationService
{
    /** A national id that matches nobody: the stand-in of an id of the wrong shape. */
    private const NO_NATIONAL_ID = '000000000';

    private const HOUR_SECONDS = 3600;

    private const SOURCE_BRAKE = 'intake-failed-source:';

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly PersonRepository $persons,
        private readonly MemberRequestRepository $requests,
        private readonly CaseStudyRepository $studies,
        private readonly GovernorateIntakeRepository $governorates,
        private readonly TicketCodeCodec $codec,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  string  $source  the key of the client address (`ClientSource::key()`): the failure brake per source
     */
    public function verify(string $code, string $nationalId, string $source): IntakeVerificationResult
    {
        $normalized = $this->normalized($nationalId);
        $idBrake = 'intake-failed-id:'.$this->codec->hashIdentity($normalized);
        $sourceBrake = self::SOURCE_BRAKE.$source;
        $idBraked = RateLimiter::tooManyAttempts($idBrake, (int) config('intake.limits.failed_per_id_hour'));
        $sourceBraked = RateLimiter::tooManyAttempts($sourceBrake, (int) config('intake.limits.failed_per_source_hour'));
        $ticket = $this->usableTicket($code);

        $result = $this->check($ticket, $normalized, $idBraked || $sourceBraked);
        $result->isVerified() || $this->countFailure($ticket === null ? null : $idBrake, $sourceBrake);

        return $result;
    }

    /** An id or a source that failed too often in the hour fails here whatever it is paired with; the reads still all happen. */
    private function check(?IntakeTicket $ticket, string $normalized, bool $braked): IntakeVerificationResult
    {
        $governorateId = $ticket->governorate_id ?? 0;
        $personId = $this->persons->activeIdInGovernorateByNationalId($normalized, $governorateId);
        $requested = $this->requests->existsForPerson($personId ?? 0);
        $studied = $this->studies->existsForPerson($personId ?? 0);
        $open = $this->governorates->isOpen($governorateId);

        // The binding comes from the ticket row already read: no extra read on any path.
        $bound = $ticket?->verified_person_id;

        return match (true) {
            $ticket === null || $braked => $this->miss(),
            $personId === null || $requested || $studied || ($bound !== null && $bound !== $personId) => $this->rejectIdentity($ticket),
            ! $open => IntakeVerificationResult::closed(),
            default => $this->bind($ticket, $personId),
        };
    }

    /**
     * The first id that verifies owns the ticket. The row is read again under its lock and the binding judged again,
     * so two different ids racing on one ticket cannot both bind: the loser counts as a wrong id.
     */
    private function bind(IntakeTicket $ticket, int $personId): IntakeVerificationResult
    {
        return DB::transaction(function () use ($ticket, $personId): IntakeVerificationResult {
            $locked = $this->tickets->lockById((int) $ticket->getKey());
            $foreign = $locked->verified_person_id !== null && $locked->verified_person_id !== $personId;

            if ($locked->status !== IntakeTicketStatus::Active || $foreign) {
                $this->countAttempt($locked);

                return IntakeVerificationResult::failed();
            }

            if ($locked->verified_person_id === null) {
                $locked->forceFill(['verified_person_id' => $personId]);
                $this->tickets->save($locked);
            }

            return IntakeVerificationResult::verified((int) $locked->getKey(), $personId);
        });
    }

    private function miss(): IntakeVerificationResult
    {
        DB::transaction(fn () => $this->tickets->lockNothing());

        return IntakeVerificationResult::failed();
    }

    /**
     * Counts the failure per source, per id and for the whole link; the site count only warns, with no id and no number
     * in it. The id is counted only when the ticket exists: an unknown number must not let a stranger lock a member out.
     */
    private function countFailure(?string $idBrake, string $sourceBrake): void
    {
        $idBrake === null || RateLimiter::hit($idBrake, self::HOUR_SECONDS);
        RateLimiter::hit($sourceBrake, self::HOUR_SECONDS);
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
        DB::transaction(fn () => $this->countAttempt($this->tickets->lockById((int) $ticket->getKey())));

        return IntakeVerificationResult::failed();
    }

    /** Runs inside a transaction, on the locked row: counts one wrong id; a ticket no longer active is left alone. */
    private function countAttempt(IntakeTicket $locked): void
    {
        if ($locked->status !== IntakeTicketStatus::Active) {
            return;
        }

        $locked->failed_attempts++;
        $locked->last_failed_at = Carbon::now();
        $revoke = $locked->failed_attempts >= (int) config('intake.max_failed_attempts');
        $revoke && $locked->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null, 'revoked_at' => CarbonImmutable::now()]);
        $this->tickets->save($locked);
        $revoke && $this->audit->statusChanged(AuditLogName::Intake, $locked, IntakeTicketStatus::Active->value, IntakeTicketStatus::Revoked->value);
    }
}

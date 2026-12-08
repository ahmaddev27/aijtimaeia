<?php

namespace App\Services\Intake;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\IntakeTicketDisplayStatus;
use App\Enums\IntakeTicketStatus;
use App\Models\IntakeTicket;
use App\Models\User;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\IntakeQuotaRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Services\Audit\AuditLogger;
use App\Support\IntakePeriod;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Tickets (FR-INT-03 to FR-INT-07). The plain number leaves this class only through generate() and reveal(), to the
 * administrator who asked, and is never written to a log, a cache or an audit entry: those keep the ticket id.
 */
class IntakeTicketService
{
    /** Rounds of drawing numbers before giving up: the number space is shared by every ticket that is still active. */
    private const MAX_DRAW_ROUNDS = 20;

    /** Whole-transaction retries when another request took a number between the check and the insert. */
    private const MAX_INSERT_ATTEMPTS = 3;

    /** Tickets whose number is freed per transaction by the daily clean-up. */
    public const RELEASE_CHUNK = 1000;

    public function __construct(
        private readonly IntakeTicketRepository $tickets,
        private readonly IntakeQuotaRepository $quotas,
        private readonly GovernorateIntakeRepository $governorates,
        private readonly TicketCodeCodec $codec,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Makes `$count` tickets within the month's remaining quota, in one transaction.
     *
     * @return list<string> the new numbers, shown once to the administrator
     *
     * @throws ValidationException
     * @throws AuthorizationException a governorate the actor does not reach
     */
    public function generate(User $actor, int $governorateId, CarbonImmutable $period, int $count): array
    {
        IntakeAccess::authorize($actor, $governorateId);
        IntakePeriod::isPlannable($period) || throw ValidationException::withMessages(['period' => __('intake.errors.period_not_plannable')]);

        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn (): array => $this->generateOnce($actor, $governorateId, $period, $count));
            } catch (UniqueConstraintViolationException $collision) {
                $attempt < self::MAX_INSERT_ATTEMPTS || throw $collision;
            }
        }
    }

    /**
     * The overview of one month: every active governorate the actor reaches with its quota and the counts of its tickets.
     *
     * @return list<array<string, int|string|bool>>
     */
    public function overview(User $actor, CarbonImmutable $period): array
    {
        $date = IntakePeriod::toDate($period);
        $quotas = $this->quotas->forPeriod($date);
        $stats = $this->tickets->statsFor($date, CarbonImmutable::now());
        $none = ['generated' => 0, 'used' => 0, 'active' => 0, 'expired' => 0, 'revoked' => 0];

        return array_map(function (array $governorate) use ($quotas, $stats, $none): array {
            $row = ($stats[$governorate['id']] ?? $none) + ['quota' => $quotas[$governorate['id']] ?? 0];

            return $governorate + $row + ['remaining' => max(0, $row['quota'] - $row['generated'])];
        }, $this->reachable($actor));
    }

    /**
     * @return LengthAwarePaginator<int, IntakeTicket>
     *
     * @throws AuthorizationException a governorate the actor does not reach
     */
    public function list(User $actor, IntakeTicketFilters $filters): LengthAwarePaginator
    {
        $filters->governorateId === null || IntakeAccess::authorize($actor, $filters->governorateId);

        $hash = $filters->code !== null && $this->codec->isWellFormed($filters->code) ? $this->codec->hash($filters->code) : null;

        return $this->tickets->paginate($filters, CarbonImmutable::now(), $hash);
    }

    /** The admin lookup by number, whatever became of the ticket; null for anything that is not a whole number of the configured length. */
    public function findByCode(string $code): ?IntakeTicket
    {
        return $this->codec->isWellFormed($code) ? $this->tickets->findByHash($this->codec->hash($code)) : null;
    }

    /** The lookup of the public link: only a ticket that still holds its number is found. */
    public function findActiveByCode(string $code): ?IntakeTicket
    {
        return $this->codec->isWellFormed($code) ? $this->tickets->findActiveByHash($this->codec->hash($code)) : null;
    }

    /** The daily clean-up: an expired ticket keeps its record but gives its number back to the pool. */
    public function releaseExpiredCodes(): int
    {
        return $this->tickets->releaseExpiredCodes(CarbonImmutable::now(), self::RELEASE_CHUNK);
    }

    /**
     * Decrypts the number of an active, unexpired ticket. The audit entry is written first and holds the ticket id only.
     *
     * @throws ValidationException a used, revoked or expired ticket: its number is no longer shown
     */
    public function reveal(User $actor, int $ticketId): string
    {
        return DB::transaction(function () use ($actor, $ticketId): string {
            $ticket = $this->lockedFor($actor, $ticketId);
            $this->isLive($ticket) || throw ValidationException::withMessages(['ticket' => __('intake.errors.not_revealable')]);

            $this->audit->event(AuditLogName::Intake, AuditEvent::Viewed, $ticket, ['ticket_id' => $ticket->id]);

            return $this->codec->decrypt($ticket->code_encrypted);
        });
    }

    /** @throws ValidationException a ticket that is already used or revoked */
    public function revoke(User $actor, int $ticketId): void
    {
        DB::transaction(function () use ($actor, $ticketId): void {
            $ticket = $this->lockedFor($actor, $ticketId);
            $ticket->status === IntakeTicketStatus::Active || throw ValidationException::withMessages(['ticket' => __('intake.errors.not_revocable')]);

            $ticket->forceFill(['status' => IntakeTicketStatus::Revoked, 'active_code_hmac' => null, 'revoked_at' => CarbonImmutable::now(), 'revoked_by' => $actor->getKey()]);
            $this->tickets->save($ticket);
            $this->audit->statusChanged(AuditLogName::Intake, $ticket, IntakeTicketStatus::Active->value, IntakeTicketStatus::Revoked->value);
        });
    }

    /** @return int how many tickets were revoked */
    public function revokeAll(User $actor, int $governorateId, CarbonImmutable $period): int
    {
        IntakeAccess::authorize($actor, $governorateId);

        return DB::transaction(function () use ($actor, $governorateId, $period): int {
            $date = IntakePeriod::toDate($period);
            // The quota row is the lock that makes this wait for a generation of the same month. No row: no ticket
            // can exist for the month, so there is nothing to revoke and nothing to audit.
            $quota = $this->quotas->lockFor($governorateId, $date);
            if ($quota === null) {
                return 0;
            }

            $count = $this->tickets->revokeActive($governorateId, $date, (int) $actor->getKey(), CarbonImmutable::now());
            $this->audit->event(AuditLogName::Intake, AuditEvent::StatusChanged, $quota, [
                'governorate_id' => $governorateId, 'period' => $date, 'count' => $count,
            ]);

            return $count;
        });
    }

    /** The audit entry names the field only: a note may say who the ticket was given to. */
    public function updateNote(User $actor, int $ticketId, ?string $note): void
    {
        DB::transaction(function () use ($actor, $ticketId, $note): void {
            $ticket = $this->lockedFor($actor, $ticketId);
            $note = $note === null || trim($note) === '' ? null : trim($note);

            if ($ticket->note === $note) {
                return;
            }

            $ticket->forceFill(['note' => $note]);
            $this->tickets->save($ticket);
            $this->audit->event(AuditLogName::Intake, AuditEvent::Updated, $ticket, ['fields' => ['note']]);
        });
    }

    /**
     * @throws AuthorizationException a ticket of a governorate the actor does not reach, judged on the locked row,
     *                                and a ticket that does not exist: both answer 403, so ids cannot be probed
     */
    private function lockedFor(User $actor, int $ticketId): IntakeTicket
    {
        try {
            $ticket = $this->tickets->lockById($ticketId);
        } catch (ModelNotFoundException) {
            throw new AuthorizationException;
        }

        IntakeAccess::authorize($actor, $ticket->governorate_id);

        return $ticket;
    }

    /** @return list<array{id: int, name: string, intake_open: bool}> */
    private function reachable(User $actor): array
    {
        return array_values(array_filter(
            $this->governorates->active(),
            fn (array $governorate): bool => IntakeAccess::permits($actor, $governorate['id']),
        ));
    }

    /** @return list<string> */
    private function generateOnce(User $actor, int $governorateId, CarbonImmutable $period, int $count): array
    {
        $date = IntakePeriod::toDate($period);
        $quota = $this->quotas->lockFor($governorateId, $date);
        $remaining = max(0, ($quota->quota ?? 0) - $this->tickets->countGenerated($governorateId, $date));

        $count <= $remaining || throw ValidationException::withMessages(['count' => __('intake.errors.over_quota', ['remaining' => $remaining])]);

        $codes = $this->drawCodes($count);
        $this->tickets->insertMany($this->rows($codes, $governorateId, $date, (int) $actor->getKey()));
        $this->audit->event(AuditLogName::Intake, AuditEvent::Created, $quota, ['governorate_id' => $governorateId, 'period' => $date, 'count' => $count]);

        return array_values($codes);
    }

    /** @return array<string, string> number by its hash, none of them taken yet */
    private function drawCodes(int $count): array
    {
        $codes = [];

        for ($round = 0; count($codes) < $count; $round++) {
            $round < self::MAX_DRAW_ROUNDS || throw new RuntimeException('Could not draw enough free ticket numbers.');

            $batch = [];
            while (count($codes) + count($batch) < $count) {
                $code = $this->codec->generate();
                $batch[$this->codec->hash($code)] = $code;
            }

            $codes += array_diff_key($batch, array_flip($this->tickets->takenActiveHashes(array_keys($batch))));
        }

        return $codes;
    }

    /**
     * @param  array<string, string>  $codes
     * @return list<array<string, mixed>>
     */
    private function rows(array $codes, int $governorateId, string $date, int $createdBy): array
    {
        $now = CarbonImmutable::now();
        $expiresAt = $now->addDays((int) config('intake.ticket_days'));
        $rows = [];

        foreach ($codes as $hash => $code) {
            $rows[] = [
                'governorate_id' => $governorateId, 'period' => $date, 'code_hmac' => $hash, 'active_code_hmac' => $hash,
                'code_encrypted' => $this->codec->encrypt($code), 'expires_at' => $expiresAt,
                'status' => IntakeTicketStatus::Active->value, 'created_by' => $createdBy,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        return $rows;
    }

    private function isLive(IntakeTicket $ticket): bool
    {
        return IntakeTicketDisplayStatus::of($ticket->status, $ticket->expires_at, CarbonImmutable::now()) === IntakeTicketDisplayStatus::Active;
    }
}

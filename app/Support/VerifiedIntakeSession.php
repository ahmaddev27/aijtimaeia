<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;

/**
 * The short-lived proof that a member passed the check of the public link: the ticket id and the person id, never the
 * typed number or id. It expires on its own, and the submit judges the ticket again on the locked row.
 */
final class VerifiedIntakeSession
{
    private const KEY = 'intake.verified';

    private const DONE_KEY = 'intake.done';

    public function __construct(private readonly Session $session) {}

    public function remember(int $ticketId, int $personId): void
    {
        $this->session->regenerate();
        $this->session->put(self::KEY, [
            'ticket_id' => $ticketId,
            'person_id' => $personId,
            'expires_at' => now()->addMinutes((int) config('intake.verified_minutes'))->getTimestamp(),
        ]);
    }

    /** @return array{ticket_id: int, person_id: int}|null */
    public function current(): ?array
    {
        $state = $this->session->get(self::KEY);

        if (! is_array($state) || ($state['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->forget();

            return null;
        }

        return ['ticket_id' => (int) $state['ticket_id'], 'person_id' => (int) $state['person_id']];
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }

    public function markDone(): void
    {
        $this->forget();
        $this->session->put(self::DONE_KEY, true);
    }

    /** The thank-you page opens only right after a save; the start page clears the mark. */
    public function isDone(): bool
    {
        return (bool) $this->session->get(self::DONE_KEY, false);
    }

    public function clearDone(): void
    {
        $this->session->forget(self::DONE_KEY);
    }
}

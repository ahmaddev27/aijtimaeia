<?php

namespace App\Support;

use Illuminate\Contracts\Session\Session;

/**
 * The short-lived proof that a visitor typed the national id of a stored martyr whose link is open: the record id only,
 * never the typed id. The submit judges the record again on the locked row.
 */
final class VerifiedMartyrSession
{
    private const KEY = 'martyr.verified';

    private const DONE_KEY = 'martyr.done';

    public function __construct(private readonly Session $session) {}

    public function remember(int $martyrId): void
    {
        $this->session->regenerate();
        $this->session->put(self::KEY, [
            'martyr_id' => $martyrId,
            'expires_at' => now()->addMinutes((int) config('intake.martyr_verified_minutes'))->getTimestamp(),
        ]);
    }

    public function current(): ?int
    {
        $state = $this->session->get(self::KEY);

        if (! is_array($state) || ($state['expires_at'] ?? 0) < now()->getTimestamp()) {
            $this->forget();

            return null;
        }

        return (int) $state['martyr_id'];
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

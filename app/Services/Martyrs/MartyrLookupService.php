<?php

namespace App\Services\Martyrs;

use App\Enums\MartyrLinkStatus;
use App\Repositories\Contracts\MartyrRepository;
use App\Support\NationalId;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The check behind the public martyr link: the national id of the martyr alone (owner decision). An unknown id says only
 * "not found"; a record that already used its one update says only that, whatever was decided about it. Unknown ids are
 * counted per source, hashed, and the typed id is never logged, cached or audited.
 */
class MartyrLookupService
{
    private const HOUR_SECONDS = 3600;

    public function __construct(
        private readonly MartyrRepository $martyrs,
        private readonly MartyrPrefillBuilder $prefill,
    ) {}

    /** @param  string  $source  the key of the client address (`ClientSource::key()`) */
    public function verify(string $nationalId, string $source): MartyrLookupResult
    {
        $brake = 'martyr-failed-source:'.hash_hmac('sha256', $source, (string) config('app.key'));

        if (RateLimiter::tooManyAttempts($brake, (int) config('intake.limits.martyr_failed_per_source_hour'))) {
            return MartyrLookupResult::refused((string) __('martyrs_public.errors.throttled'));
        }

        $normalized = NationalId::inspect($nationalId)->normalized;
        $martyr = $normalized === null ? null : $this->martyrs->findByNationalId($normalized);

        if ($martyr === null) {
            RateLimiter::hit($brake, self::HOUR_SECONDS);

            return MartyrLookupResult::refused((string) __('martyrs_public.errors.not_found'));
        }

        return $martyr->link_status === MartyrLinkStatus::Open
            ? MartyrLookupResult::open((int) $martyr->getKey())
            : MartyrLookupResult::refused((string) __('martyrs_public.errors.already_sent'));
    }

    /**
     * The stored data for the form of a verified visitor, only while the link is still open.
     *
     * @return array{national_id: string, prefill: array<string, mixed>}|null
     */
    public function openForm(int $martyrId): ?array
    {
        $martyr = $this->martyrs->findWithDetails($martyrId);

        if ($martyr === null || $martyr->link_status !== MartyrLinkStatus::Open) {
            return null;
        }

        return ['national_id' => (string) $martyr->national_id, 'prefill' => $this->prefill->values($martyr)];
    }
}

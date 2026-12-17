<?php

namespace App\Services\Correspondences;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use App\Models\Correspondence;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Lookups\LookupMapCache;
use App\Services\OutgoingNumberService;
use App\Services\SettingsService;
use App\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * The part of making a correspondence that does not depend on what it lists: the next outgoing number, the date, and
 * the recipient and signatory as they are now, written as the `correspondences` row. The study letters and the
 * humanitarian-case letters share it, so both take their number from one series and freeze the same parties.
 *
 * It must run inside the caller's transaction and last, after the caller's own checks, so the number's row lock is
 * short and a refused letter hands its number back.
 */
class LetterIssueService
{
    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly OutgoingNumberService $numbers,
        private readonly SettingsService $settings,
        private readonly LookupMapCache $lookups,
    ) {}

    /** The letter is addressed to someone: an empty or still-default recipient would print a placeholder. */
    public function isRecipientSet(): bool
    {
        return $this->settings->letter()->recipientIsSet();
    }

    public function issue(CorrespondenceKind $kind, ?int $governorateId, Currency $currency, string $total, int $count, ?string $reason, User $user): Correspondence
    {
        $moment = CarbonImmutable::now();
        $number = $this->numbers->next($moment);

        return $this->letters->create([
            'kind' => $kind->value,
            'outgoing_number' => $number->number,
            'outgoing_year' => $number->year,
            'letter_date' => BusinessTime::fromUtc($moment)->toDateString(),
            'governorate_id' => $governorateId,
            'governorate_name' => $governorateId === null ? null : ($this->lookups->governorates()[$governorateId] ?? null),
            'currency' => $currency->value,
            'total_amount' => $total,
            'studies_count' => $count,
            'reason' => $reason,
            ...$this->parties(),
            'created_by' => $user->getKey(),
        ]);
    }

    /**
     * The recipient and the signatory as they are at this moment.
     *
     * @return array<string, string>
     */
    private function parties(): array
    {
        $letter = $this->settings->letter();

        return [
            'recipient_name' => $letter->recipientName,
            'recipient_title' => $letter->recipientTitle,
            'signatory_name' => $letter->signatoryName,
            'signatory_title' => (string) config('letter.signatory_title'),
        ];
    }
}

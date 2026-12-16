<?php

namespace App\Services\Correspondences;

use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Enums\Permission;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Services\Budgets\BudgetCardService;
use App\Services\Lookups\LookupMapCache;

/**
 * What the «إرسال مراسلة» button of the study page needs (#280): what it does for this study's status, why it is
 * disabled, its current letter, and, for a pending study, the data of the disbursement dialog.
 * It only decides what is shown; the routes and the services check everything again.
 */
class StudyCorrespondenceService
{
    public const MODE_CREATE = 'create';

    public const MODE_DISBURSE = 'disburse';

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly BudgetCardService $budgets,
        private readonly LookupMapCache $lookups,
        private readonly CorrespondenceService $correspondences,
    ) {}

    /**
     * @param  array<string, mixed>  $study  the study page's payload
     * @param  bool  $open  the page was asked (`?send=1`) to start with the disbursement dialog open
     * @return array<string, mixed>|null null when the user may not make letters, or the study is rejected (no button)
     */
    public function build(array $study, User $viewer, bool $open = false): ?array
    {
        $mode = $this->mode($study, $viewer);

        if ($mode === null) {
            return null;
        }

        $canDisburse = $viewer->can(Permission::DisbursementsApprove->value);

        return [
            'mode' => $mode,
            'disabled_reason' => $mode === self::MODE_DISBURSE && ! $canDisburse ? __('correspondences.needs_approval') : null,
            'recipient_set' => $this->correspondences->isRecipientSet(),
            'letter' => $mode === self::MODE_CREATE ? $this->currentLetter((int) $study['id']) : null,
            // Printing the letter needs `correspondences.view`; a creator without it sees the button off, with a reason.
            'letter_viewable' => $viewer->can(Permission::CorrespondencesView->value),
            'disbursement' => $mode === self::MODE_DISBURSE && $canDisburse ? $this->disbursement($study) : null,
            // Only a flag to open a dialog: it is true just when the button itself would be enabled.
            'open' => $open && $mode === self::MODE_DISBURSE && $canDisburse && $this->correspondences->isRecipientSet(),
        ];
    }

    /** @return array{id: int, number: string}|null */
    private function currentLetter(int $studyId): ?array
    {
        return $this->letters->currentLetters([$studyId])[$studyId] ?? null;
    }

    /** What a study of this status can do about a letter: the one rule the study page and the list share. */
    public static function modeOf(?string $status): ?string
    {
        return match ($status) {
            CaseStudyStatus::Disbursed->value => self::MODE_CREATE,
            CaseStudyStatus::Pending->value => self::MODE_DISBURSE,
            default => null,
        };
    }

    /** @param  array<string, mixed>  $study */
    private function mode(array $study, User $viewer): ?string
    {
        if (! $viewer->can(Permission::CorrespondencesCreate->value)) {
            return null;
        }

        return self::modeOf($study['status'] ?? null);
    }

    /**
     * The disbursement dialog's data: the currencies, the «البند» options and the budget left, as the approval screen shows them.
     *
     * @param  array<string, mixed>  $study
     * @return array<string, mixed>
     */
    private function disbursement(array $study): array
    {
        $governorateId = isset($study['governorate_id']) ? (int) $study['governorate_id'] : null;
        $currency = Currency::tryFrom((string) ($study['currency'] ?? ''));

        return [
            'currencies' => array_map(fn (Currency $case): array => ['value' => $case->value, 'label' => $case->label()], Currency::cases()),
            'governorate' => $governorateId === null ? null : ($this->lookups->governorates()[$governorateId] ?? null),
            'budget' => $this->budgets->forCard($governorateId, isset($study['amount']) ? (string) $study['amount'] : null, $currency),
        ];
    }
}

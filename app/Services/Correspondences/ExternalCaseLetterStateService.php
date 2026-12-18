<?php

namespace App\Services\Correspondences;

use App\Enums\ExternalCaseStatus;
use App\Enums\Gender;
use App\Enums\Permission;
use App\Models\ExternalCase;
use App\Models\User;
use App\Repositories\Contracts\CorrespondenceRepository;

/**
 * What the «إرسال مراسلة» icon and button of a humanitarian case need: what the case's status lets them do, why they
 * are off, and the case's current letter. It only decides what is shown; the route and the services check
 * everything again. Until the pivot table exists no case can get a letter, so every icon is off with that reason and
 * the table is never read.
 */
class ExternalCaseLetterStateService
{
    public const MODE_CREATE = 'create';

    public const MODE_DISBURSE = 'disburse';

    public function __construct(
        private readonly CorrespondenceRepository $letters,
        private readonly LetterIssueService $issuer,
    ) {}

    /** @param  array<string, mixed>  $snapshot */
    public static function hasGender(array $snapshot): bool
    {
        return Gender::tryFrom((string) ($snapshot['gender'] ?? '')) !== null;
    }

    /** What a case of this status can do about a letter: «تم الصرف» makes it, «بالكشف» is disbursed first, the rest wait. */
    public static function modeOf(ExternalCaseStatus|string|null $status): ?string
    {
        $value = $status instanceof ExternalCaseStatus ? $status->value : $status;

        return match ($value) {
            ExternalCaseStatus::Disbursed->value => self::MODE_CREATE,
            ExternalCaseStatus::InBatch->value => self::MODE_DISBURSE,
            default => null,
        };
    }

    /**
     * Each list row with its current letter and what its icon does (one query for the page).
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function annotate(array $rows): array
    {
        $available = $this->letters->externalLettersAvailable();
        $current = $available ? $this->currentOf($rows) : [];

        return array_map(fn (array $row): array => $row + [
            'correspondence' => $current[(int) $row['id']] ?? null,
            'send_mode' => $available ? self::modeOf($row['status']['value']) : null,
            'send_blocked' => $this->rowBlocked($row, $current, $available),
        ], $rows);
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<int, array{id: int, number: string}>  $current
     */
    private function rowBlocked(array $row, array $current, bool $available): ?string
    {
        $needsGender = $available && self::modeOf($row['status']['value']) === self::MODE_CREATE
            && ! isset($current[(int) $row['id']]) && ! ($row['gender_known'] ?? true);

        return $needsGender ? __('correspondences.external_gender_missing') : null;
    }

    /**
     * The words of a disabled icon, so the list never keeps its own copy of the rules' texts.
     *
     * @return array<string, string>
     */
    public function notes(): array
    {
        return [
            'needs_approval' => __('correspondences.needs_approval_case'),
            'letter_not_viewable' => __('correspondences.letter_not_viewable_case'),
            'not_eligible' => $this->letters->externalLettersAvailable()
                ? __('correspondences.external_after_disbursement')
                : __('correspondences.external_not_ready'),
            'not_pending_update' => __('external_cases.errors.in_batch_update'),
            'not_pending_delete' => __('external_cases.errors.in_batch_delete'),
        ];
    }

    /**
     * The button of the case page, or null for someone who may not make letters.
     *
     * @return array{mode: string|null, disabled_reason: string|null, recipient_set: bool, letter: array{id: int, number: string}|null, letter_viewable: bool}|null
     */
    public function build(ExternalCase $case, User $viewer): ?array
    {
        if (! $viewer->can(Permission::CorrespondencesCreate->value)) {
            return null;
        }

        $available = $this->letters->externalLettersAvailable();
        $mode = $available ? self::modeOf($case->status) : null;
        $letter = $mode === self::MODE_CREATE ? $this->letters->currentExternalLetters([(int) $case->getKey()])[(int) $case->getKey()] ?? null : null;

        return [
            'mode' => $mode,
            'disabled_reason' => $this->reasonOff($case, $viewer, $available, $mode, $letter),
            'recipient_set' => $this->issuer->isRecipientSet(),
            'letter' => $letter,
            'letter_viewable' => $viewer->can(Permission::CorrespondencesView->value),
        ];
    }

    /** @param  array{id: int, number: string}|null  $letter */
    private function reasonOff(ExternalCase $case, User $viewer, bool $available, ?string $mode, ?array $letter): ?string
    {
        return match (true) {
            ! $available => __('correspondences.external_not_ready'),
            $mode === null => __('correspondences.external_after_disbursement'),
            $mode === self::MODE_DISBURSE && ! $viewer->can('disburse', $case) => __('correspondences.needs_approval_case'),
            $mode === self::MODE_CREATE && $letter === null && ! self::hasGender((array) $case->person_snapshot) => __('correspondences.external_gender_missing'),
            default => null,
        };
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<int, array{id: int, number: string}>
     */
    private function currentOf(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            self::modeOf($row['status']['value']) === self::MODE_CREATE && $ids[] = (int) $row['id'];
        }

        return $this->letters->currentExternalLetters($ids);
    }
}

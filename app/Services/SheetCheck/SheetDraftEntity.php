<?php

namespace App\Services\SheetCheck;

use App\Enums\SheetCheckNote;
use App\Enums\SheetCheckReason;
use App\Enums\SheetCheckStatus;
use App\Enums\SheetNameRelation;

/** The answer for one row while it is being decided. */
final class SheetDraftEntity
{
    /** Notes that stay true whoever the row turns out to be. */
    private const ROW_NOTES = [SheetCheckNote::IdUnknown, SheetCheckNote::IdInvalid, SheetCheckNote::IdPadded];

    public SheetCheckStatus $status = SheetCheckStatus::Review;

    public ?SheetCheckReason $reason = null;

    public ?SheetEntity $person = null;

    public ?string $matchedBy = null;

    /** @var list<array{entity: SheetEntity, relation: SheetNameRelation}> */
    public array $candidates = [];

    public int $moreCandidates = 0;

    public ?string $choiceToken = null;

    public ?string $choice = null;

    public ?int $duplicateOf = null;

    /** @var list<int> */
    public array $duplicateRows = [];

    /** Somebody this user may not see was paid and may be who the row means. */
    public bool $hidden = false;

    /** @var array<string, string|null> a note => its detail */
    private array $notes = [];

    public function __construct(public readonly SheetRow $row) {}

    public function note(SheetCheckNote $note, ?string $detail = null): void
    {
        $this->notes[$note->value] = $detail;
    }

    public function has(SheetCheckNote $note): bool
    {
        return array_key_exists($note->value, $this->notes);
    }

    /** The row means this person: received, or the reason why not. */
    public function tie(SheetEntity $person, string $by): void
    {
        $this->person = $person;
        $this->matchedBy = $by;
        if ($person->deleted) {
            $this->note(SheetCheckNote::Deleted);
        }

        if ($person->received()) {
            $this->status = SheetCheckStatus::Received;
            $this->reason = null;
            if ($person->hiddenReceipt) {
                $this->note(SheetCheckNote::HiddenMore);
            }

            return;
        }

        $this->hidden = $this->hidden || $person->hiddenReceipt;
        $this->status = SheetCheckStatus::NotReceived;
        $this->reason = $person->reason();
    }

    public function notReceived(SheetCheckReason $reason): void
    {
        $this->status = SheetCheckStatus::NotReceived;
        $this->reason = $reason;
    }

    public function notFound(): void
    {
        $this->status = SheetCheckStatus::NotFound;
        $this->reason = SheetCheckReason::NotRegistered;
    }

    public function review(SheetCheckNote $note, ?string $detail = null): void
    {
        $this->status = SheetCheckStatus::Review;
        $this->reason = null;
        $this->note($note, $detail);
    }

    /** A row that may mean somebody hidden who was paid never reads as anything but «received» or «ask». */
    public function seal(): void
    {
        if ($this->hidden && $this->status !== SheetCheckStatus::Received) {
            $this->review(SheetCheckNote::HiddenRecord);
        }
    }

    /** Forgets what was said about who the row may mean, before the user's choice is applied. */
    public function reopen(): void
    {
        $this->person = null;
        $this->matchedBy = null;
        $this->status = SheetCheckStatus::Review;
        $this->reason = null;
        $this->notes = array_intersect_key($this->notes, array_flip(array_column(self::ROW_NOTES, 'value')));
    }

    public function toResult(): SheetRowResult
    {
        $notes = [];
        foreach (SheetCheckNote::cases() as $note) {
            if (array_key_exists($note->value, $this->notes)) {
                $notes[] = ['note' => $note, 'detail' => $this->notes[$note->value]];
            }
        }

        return new SheetRowResult(
            $this->row,
            $this->status,
            $this->reason,
            $this->person,
            $this->matchedBy,
            $notes,
            $this->candidates,
            $this->moreCandidates,
            $this->choiceToken,
            $this->choice,
            $this->duplicateOf,
            $this->duplicateRows,
        );
    }
}

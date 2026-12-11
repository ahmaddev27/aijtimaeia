<?php

namespace App\Services\Import;

use App\Enums\DataReviewType;
use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;

/**
 * The fill-only-blanks rule (docs/DATA_MODEL.md 6.7): a blank value is filled, an equal one is left alone,
 * and a different one never replaces the stored value but is sent to review with both values and sources.
 */
final class PersonMerger
{
    private bool $changed = false;

    public function __construct(
        private readonly LookupResolver $lookups,
        private readonly ReviewCollector $reviews,
        private readonly ImportState $state,
    ) {}

    public function merge(PersonState $person, RowInput $input, ResolvedRow $resolved, ChangeSet $set): void
    {
        $this->changed = false;

        $this->fillName($person, $input, $set);
        $this->fillStructure($person, $input, $resolved, $set);
        $this->fillTask($person, $resolved);
        $this->fillGender($person, $input, $set);
        $this->fillPhones($person, $input, $set);
        $this->fillFlags($person, $input, $set);

        $this->changed && $set->touch($person);
    }

    /** A person found by position that now has a usable national id (docs/DATA_MODEL.md 6.9 هـ). */
    public function adoptId(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        $person->nationalId = $input->id->normalized;
        $person->nationalIdRaw = $input->id->raw;
        $person->idStatus = $input->id->status;
        $set->touch($person);
    }

    private function fillName(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        if ($person->fullName === '') {
            $person->fullName = $input->name;
            $this->filled($person, PersonState::NAME, $input->row->source);

            return;
        }

        if (RowInput::nameKey($person->fullName) !== $input->nameKey) {
            $this->conflict($set, DataReviewType::NameConflict, $person, $input, 'full_name', $person->fullName, $input->name, PersonState::NAME);
        }
    }

    private function fillStructure(PersonState $person, RowInput $input, ResolvedRow $resolved, ChangeSet $set): void
    {
        $this->fillLookup($person, $input, $set, [
            DataReviewType::GovernorateConflict, 'governorate', LookupResolver::GOVERNORATE, PersonState::GOVERNORATE,
        ], $resolved->governorateId, 'governorateId', true);

        $sectorFits = $resolved->sectorId === null || $person->governorateId === null
            || $this->lookups->parentOf(LookupResolver::SECTOR, $resolved->sectorId) === $person->governorateId;
        $this->fillLookup($person, $input, $set, [
            DataReviewType::SectorConflict, 'sector', LookupResolver::SECTOR, PersonState::SECTOR,
        ], $resolved->sectorId, 'sectorId', $sectorFits);

        $regionFits = $resolved->regionId === null || $this->regionFitsPerson($person, $resolved->regionId);
        $this->fillLookup($person, $input, $set, [
            DataReviewType::RegionConflict, 'region', LookupResolver::REGION, PersonState::REGION,
        ], $resolved->regionId, 'regionId', $regionFits);

        $this->deriveSectorFromRegion($person, $input);
    }

    /**
     * A region fits the person's own sector; a person with no sector yet accepts it only when its sector belongs to the
     * person's governorate, so a region of another governorate never lands on a person without its sector (#327).
     */
    private function regionFitsPerson(PersonState $person, int $regionId): bool
    {
        $sector = $this->lookups->parentOf(LookupResolver::REGION, $regionId);

        return $person->sectorId !== null ? $sector === $person->sectorId : $this->sectorFitsGovernorate($person, $sector);
    }

    private function sectorFitsGovernorate(PersonState $person, ?int $sector): bool
    {
        return $sector !== null
            && ($person->governorateId === null || $this->lookups->parentOf(LookupResolver::SECTOR, $sector) === $person->governorateId);
    }

    /**
     * A person who holds a region and no sector gets the region's own sector, so a sector plus region filter finds them (#327).
     * Only when that sector belongs to the person's governorate: the region never moves a person to another governorate.
     */
    private function deriveSectorFromRegion(PersonState $person, RowInput $input): void
    {
        if ($person->sectorId !== null || $person->regionId === null) {
            return;
        }

        $sector = $this->lookups->parentOf(LookupResolver::REGION, $person->regionId);

        $this->sectorFitsGovernorate($person, $sector) && $this->assignLookup($person, 'sectorId', (int) $sector, PersonState::SECTOR, $input->row->source);
    }

    /**
     * @param  array{0: DataReviewType, 1: string, 2: string, 3: int}  $kind  review type, field, lookup type, owner slot
     * @param  'governorateId'|'sectorId'|'regionId'  $property
     * @param  bool  $fits  false when filling would pair a child with a parent the person does not have
     */
    private function fillLookup(PersonState $person, RowInput $input, ChangeSet $set, array $kind, ?int $incoming, string $property, bool $fits): void
    {
        [$type, $field, $lookupType, $slot] = $kind;
        $current = $person->{$property};

        if ($incoming === null || $incoming === $current) {
            return;
        }

        if ($current === null) {
            $fits && $this->assignLookup($person, $property, $incoming, $slot, $input->row->source);

            return;
        }

        $this->conflict($set, $type, $person, $input, $field, $this->lookups->name($lookupType, $current), $this->lookups->name($lookupType, $incoming), $slot);
    }

    /** @param  'governorateId'|'sectorId'|'regionId'  $property */
    private function assignLookup(PersonState $person, string $property, int $id, int $slot, RoleSource $source): void
    {
        $person->{$property} = $id;
        $this->filled($person, $slot, $source);
    }

    private function fillTask(PersonState $person, ResolvedRow $resolved): void
    {
        if ($person->orgTaskId === null && $resolved->taskId !== null) {
            $person->orgTaskId = $resolved->taskId;
            $this->changed = true;
        }
    }

    private function fillGender(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        $incoming = $input->row->fields['gender'] ?? null;

        if (! is_string($incoming) || $incoming === $person->gender) {
            return;
        }

        if ($person->gender === null) {
            $person->gender = $incoming;
            $this->filled($person, PersonState::GENDER, $input->row->source);

            return;
        }

        $this->conflict($set, DataReviewType::GenderConflict, $person, $input, 'gender', $person->gender, $incoming, PersonState::GENDER);
    }

    /** An extra number goes to the second slot without a review; only a third different number is a conflict. */
    private function fillPhones(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        foreach ($input->phones as $phone) {
            if ($phone === $person->phonePrimary || $phone === $person->phoneSecondary) {
                continue;
            }

            if ($person->phonePrimary === null) {
                $person->phonePrimary = $phone;
                $this->filled($person, PersonState::PHONE_PRIMARY, $input->row->source);
            } elseif ($person->phoneSecondary === null) {
                $person->phoneSecondary = $phone;
                $this->filled($person, PersonState::PHONE_SECONDARY, $input->row->source);
            } else {
                $this->conflict($set, DataReviewType::PhoneConflict, $person, $input, 'phone_primary', $person->phonePrimary, $phone, PersonState::PHONE_PRIMARY);
            }
        }
    }

    /** The flags only ever turn on, and never again once a user turned them off by hand (#198). */
    private function fillFlags(PersonState $person, RowInput $input, ChangeSet $set): void
    {
        $source = $input->row->source;

        if (($input->row->fields['is_verified'] ?? false) === true && ! $person->isVerified) {
            $person->isVerified = true;
            $this->changed = true;
        }

        $source === RoleSource::Leadership && $this->turnOn($person, $input, $set, 'isLeadership', 'is_leadership', ImportExclusionKind::LeadershipFlag);
        $source === RoleSource::Allowance && $this->turnOn($person, $input, $set, 'inAllowance', 'in_allowance_list', ImportExclusionKind::AllowanceFlag);
    }

    /** @param  'isLeadership'|'inAllowance'  $property */
    private function turnOn(PersonState $person, RowInput $input, ChangeSet $set, string $property, string $field, ImportExclusionKind $kind): void
    {
        if ($person->{$property}) {
            return;
        }

        if (isset($this->state->exclusions[ImportState::exclusionKey($person->ref, $kind->value)])) {
            $this->conflict($set, DataReviewType::ManualEditKept, $person, $input, $field, '0', '1', PersonState::NAME);

            return;
        }

        $person->{$property} = true;
        $this->changed = true;
    }

    private function filled(PersonState $person, int $slot, RoleSource $source): void
    {
        $person->setOwner($slot, $source);
        $this->changed = true;
    }

    private function conflict(ChangeSet $set, DataReviewType $type, PersonState $person, RowInput $input, string $field, ?string $existing, ?string $incoming, int $slot): void
    {
        $this->reviews->add($set, new ReviewDraft(
            $type, $person, $input->row->source, $input->row->sheet, $input->row->rowNumber,
            $field, ReviewDraft::clip($existing), ReviewDraft::clip($incoming), $person->ownerOf($slot),
        ));
    }
}

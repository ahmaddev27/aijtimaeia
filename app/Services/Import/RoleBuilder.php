<?php

namespace App\Services\Import;

use App\Enums\DataReviewType;
use App\Enums\ImportExclusionKind;
use App\Enums\RoleSource;
use App\Support\ArabicNormalizer;

/**
 * Builds the person_roles of one row (docs/DATA_MODEL.md 6.8). A role that already exists is not built again.
 */
final class RoleBuilder
{
    public const TITLE_LIMIT = 190;

    public function __construct(private readonly ImportState $state, private readonly ReviewCollector $reviews) {}

    public function build(PersonState $person, RowInput $input, ResolvedRow $resolved, ChangeSet $set): void
    {
        $source = $input->row->source;
        $fields = $input->row->fields;
        $titles = match ($source) {
            RoleSource::Leadership => [$fields['org_title'] ?? null, $fields['org_title_2'] ?? null],
            default => [$fields['task'] ?? null],
        };

        $titles = array_values(array_filter($titles, fn (?string $title): bool => $title !== null && $title !== ''));

        foreach ($titles === [] ? [null] : $titles as $title) {
            $this->add($person, $input, $title, $resolved, $set);
        }
    }

    /** A committee alone is a role with an empty title; no title and no committee is no role. */
    private function add(PersonState $person, RowInput $input, ?string $title, ResolvedRow $resolved, ChangeSet $set): void
    {
        $source = $input->row->source;
        $committee = $source === RoleSource::Main ? null : $resolved->committeeId;
        $text = mb_substr($title ?? '', 0, self::TITLE_LIMIT);

        if ($text === '' && $committee === null) {
            return;
        }

        $normalized = self::normalizeTitle($text);
        $key = ImportState::roleKey($person->ref, $source->value, $normalized, $committee);

        if (isset($this->state->existingRoles[$key])) {
            return;
        }

        if ($this->removedByUser($person, $source, $normalized, $committee)) {
            $this->keepRemoval($person, $input, $text, $set);

            return;
        }

        $this->state->existingRoles[$key] = true;
        $set->roles[] = new RoleDraft($person, $source, $text, $normalized, $resolved->taskId, $committee);
    }

    private function removedByUser(PersonState $person, RoleSource $source, string $normalized, ?int $committee): bool
    {
        return isset($this->state->exclusions[ImportState::exclusionKey($person->ref, ImportExclusionKind::Role->value, $source->value, $normalized, $committee)]);
    }

    /** A role a user deleted is not built again; the review tells the committee the file still lists it. */
    private function keepRemoval(PersonState $person, RowInput $input, string $title, ChangeSet $set): void
    {
        $this->reviews->add($set, new ReviewDraft(
            DataReviewType::ManualEditKept, $person, $input->row->source, $input->row->sheet, $input->row->rowNumber,
            'role', null, ReviewDraft::clip($title),
        ));
    }

    /** The `title_normalized` column: the search form of the title, cut to the column size. Manual roles use it too. */
    public static function normalizeTitle(string $title): string
    {
        return mb_substr(ArabicNormalizer::forSearch($title), 0, self::TITLE_LIMIT);
    }
}

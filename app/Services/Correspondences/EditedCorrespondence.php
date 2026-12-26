<?php

namespace App\Services\Correspondences;

/** What the user changed on a letter's page: only the fields that differ from what was shown are sent. */
final readonly class EditedCorrespondence
{
    /**
     * @param  bool  $hasReason  whether the text was sent; a sent null or '' clears it
     * @param  array<int, string|null>  $roles  line id => role; null or '' empties it
     */
    public function __construct(
        public bool $hasReason,
        public ?string $reason,
        public array $roles,
    ) {}
}

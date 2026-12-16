<?php

namespace App\Observers;

use App\Models\Person;
use App\Services\Persons\PersonOtherNamesService;
use App\Support\ArabicNormalizer;

/**
 * Keeps `search_name` in step with `full_name` so no caller ever writes it by hand.
 *
 * The import's bulk upsert fires no model events, so it computes the same value itself with the same
 * ArabicNormalizer function (see DatabasePersonWriter).
 *
 * A changed name also refreshes the person's other spellings (#385): the spelling that became the approved name is
 * dropped from them, and the old approved name joins them when a file holds it.
 */
class PersonObserver
{
    public function __construct(private readonly PersonOtherNamesService $otherNames) {}

    public function saving(Person $person): void
    {
        if ($person->exists && ! $person->isDirty(['full_name', 'search_name'])) {
            return;
        }

        $person->search_name = ArabicNormalizer::forSearch($person->full_name);
    }

    public function saved(Person $person): void
    {
        if ($person->wasChanged('full_name') && ! $person->wasRecentlyCreated) {
            $this->otherNames->refresh([$person->id]);
        }
    }
}

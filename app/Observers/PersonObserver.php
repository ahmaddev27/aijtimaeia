<?php

namespace App\Observers;

use App\Models\Person;
use App\Support\ArabicNormalizer;

/**
 * Keeps `search_name` in step with `full_name` so no caller ever writes it by hand.
 *
 * The import's bulk upsert fires no model events, so it computes the same value itself with the same
 * ArabicNormalizer function (see DatabasePersonWriter).
 */
class PersonObserver
{
    public function saving(Person $person): void
    {
        if ($person->exists && ! $person->isDirty(['full_name', 'search_name'])) {
            return;
        }

        $person->search_name = ArabicNormalizer::forSearch($person->full_name);
    }
}

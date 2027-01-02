<?php

namespace App\Observers;

use App\Models\Martyr;
use App\Support\ArabicNormalizer;

/** Keeps `search_name` in step with `full_name`, as PersonObserver does, so no caller ever writes it by hand. */
class MartyrObserver
{
    public function saving(Martyr $martyr): void
    {
        if ($martyr->exists && ! $martyr->isDirty('full_name')) {
            return;
        }

        $martyr->search_name = ArabicNormalizer::forSearch($martyr->full_name);
    }
}

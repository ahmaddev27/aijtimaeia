<?php

namespace App\Observers;

use App\Models\MemberRequest;
use App\Support\ArabicNormalizer;

/** Keeps `search_name` in step with `full_name`, as PersonObserver does, so no caller ever writes it by hand. */
class MemberRequestObserver
{
    public function saving(MemberRequest $request): void
    {
        if ($request->exists && ! $request->isDirty('full_name')) {
            return;
        }

        $request->search_name = ArabicNormalizer::forSearch($request->full_name);
    }
}

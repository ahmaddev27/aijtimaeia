<?php

namespace App\Repositories\Eloquent;

use App\Models\MemberRequest;
use App\Repositories\Contracts\MemberRequestRepository;

class EloquentMemberRequestRepository implements MemberRequestRepository
{
    public function existsActiveForPerson(int $personId): bool
    {
        return MemberRequest::query()->where('active_person_id', $personId)->exists();
    }

    public function create(array $attributes): MemberRequest
    {
        return MemberRequest::query()->create($attributes);
    }
}

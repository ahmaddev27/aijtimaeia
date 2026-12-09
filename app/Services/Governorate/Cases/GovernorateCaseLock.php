<?php

namespace App\Services\Governorate\Cases;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * One add or import of a governorate at a time. The check "this person has no open request" and the write that
 * follows it must not interleave with another add of the same governorate, and there is one account per governorate.
 */
class GovernorateCaseLock
{
    private const SECONDS = 120;

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     *
     * @throws ValidationException when another add of the governorate is running
     */
    public function run(int $governorateId, string $field, Closure $work): mixed
    {
        $lock = Cache::lock('governorate-cases:'.$governorateId, self::SECONDS);
        $lock->get() || throw ValidationException::withMessages([$field => (string) __('governorate_cases.errors.already_running')]);

        try {
            return $work();
        } finally {
            $lock->release();
        }
    }
}

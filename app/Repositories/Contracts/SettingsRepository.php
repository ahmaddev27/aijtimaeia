<?php

namespace App\Repositories\Contracts;

use App\Models\Setting;

interface SettingsRepository
{
    /**
     * Raw stored values of every key except the excluded one (the header image never travels with the rest).
     *
     * @return array<string, ?string>
     */
    public function allExcept(string $excludedKey): array;

    /**
     * Raw stored values of the given keys; a key with no row is absent.
     *
     * @param  list<string>  $keys
     * @return array<string, ?string>
     */
    public function valuesOf(array $keys): array;

    /**
     * Like valuesOf(), but locks the rows so the caller reads the old value under the same lock as its write.
     * Must run inside a transaction.
     *
     * @param  list<string>  $keys
     * @return array<string, ?string>
     */
    public function lockedValuesOf(array $keys): array;

    public function value(string $key): ?string;

    /** Creates or updates the row and returns it. */
    public function put(string $key, ?string $value, ?int $userId): Setting;
}

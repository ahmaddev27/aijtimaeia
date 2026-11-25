<?php

namespace App\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * Adding a national id that belongs to a soft-deleted person. It is a plain duplicate-id error (422) for most users;
 * the controller offers a restore to whoever holds `persons.delete`, using the id it carries.
 */
class DeletedPersonExistsException extends ValidationException
{
    public int $personId = 0;

    public static function for(int $personId): static
    {
        $exception = static::withMessages(['national_id' => __('person_update.national_id_taken')]);
        $exception->personId = $personId;

        return $exception;
    }
}

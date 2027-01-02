<?php

namespace App\Services\Martyrs\Import;

/** One martyr as the list gives him: the columns to store and what the operator should look at. */
final readonly class MartyrImportRow
{
    /**
     * @param  string  $ref  the row's serial in the first column, or "r" and its Excel row number
     * @param  array<string, mixed>  $attributes  columns of the martyrs table
     * @param  list<string>  $warnings  report keys
     */
    public function __construct(public string $ref, public array $attributes, public array $warnings) {}

    public function nationalId(): ?string
    {
        return $this->attributes['national_id'];
    }

    public function nameKey(): string
    {
        return $this->attributes['search_name'].'|'.$this->attributes['governorate_id'];
    }
}

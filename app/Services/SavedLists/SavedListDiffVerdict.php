<?php

namespace App\Services\SavedLists;

/** One field in which a row of a file and its person differ. */
final readonly class SavedListDiffVerdict
{
    /**
     * @param  string  $field  name, national_id, phone_primary, phone_secondary, governorate, sector, region, org_task or gender
     * @param  string  $file  the value as the file wrote it
     * @param  string|null  $structure  what the structure holds, null when it holds nothing
     * @param  array<string, mixed>  $attributes  what PersonService::update() takes to adopt the file's value
     * @param  string|null  $whyNot  why the file's value cannot be adopted, null when it can
     */
    public function __construct(
        public string $field,
        public string $file,
        public ?string $structure,
        public array $attributes = [],
        public ?string $whyNot = null,
    ) {}

    public function canApply(): bool
    {
        return $this->whyNot === null;
    }
}

<?php

namespace App\Services\SheetCheck;

/** A person together with every name they are known by, each through ArabicNormalizer::forSearch. */
final readonly class SheetKnownEntity
{
    /**
     * @param  list<string>  $names  the current name first, then the other spellings; never empty
     * @param  list<string>  $frozen  names kept only in their paid records
     */
    public function __construct(public SheetEntity $entity, public array $names, public array $frozen = []) {}

    public function current(): string
    {
        return $this->names[0] ?? '';
    }

    /** @return list<string> */
    public function allNames(): array
    {
        return [...$this->names, ...$this->frozen];
    }
}

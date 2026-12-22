<?php

namespace App\Http\Requests\Concerns;

use App\Rules\ImportCorrectionsRule;
use App\Services\Import\CaseStudies\ImportCorrections;

/** The cells the user fixed on the import page (owner request 2026-12-22), for the check and for the import. */
trait HasImportCorrections
{
    /** @return list<string> the column keys of this import's template, which are the only ones a correction may name */
    abstract protected function correctableKeys(): array;

    /** @return array<string, array<int, mixed>> */
    protected function correctionRules(): array
    {
        return ['corrections' => ['bail', 'nullable', new ImportCorrectionsRule($this->correctableKeys())]];
    }

    /** The page sends the corrections as one JSON text; the rest of the request sees them as the rows they hold. */
    protected function prepareForValidation(): void
    {
        $this->has('corrections') && $this->merge(['corrections' => ImportCorrectionsRule::decode($this->input('corrections'))]);
    }

    public function corrections(): ImportCorrections
    {
        return ImportCorrections::fromInput((array) $this->validated('corrections', []));
    }
}

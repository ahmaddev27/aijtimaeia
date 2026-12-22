<?php

namespace App\Http\Requests\Concerns;

use App\Rules\ImportCorrectionsRule;
use App\Rules\ImportExclusionsRule;
use App\Services\Import\CaseStudies\ImportCorrections;
use App\Services\Import\CaseStudies\ImportExclusions;

/**
 * The cells the user fixed and the rows the user left out on the import page (owner request 2026-12-22), for the check
 * and for the import. Both arrive as one JSON field each.
 */
trait HasImportCorrections
{
    /** @return list<string> the column keys of this import's template, which are the only ones a correction may name */
    abstract protected function correctableKeys(): array;

    /** @return array<string, array<int, mixed>> */
    protected function correctionRules(): array
    {
        return ['corrections' => ['bail', 'nullable', new ImportCorrectionsRule($this->correctableKeys())]];
    }

    /** @return array<string, array<int, mixed>> */
    protected function exclusionRules(): array
    {
        return ['excluded_rows' => ['bail', 'nullable', new ImportExclusionsRule]];
    }

    /** The page sends each as one JSON text; the rest of the request sees them as the rows they hold. */
    protected function prepareForValidation(): void
    {
        foreach (['corrections', 'excluded_rows'] as $field) {
            $this->has($field) && $this->merge([$field => ImportCorrectionsRule::decode($this->input($field))]);
        }
    }

    public function corrections(): ImportCorrections
    {
        return ImportCorrections::fromInput((array) $this->validated('corrections', []))->without($this->exclusions());
    }

    public function exclusions(): ImportExclusions
    {
        return ImportExclusions::fromInput((array) $this->validated('excluded_rows', []));
    }
}

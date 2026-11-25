<?php

namespace App\Services\Export;

/**
 * What one export run is asked for, built by its definition from the validated request input.
 *
 * `query` is the definition's own typed filter object (an audit filter set, a person search, ...) and
 * `columns` its own column set when the user may choose them; the manager never looks inside either.
 */
final readonly class ExportCriteria
{
    /** @param  array<string, mixed>  $input  the validated query parameters */
    public function __construct(
        public array $input = [],
        public mixed $query = null,
        public mixed $columns = null,
    ) {}
}

<?php

namespace App\Services\Export;

use Carbon\CarbonInterface;

/** The unified header of every file (FR-EXP-02): the table, the filters in words, who exported and when. */
final readonly class ExportHeader
{
    /** @param  list<string>  $filterLines  one human line per filter in use */
    public function __construct(
        public string $title,
        public array $filterLines,
        public string $exporter,
        public CarbonInterface $at,
    ) {}

    public function filtersText(): string
    {
        return $this->filterLines === [] ? (string) __('export.no_filters') : implode(' | ', $this->filterLines);
    }
}

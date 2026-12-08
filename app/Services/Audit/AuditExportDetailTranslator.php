<?php

namespace App\Services\Audit;

use App\Enums\DataCopyFormat;
use App\Services\Export\ExportDefinition;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportRegistry;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Lang;

/**
 * Arabic text for the facts of an export entry (what was exported, in which format, which columns, which filters). The titles, the
 * column headings and the filter names come from the export definition itself, so no export string is written twice. A key it does not know
 * (an old entry, a removed definition) gives null and the caller shows the value as before.
 */
class AuditExportDetailTranslator
{
    /** The registry is resolved on use: the audit export definition needs the presenter, which needs this class. */
    public function __construct(private readonly Container $container) {}

    /** @param  array<string, mixed>  $properties  the whole entry, for the `type` that the columns belong to */
    public function detail(string $key, mixed $value, array $properties): ?string
    {
        if (! is_string($value) && ! is_array($value)) {
            return null;
        }

        return match ($key) {
            'type', 'table' => is_string($value) ? $this->title($value) : null,
            'format' => is_string($value) ? (ExportFormat::tryFrom($value) ?? DataCopyFormat::tryFrom($value))?->label() : null,
            'columns' => is_array($value) ? $this->columns($value, $properties) : null,
            'filter_keys' => is_array($value) ? $this->filterKeys($value, $properties) : null,
            'text_lengths' => is_array($value) ? $this->textLengths($value, $properties) : null,
            'refused' => is_string($value) && Lang::has("audit.refusals.$value") ? (string) trans("audit.refusals.$value") : null,
            default => null,
        };
    }

    private function title(string $key): ?string
    {
        if (Lang::has("audit.export_types.$key")) {
            return (string) trans("audit.export_types.$key");
        }

        return $this->registry()->find($key)?->title();
    }

    /**
     * @param  array<array-key, mixed>  $columns
     * @param  array<string, mixed>  $properties
     */
    private function columns(array $columns, array $properties): ?string
    {
        $headings = $this->definition($properties)?->columnHeadings();

        if ($headings === null || $columns === []) {
            return null;
        }

        return implode('، ', array_map(
            fn (mixed $column): string => $headings[(string) $column] ?? (string) $column,
            array_filter($columns, 'is_scalar'),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $keys
     * @param  array<string, mixed>  $properties
     */
    private function filterKeys(array $keys, array $properties): ?string
    {
        $labels = $this->definition($properties)?->filterLabels();

        if ($labels === null || $keys === []) {
            return null;
        }

        return implode('، ', array_map(
            fn (mixed $key): string => $labels[(string) $key] ?? (string) $key,
            array_filter($keys, 'is_scalar'),
        ));
    }

    /**
     * @param  array<array-key, mixed>  $lengths  filter key => length of its free text
     * @param  array<string, mixed>  $properties
     */
    private function textLengths(array $lengths, array $properties): ?string
    {
        $labels = $this->definition($properties)?->filterLabels();

        if ($labels === null || $lengths === []) {
            return null;
        }

        $pairs = [];
        foreach (array_filter($lengths, 'is_scalar') as $key => $length) {
            $pairs[] = ($labels[(string) $key] ?? (string) $key).': '.$length;
        }

        return implode('، ', $pairs);
    }

    /** @param  array<string, mixed>  $properties */
    private function definition(array $properties): ?ExportDefinition
    {
        $key = $properties['type'] ?? $properties['table'] ?? null;

        return is_string($key) ? $this->registry()->find($key) : null;
    }

    private function registry(): ExportRegistry
    {
        return $this->container->make(ExportRegistry::class);
    }
}

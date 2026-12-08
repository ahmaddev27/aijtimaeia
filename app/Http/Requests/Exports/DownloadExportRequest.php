<?php

namespace App\Http\Requests\Exports;

use App\Services\Export\DedicatedRouteExport;
use App\Services\Export\ExportDefinition;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportRegistry;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** `exports/{type}?format=xlsx|pdf&<filters>`: the filters are validated by the rules of the table's definition. */
class DownloadExportRequest extends FormRequest
{
    /** An unknown type is a 404; a user lacking a permission of the definition is a 403, before any validation. */
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null && collect($this->definition()->permissions())->every(fn (string $permission): bool => $user->can($permission));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'format' => ['nullable', Rule::enum(ExportFormat::class)],
            ...$this->definition()->rules(),
        ];
    }

    public function type(): string
    {
        return (string) $this->route('type');
    }

    public function exportFormat(): ExportFormat
    {
        return ExportFormat::tryFrom((string) $this->validated('format')) ?? ExportFormat::Xlsx;
    }

    /** @return array<string, mixed> the validated filters, without the format */
    public function filters(): array
    {
        return collect($this->validated())->except('format')->all();
    }

    private function definition(): ExportDefinition
    {
        $definition = app(ExportRegistry::class)->find($this->type());

        // A table with its own route has guards this route lacks (password confirmation), so it is not served here.
        return $definition === null || $definition instanceof DedicatedRouteExport ? throw new NotFoundHttpException : $definition;
    }
}

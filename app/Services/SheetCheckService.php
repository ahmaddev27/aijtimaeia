<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Export\Definitions\SheetCheckResultExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\SheetCheck\SheetCheckResult;
use App\Services\SheetCheck\SheetFileReader;
use App\Services\SheetCheck\SheetPeopleFinder;
use App\Services\SheetCheck\SheetRowResolver;
use Illuminate\Validation\ValidationException;

/**
 * One run of «فحص الكشوفات»: the file is read, its people are looked for and each row is answered. Nothing is stored
 * and nothing is cached, so the download runs the whole check again on the same file.
 */
class SheetCheckService
{
    public function __construct(
        private readonly SheetFileReader $reader,
        private readonly SheetPeopleFinder $finder,
        private readonly SheetRowResolver $resolver,
        private readonly AuditLogger $audit,
        private readonly ExportManager $exports,
        private readonly SheetCheckResultExport $definition,
    ) {}

    /**
     * A run that checked rows is audited once, with its counts only.
     *
     * @throws ValidationException on `file` when it cannot be checked
     */
    public function check(string $path, SheetCheckOptions $options, User $user): SheetCheckResult
    {
        $result = $this->run($path, $options, $user);

        if ($result->rows !== []) {
            $this->audit->event(AuditLogName::CaseStudy, AuditEvent::Checked, null, $result->summary());
        }

        return $result;
    }

    /**
     * The result as a workbook; the export writes its own audit entry.
     *
     * @throws ValidationException on `file` when it cannot be checked
     */
    public function export(string $path, SheetCheckOptions $options, User $user): PreparedExport
    {
        $result = $this->run($path, $options, $user);

        if ($result->needsColumns()) {
            throw $this->fileError((string) __('sheet_check.errors.needs_columns'));
        }

        return $this->exports->prepare($this->definition, ExportFormat::Xlsx, new ExportCriteria(query: $result), ExportActor::fromUser($user));
    }

    private function run(string $path, SheetCheckOptions $options, User $user): SheetCheckResult
    {
        try {
            $hash = $this->hash($path, $options->fileHash);
            $file = $this->reader->read($path, $options);
            $rows = $file->columns->usable()
                ? $this->resolver->resolve($file->rows, $this->finder->find($file->rows, $user), $options->choices)
                : [];
        } catch (SheetCheckException $e) {
            throw $this->fileError($e->getMessage());
        }

        return new SheetCheckResult($hash, $file, $rows);
    }

    /**
     * The choices belong to one file: another one must not take them over.
     *
     * @throws SheetCheckException
     */
    private function hash(string $path, ?string $expected): string
    {
        $hash = hash_file('sha256', $path) ?: throw SheetCheckException::unreadable();

        if ($expected !== null && ! hash_equals($expected, $hash)) {
            throw SheetCheckException::changed();
        }

        return $hash;
    }

    private function fileError(string $message): ValidationException
    {
        return ValidationException::withMessages(['file' => $message]);
    }
}

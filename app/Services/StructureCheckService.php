<?php

namespace App\Services;

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Export\Definitions\StructureCheckExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SheetCheck\SheetCheckException;
use App\Services\SheetCheck\SheetCheckOptions;
use App\Services\StructureCheck\StructureCheckReader;
use App\Services\StructureCheck\StructureCheckResult;
use Illuminate\Validation\ValidationException;

/**
 * One run of «فحص الكشوفات على الهيكل»: a sheet is compared with the structure and nothing is written or stored, so
 * the download runs the whole check again on the same file.
 */
class StructureCheckService
{
    public function __construct(
        private readonly SavedListPlanner $planner,
        private readonly StructureCheckReader $reader,
        private readonly AuditLogger $audit,
        private readonly ExportManager $exports,
        private readonly StructureCheckExport $definition,
    ) {}

    /**
     * A run that checked rows is audited once, with its counts only.
     *
     * @throws ValidationException on `file` when it cannot be checked
     */
    public function check(string $path, SheetCheckOptions $options, User $user): StructureCheckResult
    {
        $result = $this->run($path, $options, $user);

        if ($result->rows !== []) {
            $this->audit->event(AuditLogName::Person, AuditEvent::Checked, null, $result->summary());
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
            throw ValidationException::withMessages(['file' => __('sheet_check.errors.needs_columns')]);
        }

        return $this->exports->prepare($this->definition, ExportFormat::Xlsx, new ExportCriteria(query: $result), ExportActor::fromUser($user));
    }

    private function run(string $path, SheetCheckOptions $options, User $user): StructureCheckResult
    {
        try {
            return $this->reader->read($this->planner->plan($path, $options, $user), $user);
        } catch (SheetCheckException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }
    }
}

<?php

namespace App\Services\ExternalCases;

use App\Exceptions\ExportLimitReached;
use App\Models\User;
use App\Services\Export\Definitions\ExternalCasesExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The Excel file of the humanitarian-cases list with its filters. The export manager does everything (permission,
 * concurrency lock, writing with the shared writer, the audit entry); this only builds the criteria for the user.
 */
class ExternalCaseListExportService
{
    public function __construct(
        private readonly ExportManager $exports,
        private readonly ExternalCasesExport $definition,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ExportLimitReached
     */
    public function excel(ExternalCaseListFilters $filters, User $user): PreparedExport
    {
        return $this->exports->prepare(
            $this->definition,
            ExportFormat::Xlsx,
            $this->definition->forFilters($filters, $user),
            ExportActor::fromUser($user),
        );
    }
}

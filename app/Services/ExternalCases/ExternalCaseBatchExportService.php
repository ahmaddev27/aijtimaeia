<?php

namespace App\Services\ExternalCases;

use App\Exceptions\ExportLimitReached;
use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Services\Export\Definitions\ExternalCaseBatchExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * The Excel file of a batch. The export manager does everything (permission, concurrency lock, writing with the
 * shared writer, the audit entry); this only names the file by the batch number and year, never by a person.
 */
class ExternalCaseBatchExportService
{
    public function __construct(
        private readonly ExportManager $exports,
        private readonly ExternalCaseBatchExport $definition,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ExportLimitReached
     */
    public function excel(ExternalCaseBatch $batch, User $user): PreparedExport
    {
        $prepared = $this->exports->prepare(
            $this->definition,
            ExportFormat::Xlsx,
            ExternalCaseBatchExport::forBatch((int) $batch->getKey()),
            ExportActor::fromUser($user),
        );

        return new PreparedExport(ExternalCaseBatchPdfService::fileStem($batch).'.xlsx', $prepared->contentType, $prepared->stream);
    }
}

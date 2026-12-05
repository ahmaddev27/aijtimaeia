<?php

namespace App\Services\DataCopy;

use App\Enums\DataCopyFormat;
use App\Enums\Permission;
use App\Exceptions\ExportLimitReached;
use App\Models\User;
use App\Repositories\Contracts\DataCopyRepository;
use App\Services\Audit\AuditLogger;
use App\Services\Export\Definitions\DataCopyExport;
use App\Services\Export\ExportActor;
use App\Services\Export\ExportConcurrencyGuard;
use App\Services\Export\ExportCriteria;
use App\Services\Export\ExportFormat;
use App\Services\Export\ExportManager;
use App\Services\Export\PreparedExport;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Log;

/**
 * The full data copy (FR-EXP-08). The Excel workbook goes through the export manager like every other export. The SQL
 * file is a mysqldump pipe that cannot use the Excel writer, so it takes the same user lock and system slot here and
 * writes the same kind of audit entry: the format and the counts, never a value. Nothing is queued or stored.
 */
class DataCopyService
{
    private const SQL_CONTENT_TYPE = 'application/gzip';

    public function __construct(
        private readonly ExportManager $exports,
        private readonly DataCopyExport $definition,
        private readonly ExportConcurrencyGuard $guard,
        private readonly SqlDumpStreamer $dump,
        private readonly DataCopyRepository $copy,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AuthorizationException
     * @throws ExportLimitReached
     */
    public function excel(User $user): PreparedExport
    {
        return $this->exports->prepare($this->definition, ExportFormat::Xlsx, new ExportCriteria, ExportActor::fromUser($user));
    }

    /**
     * Takes the lock before the response starts, so a refusal is a normal 429; the returned stream dumps, sends and
     * audits (once it has sent everything), and frees the lock when it ends, also when it throws.
     *
     * @throws AuthorizationException
     * @throws ExportLimitReached
     */
    public function sql(User $user): PreparedExport
    {
        $user->can(Permission::DataExportFull->value) || throw new AuthorizationException;

        try {
            $stream = $this->guard->guarded((int) $user->getKey(), $this->dumpAndAudit(...));
        } catch (ExportLimitReached $refused) {
            $this->audit->exportRefused(DataCopyExport::KEY, [], $refused->reason, $this->details(0, 0));

            throw $refused;
        }

        return new PreparedExport($this->fileName(DataCopyFormat::Sql), self::SQL_CONTENT_TYPE, $stream);
    }

    private function dumpAndAudit(): void
    {
        // The counts are those of the dump itself: every person row, soft-deleted ones included, and every role row.
        $persons = $this->copy->countPersons();
        $roles = $this->copy->countRoles();

        // Audited before the first byte: a gzip stream cut half way still reads up to the cut, so a download that
        // fails or is aborted must already have its entry.
        $this->audit->exported(DataCopyExport::KEY, [], $persons + $roles, $this->details($persons, $roles));

        try {
            $this->dump->stream($this->send(...));
        } catch (DataCopyFailedException $failed) {
            Log::error('data copy sql failed', ['reason' => $failed->getMessage()]);

            throw $failed;
        }
    }

    private function send(string $chunk): void
    {
        echo $chunk;
        flush();
    }

    /** @return array<string, scalar> */
    private function details(int $persons, int $roles): array
    {
        return [
            'type' => DataCopyExport::KEY,
            'format' => DataCopyFormat::Sql->value,
            'persons' => $persons,
            'person_roles' => $roles,
        ];
    }

    private function fileName(DataCopyFormat $format): string
    {
        $extension = $format === DataCopyFormat::Sql ? 'sql.gz' : $format->value;

        return $this->definition->fileStem().'-'.CarbonImmutable::now()->format('Ymd-His').'.'.$extension;
    }
}

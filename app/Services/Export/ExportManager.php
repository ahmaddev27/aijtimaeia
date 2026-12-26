<?php

namespace App\Services\Export;

use App\Exceptions\ExportLimitReached;
use App\Exceptions\ExportTooLarge;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Pdf\ReportPdfRenderer;
use App\Services\SettingsService;
use App\Support\BusinessTime;
use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\RecordNotFoundException;
use Illuminate\Validation\ValidationException;

/**
 * The one place an export runs (FR-EXP-01, FR-EXP-04). A definition says what the table holds; the manager checks the
 * permission, applies the PDF row limit before generating anything, takes the user lock and a system slot, writes the
 * file with the shared Excel writer or the PDF renderer, and audits the export (filter keys only, a refusal too).
 * Nothing is queued and nothing is written under storage/.
 */
class ExportManager
{
    public function __construct(
        private readonly ExportRegistry $registry,
        private readonly ExcelStreamWriter $writer,
        private readonly ReportPdfRenderer $pdf,
        private readonly ExportConcurrencyGuard $guard,
        private readonly AuditLogger $audit,
        private readonly SettingsService $settings,
    ) {}

    /**
     * The route `exports/{type}`: resolves the definition, checks the user's permissions, builds the criteria from the
     * validated filters and prepares the stream.
     *
     * @param  array<string, mixed>  $input  validated by the definition's rules
     *
     * @throws RecordNotFoundException an unknown type
     * @throws AuthorizationException the user lacks a permission of the definition
     * @throws ExportLimitReached
     * @throws ExportTooLarge
     */
    public function download(string $type, ExportFormat $format, array $input, User $user): PreparedExport
    {
        $definition = $this->registry->find($type) ?? throw new RecordNotFoundException("No export named $type.");
        $actor = ExportActor::fromUser($user);

        $this->authorize($definition, $actor);

        return $this->prepare($definition, $format, $definition->criteria($input, $user), $actor);
    }

    /**
     * Runs every check now, so a refusal is answered (and audited) before the response starts, and returns the
     * stream that writes the file and frees the lock when it ends, also when it throws.
     *
     * @throws AuthorizationException
     * @throws ValidationException the format is not available for this table
     * @throws ExportTooLarge a PDF above `export.max_pdf_rows`
     * @throws ExportLimitReached
     */
    public function prepare(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria, ExportActor $actor): PreparedExport
    {
        $this->authorize($definition, $actor);
        $this->assertFormatAvailable($definition, $format);
        $this->assertWithinPdfLimit($definition, $format, $criteria);

        try {
            $stream = $this->guard->guarded(
                $actor->id,
                fn (): int => $this->writeToClient($definition, $format, $criteria),
            );
        } catch (ExportLimitReached $refused) {
            $this->refused($definition, $format, $criteria, $refused->reason);

            throw $refused;
        }

        return new PreparedExport($this->fileName($definition, $format), $format->contentType(), $stream);
    }

    /**
     * The streaming write. A client that disconnects must not stop the script before the audit entry is written,
     * so the abort is ignored for this request; the output to the closed connection is simply dropped.
     */
    private function writeToClient(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria): int
    {
        ignore_user_abort(true);

        return $this->write($definition, $format, $criteria, 'php://output');
    }

    /**
     * Writes the file to $output (`php://output` when streaming) and audits it with the rows written.
     *
     * @return int the data rows written
     */
    public function write(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria, string $output): int
    {
        if ($definition instanceof WorkbookDefinition) {
            return $this->writeWorkbook($definition, $criteria, $output);
        }

        $written = 0;
        $completed = false;

        try {
            $rows = $format === ExportFormat::Pdf
                ? $this->writePdf($definition, $criteria, $output, $written)
                : $this->writeXlsx($definition, $criteria, $output, $written);
            $completed = true;

            return $rows;
        } finally {
            // Logged after the stream so the entry is not part of its own file, and also when the stream breaks
            // after data went out, with the rows that did: data that left the system is never unaudited.
            if ($completed || $written > 0) {
                $this->audit->exported($definition->key(), $definition->auditFilters($criteria), $written, $this->details($definition, $format, $criteria));
            }
        }
    }

    /** A workbook is audited with its counts and no filters or columns; `rows` is the total of every sheet written. */
    private function writeWorkbook(WorkbookDefinition $definition, ExportCriteria $criteria, string $output): int
    {
        $counts = [];
        $sheets = [];
        foreach ($definition->sheets($criteria) as $sheet) {
            $counts[$sheet->key] = 0;
            $sheets[] = new ExportSheet($sheet->key, $sheet->name, $sheet->columns, $sheet->columnKeys, $this->counting($sheet->rows, $counts[$sheet->key]), $sheet->textColumns);
        }

        $completed = false;

        try {
            $this->writer->writeSheets($output, $sheets);
            $completed = true;
        } finally {
            if ($completed || array_sum($counts) > 0) {
                $this->audit->exported($definition->key(), [], array_sum($counts), $definition->auditDetails($counts));
            }
        }

        return array_sum($counts);
    }

    /**
     * Passes the rows through and counts each one as it is pulled by the writer.
     *
     * @param  iterable<list<scalar|null>>  $rows
     * @return Generator<int, list<scalar|null>>
     */
    private function counting(iterable $rows, int &$count): Generator
    {
        foreach ($rows as $row) {
            $count++;

            yield $row;
        }
    }

    private function writeXlsx(ExportDefinition $definition, ExportCriteria $criteria, string $output, int &$written): int
    {
        $totals = $definition instanceof TotalsInWorkbook ? $definition->totalRows($criteria) : [];
        $rows = $totals === [] ? $definition->rows($criteria) : [...$definition->rows($criteria), ...$totals];

        return $this->writer->write(
            $output,
            $definition->columns($criteria),
            $definition->columnKeys($criteria),
            $this->counting($rows, $written),
            $definition->textColumns($criteria),
            $definition instanceof HasTableStyle ? $definition->tableStyle($criteria) : null,
            count($totals),
            $definition instanceof HasSheetName ? $definition->sheetName($criteria) : null,
        );
    }

    private function writePdf(ExportDefinition $definition, ExportCriteria $criteria, string $output, int &$written): int
    {
        $rows = [...$definition->rows($criteria)];
        $totals = $definition instanceof ProvidesTotals ? $definition->totalRows($criteria) : [];
        $title = $definition instanceof ProvidesReportHeading ? $definition->pdfTitle($criteria) : $definition->title();
        $dateLine = $definition instanceof ProvidesReportHeading ? $definition->pdfDateLine() : null;

        file_put_contents($output, $this->pdf->render(
            $title,
            $definition->columns($criteria),
            $rows,
            $totals,
            $definition instanceof HasTableStyle ? $definition->tableStyle($criteria) : null,
            $dateLine,
        ));
        $written = count($rows);

        return $written;
    }

    /** @throws AuthorizationException */
    private function authorize(ExportDefinition $definition, ExportActor $actor): void
    {
        if ($actor->user === null) {
            return;
        }

        foreach ($definition->permissions() as $permission) {
            $actor->user->can($permission) || throw new AuthorizationException;
        }
    }

    private function assertFormatAvailable(ExportDefinition $definition, ExportFormat $format): void
    {
        if ($format === ExportFormat::Pdf && ! $definition->supportsPdf()) {
            throw ValidationException::withMessages(['format' => __('export.errors.pdf_unsupported')]);
        }
    }

    /** A PDF above the limit is refused before any byte is generated, and the refusal is audited. */
    private function assertWithinPdfLimit(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria): void
    {
        if ($format !== ExportFormat::Pdf) {
            return;
        }

        $limit = (int) $this->settings->get(SettingsService::MAX_PDF_ROWS);
        $rows = $definition->count($criteria);

        if ($rows > $limit) {
            $this->refused($definition, $format, $criteria, ExportTooLarge::REASON);

            throw new ExportTooLarge($rows, $limit);
        }
    }

    private function refused(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria, string $reason): void
    {
        $this->audit->exportRefused($definition->key(), $definition->auditFilters($criteria), $reason, $this->details($definition, $format, $criteria));
    }

    /** @return array{type: string, format: string, columns: list<string>} */
    private function details(ExportDefinition $definition, ExportFormat $format, ExportCriteria $criteria): array
    {
        return ['type' => $definition->key(), 'format' => $format->value, 'columns' => $definition->columnKeys($criteria)];
    }

    private function fileName(ExportDefinition $definition, ExportFormat $format): string
    {
        return $definition->fileStem().'-'.BusinessTime::fileStamp().'.'.$format->value;
    }
}

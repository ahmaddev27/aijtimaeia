<?php

namespace App\Http\Controllers;

use App\Exceptions\ExportLimitReached;
use App\Http\Requests\Correspondences\PrintCorrespondenceRequest;
use App\Models\Correspondence;
use App\Services\Audit\AuditLogger;
use App\Services\Correspondences\CorrespondenceDocumentService;
use App\Services\Export\ExportConcurrencyGuard;
use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams a letter to the device as a PDF or as a Word file, built from the stored snapshots and never kept. Both hold
 * the same per-user lock and system slot as an export, so a second concurrent download is refused with a 429.
 */
class CorrespondenceFileController extends Controller
{
    private const AUDIT_TABLE = 'correspondence';

    private const WORD_TYPE = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function __construct(
        private readonly CorrespondenceDocumentService $documents,
        private readonly ExportConcurrencyGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    public function pdf(PrintCorrespondenceRequest $request): StreamedResponse
    {
        return $this->stream($request, 'pdf', 'application/pdf', 'inline', $this->documents->pdf(...));
    }

    public function word(PrintCorrespondenceRequest $request): StreamedResponse
    {
        return $this->stream($request, 'docx', self::WORD_TYPE, 'attachment', $this->documents->word(...));
    }

    /** @param  Closure(Correspondence): string  $build */
    private function stream(PrintCorrespondenceRequest $request, string $format, string $type, string $disposition, Closure $build): StreamedResponse
    {
        $letter = $this->documents->find($request->correspondenceId());
        $details = ['type' => self::AUDIT_TABLE, 'format' => $format];

        try {
            $file = $this->guard->run((int) $request->user()?->getAuthIdentifier(), fn (): string => $build($letter));
        } catch (ExportLimitReached $refused) {
            $this->audit->exportRefused(self::AUDIT_TABLE, [], $refused->reason, $details);

            throw $refused;
        }

        // Only a letter that was built is a print: ids only, never a person's data.
        $this->audit->exported(self::AUDIT_TABLE, [], 1, $details + ['correspondence_id' => $letter->getKey()]);

        return response()->streamDownload(
            static function () use ($file): void {
                echo $file;
            },
            CorrespondenceDocumentService::fileName($letter, $format),
            ['Content-Type' => $type, 'Cache-Control' => 'private, no-store'],
            $disposition,
        );
    }
}

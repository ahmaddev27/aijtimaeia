<?php

namespace App\Services\ExternalCases;

use App\Models\ExternalCaseBatch;
use App\Models\User;
use App\Services\Pdf\ExternalCaseBatchDocument;
use App\Services\Pdf\ExternalCaseBatchRenderer;
use Carbon\CarbonImmutable;

/** Turns a batch into the data of its PDF: the frozen person data of its requests, totals per currency, the issuer and the governorate. */
class ExternalCaseBatchPdfService
{
    public function __construct(
        private readonly ExternalCaseBatchPageService $pages,
        private readonly ExternalCaseBatchRenderer $renderer,
    ) {}

    public function document(ExternalCaseBatch $batch, User $issuer): ExternalCaseBatchDocument
    {
        $page = $this->pages->show($batch);

        return new ExternalCaseBatchDocument(
            batchNumber: $page['batch']['number'],
            issuedAt: CarbonImmutable::parse($batch->created_at),
            governorate: (string) $page['batch']['governorate'],
            issuerName: $issuer->name,
            rows: array_map(fn (array $row): array => [
                'serial' => $row['serial'],
                'name' => (string) $row['person_name'],
                'nationalId' => (string) $row['national_id'],
                'familySize' => (int) $row['family_size'],
                'amountText' => $row['amount_text'],
                'outgoing' => $row['outgoing'],
            ], $page['cases']),
            totals: array_map(fn (array $total): string => $total['text'], $page['batch']['totals']),
        );
    }

    public function pdf(ExternalCaseBatch $batch, User $issuer): string
    {
        return $this->renderer->render($this->document($batch, $issuer));
    }

    /** `15-2026`: the number and year only, never a name. */
    public static function fileStem(ExternalCaseBatch $batch): string
    {
        return $batch->batch_number.'-'.$batch->batch_year;
    }
}

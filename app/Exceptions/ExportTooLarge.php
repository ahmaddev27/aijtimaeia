<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** A PDF was asked for more rows than `export.max_pdf_rows` allows; nothing was generated (FR-EXP-03). */
class ExportTooLarge extends RuntimeException
{
    public const REASON = 'row_limit';

    public readonly string $reason;

    public function __construct(public readonly int $rows, public readonly int $limit)
    {
        $this->reason = self::REASON;
        parent::__construct(__('export.errors.pdf_too_large', ['rows' => $rows, 'limit' => $limit]));
    }

    /** 422 with the Arabic message that suggests Excel, as plain text for a download link and as JSON for a fetch. */
    public function render(Request $request): Response|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : response($this->getMessage(), 422);
    }
}

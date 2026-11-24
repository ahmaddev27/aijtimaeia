<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use RuntimeException;

/** An export was refused by the concurrency limit (FR-EXP-04). The message is the Arabic text shown to the user. */
class ExportLimitReached extends RuntimeException
{
    public const USER_BUSY = 'user_busy';

    public const SYSTEM_BUSY = 'system_busy';

    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** 429 with the Arabic message, as plain text for a download link and as JSON for a fetch. */
    public function render(Request $request): Response|JsonResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 429)
            : response($this->getMessage(), 429);
    }

    public static function userBusy(): self
    {
        return new self(self::USER_BUSY, __('export.errors.user_busy'));
    }

    public static function systemBusy(): self
    {
        return new self(self::SYSTEM_BUSY, __('export.errors.system_busy'));
    }
}

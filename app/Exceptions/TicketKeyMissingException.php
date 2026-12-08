<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * INTAKE_TICKET_KEY is unset or too short. The request fails closed (no default key exists) and the administrator
 * gets a clear Arabic message instead of a 500. The exception is still reported, so the misconfiguration is logged.
 */
class TicketKeyMissingException extends RuntimeException
{
    public function __construct(int $minLength)
    {
        parent::__construct('INTAKE_TICKET_KEY is missing or shorter than '.$minLength.' characters.');
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = (string) __('intake.errors.key_missing');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'errors' => ['ticket' => [$message]]], 422)
            : back()->withErrors(['ticket' => $message]);
    }
}

<?php

namespace App\Exceptions;

use App\Models\CaseStudy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * The person data frozen on a study is missing a value the letter needs. Never carries personal data:
 * only the study id and the snapshot key.
 */
class InvalidLetterSnapshot extends RuntimeException
{
    public function __construct(public readonly int $studyId, string $message)
    {
        parent::__construct($message);
    }

    public static function for(CaseStudy $study, string $key): self
    {
        return new self($study->id, "The person snapshot of case study {$study->id} has a missing or invalid '{$key}'; the letter was not made.");
    }

    /** Logs the study id only, never the snapshot. */
    public function report(): bool
    {
        Log::warning('The letter of a case study was refused: its person snapshot is incomplete.', ['case_study_id' => $this->studyId]);

        return true;
    }

    /** 422 with an Arabic message for a fetch, a flash message back to the study page for an Inertia visit. */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        $message = __('case_studies.letter_snapshot_invalid');

        return $request->expectsJson()
            ? response()->json(['message' => $message], 422)
            : redirect()->route('case-studies.show', $this->studyId)->with('status', $message);
    }
}

<?php

namespace App\Http\Requests\CaseStudies;

use Illuminate\Contracts\Validation\Validator;

/** The export takes the list's filters, but refuses typed text that cannot be searched instead of writing an empty file. */
class CaseStudyExportRequest extends CaseStudyIndexRequest
{
    /** @return array<int, callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $message = $validator->errors()->isEmpty() ? $this->searchError() : null;

            if ($message !== null) {
                $validator->errors()->add('search', $message);
            }
        }];
    }
}

<?php

namespace App\Http\Requests\ExternalCases;

/** The approval card of one humanitarian case: authorized by ExternalCasePolicy::viewDisbursement (permission and governorate). */
class ShowExternalDisbursementRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'viewDisbursement';
    }
}

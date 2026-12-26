<?php

namespace App\Http\Requests\ExternalCases;

/**
 * The letter of one humanitarian case asks for nothing but the case in the URL: the amount, the person and the reason
 * all come from the case itself. The policy's `view` checks the permission and the governorate; `correspondences.create`
 * is the route's middleware.
 */
class StoreExternalCaseCorrespondenceRequest extends ExternalCaseRequest
{
    protected function ability(): string
    {
        return 'view';
    }
}

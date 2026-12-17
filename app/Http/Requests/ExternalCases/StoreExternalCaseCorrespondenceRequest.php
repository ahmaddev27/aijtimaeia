<?php

namespace App\Http\Requests\ExternalCases;

use App\Support\OwnOriginReferer;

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

    /** Where the user asked from: the humanitarian list (filters and page kept) or the case page, else the case page. */
    public function callerUrl(): string
    {
        return OwnOriginReferer::url(
            $this,
            '#^/external-cases(/\d+)?$#',
            route('external-cases.show', $this->externalCase()->getKey(), absolute: false),
        );
    }
}

<?php

namespace App\Http\Requests\Martyrs;

use App\Repositories\Contracts\MartyrRepository;
use App\Services\Martyrs\MartyrFieldRules;
use App\Support\VerifiedMartyrSession;

/** The public form of a family: everything needed, and no national id of the martyr. */
class SubmitMartyrRequest extends MartyrFormRequest
{
    /** The public pages send no Referer, so "back" would be the start page, which shows no field error. */
    protected $redirectRoute = 'intake.public.martyrs.form';

    /** @return array<string, array<int, mixed>> */
    public function rules(MartyrRepository $martyrs): array
    {
        $id = (new VerifiedMartyrSession($this->session()))->current();

        return MartyrFieldRules::rules($this->all(), true, $id === null ? null : $martyrs->findWithDetails($id));
    }
}

<?php

namespace App\Services;

use App\Models\User;

class TwoFactorQrService
{
    /**
     * The QR is served as a data: URI so the browser renders it in an <img>; no HTML is ever injected.
     */
    public function dataUri(User $user): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($user->twoFactorQrCodeSvg());
    }
}

<?php

namespace App\Services\Pdf;

use Mpdf\Container\SimpleContainer;
use Mpdf\Http\ClientInterface;
use Mpdf\Mpdf;

/**
 * The only place an Mpdf is built, so every PDF is made with a client that cannot reach the network.
 * tests/Feature/Security/MpdfOfflineTest.php fails if another class constructs Mpdf directly.
 */
class MpdfFactory
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function make(array $config, ?ClientInterface $http = null): Mpdf
    {
        return new StyleKeepingMpdf($config, new SimpleContainer(['httpClient' => $http ?? new OfflineHttpClient]));
    }
}

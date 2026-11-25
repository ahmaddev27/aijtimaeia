<?php

namespace Tests\Support;

use App\Services\Pdf\OfflineHttpClient;
use Mpdf\Http\ClientInterface;
use Psr\Http\Message\RequestInterface;

/**
 * Records every URL mPDF tries to fetch, then refuses it like the production client does.
 */
final class RecordingOfflineHttpClient implements ClientInterface
{
    /** @var list<string> */
    public array $requested = [];

    public function sendRequest(RequestInterface $request): never
    {
        $this->requested[] = (string) $request->getUri();

        (new OfflineHttpClient)->sendRequest($request);
    }
}

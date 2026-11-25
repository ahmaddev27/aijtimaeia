<?php

namespace App\Services\Pdf;

use InvalidArgumentException;
use Mpdf\Http\ClientInterface;
use Psr\Http\Message\RequestInterface;

/**
 * The HTTP client mPDF gets instead of its curl one: every remote fetch (an image, a stylesheet, a font) is refused
 * before any socket is opened, so a PDF can never make the server call out (SSRF, NFR-SEC, NFR-PRIV).
 * mPDF catches this exception, logs it and carries on without the resource.
 */
final class OfflineHttpClient implements ClientInterface
{
    public function sendRequest(RequestInterface $request): never
    {
        throw new InvalidArgumentException('Remote resources are not allowed in a PDF.');
    }
}

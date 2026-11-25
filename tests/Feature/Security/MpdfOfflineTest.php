<?php

use App\Services\Pdf\MpdfFactory;
use App\Services\Pdf\OfflineHttpClient;
use Mpdf\Http\ClientInterface;
use Mpdf\PsrHttpMessageShim\Request;
use Psr\Http\Message\RequestInterface;

function offlineMpdfConfig(): array
{
    $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'aijtimaeia-mpdf-security-test';
    is_dir($dir) || mkdir($dir, 0700, true);

    return ['mode' => 'utf-8', 'tempDir' => $dir];
}

it('never lets mPDF request a remote image, stylesheet or font', function () {
    $spy = new class implements ClientInterface {
        /** @var list<string> */
        public array $requested = [];

        public function sendRequest(RequestInterface $request)
        {
            $this->requested[] = (string) $request->getUri();

            return (new OfflineHttpClient)->sendRequest($request);
        }
    };

    $mpdf = (new MpdfFactory)->make(offlineMpdfConfig(), $spy);
    $mpdf->WriteHTML('<p>نص</p><img src="http://remote.invalid/a.png"><div style="background:url(http://remote.invalid/b.png)">x</div>');
    $pdf = $mpdf->Output('', 'S');

    // The spy proves mPDF reached for the network and was refused; the PDF is still produced.
    expect($spy->requested)->not->toBe([])
        ->and(str_starts_with($pdf, '%PDF'))->toBeTrue();
});

it('refuses every request with the default client, before a connection is opened', function () {
    $request = new Request('GET', 'http://remote.invalid/a.png');

    expect(fn () => (new OfflineHttpClient)->sendRequest($request))->toThrow(InvalidArgumentException::class);
});

it('builds every Mpdf through the offline factory', function () {
    $offenders = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
        if ($file->getExtension() === 'php' && $file->getFilename() !== 'MpdfFactory.php'
            && str_contains((string) file_get_contents($file->getPathname()), 'new Mpdf(')) {
            $offenders[] = $file->getPathname();
        }
    }

    expect($offenders)->toBe([]);
});

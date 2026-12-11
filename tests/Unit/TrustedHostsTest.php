<?php

use App\Support\TrustedHosts;
use Illuminate\Foundation\Http\Kernel;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Exception\SuspiciousOperationException;

afterEach(function () {
    // The trusted hosts are static state of the request class: leave none behind for other tests.
    Request::setTrustedHosts([]);
});

it('trusts the host of APP_URL and the host of the public link, and nothing else', function () {
    config(['app.url' => 'https://app.example.test:8443', 'intake.domain' => 'Talab.Example.test']);

    expect(TrustedHosts::patterns())->toBe(['^app\.example\.test$', '^talab\.example\.test$']);
});

it('leaves the public link host out while it is not configured', function () {
    config(['app.url' => 'http://localhost', 'intake.domain' => '']);

    expect(TrustedHosts::patterns())->toBe(['^localhost$']);
});

it('rejects a request whose Host header is not one of them', function () {
    config(['app.url' => 'https://app.example.test', 'intake.domain' => 'talab.example.test']);
    Request::setTrustedHosts(TrustedHosts::patterns());

    expect(Request::create('https://app.example.test/login')->getHost())->toBe('app.example.test')
        ->and(Request::create('https://TALAB.example.test:8443/')->getHost())->toBe('talab.example.test')
        ->and(fn () => Request::create('https://evil.example.test/login')->getHost())->toThrow(SuspiciousOperationException::class)
        ->and(fn () => Request::create('https://app.example.test.evil.test/')->getHost())->toThrow(SuspiciousOperationException::class)
        ->and(fn () => Request::create('https://sub.app.example.test/')->getHost())->toThrow(SuspiciousOperationException::class);
});

it('runs the trusted host check on every request', function () {
    expect(app(Kernel::class)->hasMiddleware(TrustHosts::class))->toBeTrue();
});

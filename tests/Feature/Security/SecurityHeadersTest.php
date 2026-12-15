<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(fn () => FakeViteManifest::install());
afterEach(fn () => FakeViteManifest::remove());

function loggedInDashboard(): TestResponse
{
    User::factory()->create(['username' => 'amal.test']);
    test()->post(route('login.store'), ['username' => 'amal.test', 'password' => 'password']);

    return test()->get(route('dashboard'));
}

it('sends the hardening headers on a page after login', function () {
    $response = loggedInDashboard()->assertOk();

    $response->assertHeader('X-Frame-Options', 'DENY');
    $response->assertHeader('X-Content-Type-Options', 'nosniff');
    $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    expect($response->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('builds a strict CSP with no external domain', function () {
    $csp = (string) loggedInDashboard()->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("default-src 'self'")
        ->toContain("img-src 'self' data:")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        ->not->toMatch('#https?://#');
});

it('puts the CSP nonce on every inline script and style', function () {
    $response = loggedInDashboard();
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);
    $html = $response->getContent();

    expect($match[1] ?? '')->not->toBe('');
    preg_match_all('/<(script|style)\b[^>]*>/', $html, $tags);
    foreach ($tags[0] as $tag) {
        // Inertia 3 prints the page data as <script type="application/json">: a data block the browser never
        // runs, so the CSP does not apply to it (its content cannot leave the element, see PersonWriteTest).
        if (! str_contains($tag, ' src=') && ! str_contains($tag, 'type="application/json"')) {
            expect($tag)->toContain('nonce="'.$match[1].'"');
        }
    }
    expect($html)->toContain('<script data-page="app" type="application/json">');
});

it('exposes the CSP nonce in a meta tag for runtime-injected styles', function () {
    $response = loggedInDashboard();
    preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $header);
    preg_match('/<meta name="csp-nonce" content="([^"]+)"/', $response->getContent(), $meta);

    expect($meta[1] ?? '')->not->toBe('')->toBe($header[1] ?? null);
});

it('uses a fresh nonce for every response', function () {
    $nonce = fn () => $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($nonce())->not->toBe($nonce());
});

it('sends HSTS only in production', function () {
    $this->get(route('login'))->assertHeaderMissing('Strict-Transport-Security');

    $this->app['env'] = 'production';
    $this->get(route('login'))->assertHeader('Strict-Transport-Security');
});

it('allows only same-origin service workers and manifests in the CSP', function () {
    $csp = (string) loggedInDashboard()->headers->get('Content-Security-Policy');

    expect($csp)
        ->toContain("worker-src 'self'")
        ->toContain("manifest-src 'self'");
});

it('links the web app manifest from the page', function () {
    expect(loggedInDashboard()->getContent())->toContain('<link rel="manifest" href="/build/manifest.webmanifest">');
});

<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('puts an absolute og:image url and no svg favicon in the app shell', function () {
    $html = $this->get(route('login'))->assertOk()->getContent();

    expect($html)->toContain('<meta property="og:image" content="'.url('/og-image.png').'">')
        ->and(url('/og-image.png'))->toStartWith('http')
        ->and($html)->toContain('og:image:width" content="1200"')
        ->and($html)->toContain('og:image:height" content="630"')
        ->and($html)->toContain('twitter:card" content="summary_large_image"')
        ->and($html)->not->toContain('favicon.svg')
        ->and($html)->toContain('/favicon.ico')
        ->and($html)->toContain('/apple-touch-icon.png');
});

it('ships the emblem image files', function (string $file) {
    expect(public_path($file))->toBeFile();
})->with([
    'og-image.png', 'favicon.ico', 'apple-touch-icon.png',
    'icons/icon-192.png', 'icons/icon-512.png', 'icons/icon-maskable-512.png',
    'icons/emblem-64.png', 'icons/emblem-192.png',
]);

it('no longer ships the old svg icons', function (string $file) {
    expect(public_path($file))->not->toBeFile();
})->with(['favicon.svg', 'icons/icon.svg']);

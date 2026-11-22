<?php

it('ships an Arabic RTL offline page with a retry button and no personal data', function () {
    $html = file_get_contents(public_path('offline.html'));

    expect($html)
        ->toContain('<html lang="ar" dir="rtl">')
        ->toContain('لا يوجد اتصال')
        ->toContain('إعادة المحاولة')
        ->not->toContain('<script>')
        ->not->toMatch('#https?://#');
});

it('ships every icon the manifest declares', function (string $icon) {
    expect(public_path("icons/{$icon}"))->toBeFile();
})->with(['icon-192.png', 'icon-512.png', 'icon-maskable-512.png']);

<?php

it('renders the welcome page in Arabic RTL', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('lang="ar"', false);
});

it('does not reference any external domain', function () {
    $html = $this->get('/')->getContent();

    expect($html)->not->toMatch('~https?://(?!localhost|127\.0\.0\.1)~');
});

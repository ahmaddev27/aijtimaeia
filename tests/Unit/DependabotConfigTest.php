<?php

beforeEach(function () {
    if (! is_file(base_path('.github/dependabot.yml'))) {
        $this->markTestSkipped('.github is not part of this image.');
    }
});

/** The dependency update config covers every ecosystem the project ships with, weekly and grouped (#317). */
it('updates actions, composer and npm weekly, with minor and patch updates grouped', function (string $ecosystem) {
    $text = (string) file_get_contents(base_path('.github/dependabot.yml'));
    $block = explode('- package-ecosystem: ', $text);
    $mine = collect($block)->first(fn (string $part) => str_starts_with($part, $ecosystem));

    expect($mine)->not->toBeNull()
        ->and($mine)->toContain('interval: weekly');

    if ($ecosystem !== 'github-actions') {
        expect($mine)->toContain('groups:')->toContain('- minor')->toContain('- patch');
    }
})->with(['github-actions', 'composer', 'npm']);

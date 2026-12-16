<?php

use App\Services\Pdf\LetterheadData;

function pictureOf(int $width, int $height): string
{
    ob_start();
    imagepng(imagecreatetruecolor($width, $height));

    return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
}

it('keeps the proportions of the picture inside the text width and the height', function (int $width, int $height, int $textWidth, float $widthMm, float $heightMm) {
    $letterhead = LetterheadData::picture(pictureOf($width, $height), $textWidth, 45);

    expect($letterhead->widthMm)->toBe($widthMm)
        ->and($letterhead->heightMm)->toBe($heightMm)
        ->and($letterhead->image)->not->toBeNull();
})->with([
    'a wide banner fills the width on A4' => [500, 100, 170, 170.0, 34.0],
    'the same banner on A5' => [500, 100, 108, 108.0, 21.6],
    'a square logo stops at the height' => [100, 100, 170, 45.0, 45.0],
]);

it('keeps the blank space when the picture cannot be read', function () {
    $letterhead = LetterheadData::picture('data:image/png;base64,AAAA', 170, 45);

    expect($letterhead->image)->toBeNull()
        ->and($letterhead->heightMm)->toBe(45.0);
});

<?php

use App\Enums\SearchType;
use App\Services\Search\SearchQueryClassifier;

function classify(?string $input): array
{
    $query = (new SearchQueryClassifier)->classify($input);

    return [$query->type, $query->value];
}

it('treats nine digits as a national id, even when they start with 05', function (string $input, string $value) {
    expect(classify($input))->toBe([SearchType::NationalId, $value]);
})->with([
    ['123456789', '123456789'],
    ['059123456', '059123456'],
    ['١٢٣ ٤٥٦ ٧٨٩', '123456789'],
    ['123,456,789', '123456789'],
]);

it('treats ten digits starting with 05 as a full phone', function () {
    expect(classify('0591234567'))->toBe([SearchType::PhoneFull, '0591234567']) // @fake-pii
        ->and(classify('٠٥٩ ١٢٣ ٤٥٦٧'))->toBe([SearchType::PhoneFull, '0591234567']); // @fake-pii
});

it('treats three to eight digits starting with 05 as a phone prefix', function (string $input) {
    expect(classify($input)[0])->toBe(SearchType::PhonePrefix);
})->with(['059', '0591', '05912345', '05912345 ']);

it('rejects any other digits', function (string $input) {
    expect(classify($input)[0])->toBe(SearchType::InvalidNumber);
})->with(['1', '12', '123', '12345678', '1234567890', '12345678901', '0', '05']);

it('treats text as a name and normalises it', function () {
    expect(classify('عبد الرحمن أحمد'))->toBe([SearchType::Name, 'عبدالرحمن احمد'])
        ->and(classify('محمد 2'))->toBe([SearchType::Name, 'محمد 2']);
});

it('rejects names shorter than two letters after normalisation', function (string $input) {
    expect(classify($input)[0])->toBe(SearchType::NameTooShort);
})->with(['ع', '+', '"-"', 'أ ء']);

it('returns none for empty input', function (?string $input) {
    expect(classify($input)[0])->toBe(SearchType::None);
})->with([null, '', '   ', ',,']);

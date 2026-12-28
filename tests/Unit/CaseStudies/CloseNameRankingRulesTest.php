<?php

use App\Models\Person;
use App\Services\CaseStudies\CloseNameRankingRules;
use App\Services\Search\CloseNameQuery;
use App\Services\SheetCheck\SheetNameMatcher;
use App\Support\ArabicNormalizer;

/** @return list<array{name: string, same: bool}> */
function rankedCloseNames(string $typed, string ...$names): array
{
    $people = array_map(fn (string $name, int $at): Person => (new Person)->forceFill([
        'id' => $at + 1, 'full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name),
    ]), $names, array_keys($names));
    $rules = new CloseNameRankingRules(new SheetNameMatcher);

    return array_map(
        fn (array $row): array => ['name' => $row['person']->full_name, 'same' => $row['same']],
        $rules->closest(ArabicNormalizer::forSearch($typed), $people),
    );
}

it('calls a hamza or a space difference the same name and puts it first', function () {
    expect(rankedCloseNames('احمد عبد الله التجريبي', 'أحمد عبدالله التجريبي'))
        ->toBe([['name' => 'أحمد عبدالله التجريبي', 'same' => true]])
        ->and(rankedCloseNames('محمد سالم التجريبي', 'محمود سالم التجريبي', 'محمد سالم التجريبي'))
        ->toBe([['name' => 'محمد سالم التجريبي', 'same' => true], ['name' => 'محمود سالم التجريبي', 'same' => false]]);
});

it('keeps a name with a missing middle word, a missing letter or a half written last word', function (string $typed) {
    expect(rankedCloseNames($typed, 'محمود سالم فارس التمثيلي'))->toHaveCount(1);
})->with([
    'missing middle word' => ['محمود سالم التمثيلي'],
    'missing letter' => ['محمود سالم فارس التمثلي'],
    'half written last word' => ['محمود سالم فارس التم'],
]);

it('drops a name that shares only some words', function () {
    expect(rankedCloseNames('محمود سالم التجريبي', 'محمود فارس التمثيلي'))->toBe([]);
});

it('returns at most eight names', function () {
    expect(rankedCloseNames('محمود سالم', ...array_fill(0, 12, 'محمود سالم')))->toHaveCount(8);
});

it('searches only from two whole words of two letters', function (string $typed, bool $searchable) {
    $rules = new CloseNameRankingRules(new SheetNameMatcher);

    expect($rules->searchable(ArabicNormalizer::forSearch($typed)))->toBe($searchable);
})->with([['محمود', false], ['محمود س', false], ['محمود سا', true]]);

it('asks for every word first, then for the start of one, then for any two', function () {
    $tiers = (new CloseNameQuery(new SheetNameMatcher))->tiers('محمد سالم التجريبي');

    expect($tiers)->toHaveCount(3)
        ->and($tiers[0])->toContain('محمد*')->toContain('سالم*')->toContain('التجريبي*')
        ->and($tiers[1])->toContain('+(مح* ابومح*)')->toContain('التج*')
        ->and($tiers[2])->toStartWith('(+(');
});

it('builds no expression from words the index does not hold', function () {
    expect((new CloseNameQuery(new SheetNameMatcher))->tiers('من عن'))->toBe([]);
});

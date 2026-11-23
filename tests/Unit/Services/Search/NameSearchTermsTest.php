<?php

use App\Services\Search\NameSearchTerms;

it('puts long words in the fulltext expression and short ones in LIKE', function () {
    $terms = NameSearchTerms::fromNormalized('محمد عز احمد');

    expect($terms->fulltext)->toBe('+محمد* +احمد*')->and($terms->likeWords)->toBe(['عز']);
});

it('uses LIKE alone when every word is short', function () {
    $terms = NameSearchTerms::fromNormalized('عز');

    expect($terms->fulltext)->toBeNull()->and($terms->likeWords)->toBe(['عز']);
});

it('strips boolean mode operators from every word', function () {
    $terms = NameSearchTerms::fromNormalized('+محمد* -احمد ("علي") ~@<>');

    expect($terms->fulltext)->toBe('+محمد* +احمد* +علي*')->and($terms->likeWords)->toBe([]);
});

it('escapes LIKE wildcards and anchors on word starts', function () {
    expect(NameSearchTerms::likePatterns('a%_'))->toBe(['a\%\_%', '% a\%\_%']);
});

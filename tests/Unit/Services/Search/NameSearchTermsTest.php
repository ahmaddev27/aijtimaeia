<?php

use App\Services\Search\NameSearchTerms;

it('puts long words in the fulltext expression and short ones in LIKE', function () {
    $terms = NameSearchTerms::fromNormalized('محمد عز احمد');

    expect($terms->fulltext)->toBe('+(محمد* ابومحمد*) +(احمد* ابواحمد*)')->and($terms->likeWords)->toBe(['عز']);
});

it('uses LIKE alone when every word is short', function () {
    $terms = NameSearchTerms::fromNormalized('عز');

    expect($terms->fulltext)->toBeNull()->and($terms->likeWords)->toBe(['عز']);
});

it('strips boolean mode operators from every word', function () {
    $terms = NameSearchTerms::fromNormalized('+محمد* -احمد ("علي") ~@<>');

    expect($terms->fulltext)->toBe('+(محمد* ابومحمد*) +(احمد* ابواحمد*) +(علي* ابوعلي*)')->and($terms->likeWords)->toBe([]);
});

it('escapes LIKE wildcards and anchors on word starts', function () {
    expect(NameSearchTerms::likePatterns('a%_'))->toBe(['a\%\_%', '% a\%\_%', 'ابوa\%\_%', '% ابوa\%\_%']);
});

it('builds the boolean expression for a first name and a family name', function () {
    expect(NameSearchTerms::fromNormalized('احمد جبر')->fulltext)->toBe('+(احمد* ابواحمد*) +(جبر* ابوجبر*)');
});

it('also tries the joined «عبد» form for a word starting with ال', function () {
    expect(NameSearchTerms::fromNormalized('احمد الرحيم')->fulltext)
        ->toBe('+(احمد* ابواحمد*) +(الرحيم* عبدالرحيم* ابوالرحيم*)');
});

it('keeps a word that already starts with ابو or عبد as it is', function () {
    expect(NameSearchTerms::fromNormalized('احمد ابوجبر عبدالله')->fulltext)
        ->toBe('+(احمد* ابواحمد*) +ابوجبر* +عبدالله*');
});

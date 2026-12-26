<?php

use App\Enums\SheetNameRelation;
use App\Services\SheetCheck\SheetRelatedPeople;

it('keeps the ten closest registry people of a name and counts the rest', function () {
    $related = new SheetRelatedPeople;
    foreach (range(1, 12) as $id) {
        $related->addNear('محمد النجار', "p:{$id}", SheetNameRelation::FirstLast, false);
    }
    $related->addNear('محمد النجار', 'p:13', SheetNameRelation::Spelling, false);
    $related->addNear('محمد النجار', 'e:1', SheetNameRelation::FirstLast, false);
    $related->add('محمد النجار', 'p:14');

    expect($related->refs())->toBe([
        'محمد النجار' => ['e:1', 'p:14', 'p:13', 'p:1', 'p:2', 'p:3', 'p:4', 'p:5', 'p:6', 'p:7', 'p:8', 'p:9'],
    ])->and($related->more())->toBe(['محمد النجار' => 3]);
});

it('keeps the people whose own name it may be before every relative', function () {
    $related = new SheetRelatedPeople;
    foreach (range(1, 10) as $id) {
        $related->addNear('محمد النجار', "p:{$id}", SheetNameRelation::SameWords, false);
    }
    $related->addNear('محمد النجار', 'p:11', SheetNameRelation::Contained, true);
    $related->addNear('محمد النجار', 'p:12', SheetNameRelation::Spelling, true);

    expect($related->refs())->toBe([
        'محمد النجار' => ['p:12', 'p:11', 'p:1', 'p:2', 'p:3', 'p:4', 'p:5', 'p:6', 'p:7', 'p:8'],
    ])->and($related->more())->toBe(['محمد النجار' => 2]);
});

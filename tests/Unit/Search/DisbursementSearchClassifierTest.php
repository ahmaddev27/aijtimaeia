<?php

use App\Enums\DisbursementSearchKind;
use App\Services\Search\DisbursementSearchClassifier;
use App\Services\Search\DisbursementSearchQuery;
use App\Services\Search\SearchQueryClassifier;
use Tests\Support\FakeNationalId;

function classifyApproval(?string $input): DisbursementSearchQuery
{
    return (new DisbursementSearchClassifier(new SearchQueryClassifier))->classify($input);
}

it('reads outgoing numbers', function (string $input) {
    expect(classifyApproval($input)->kind)->toBe(DisbursementSearchKind::OutgoingNumber);
})->with(['bare' => '15', 'with year' => '15/2026', 'hindi' => '١٥', 'spaced' => ' 15 / 2026 ', 'eight digits' => '12345678']);

it('reads nine digits as a national id', function () {
    $id = FakeNationalId::withChecksum();
    $query = classifyApproval($id);

    expect($query->kind)->toBe(DisbursementSearchKind::NationalId)
        ->and($query->person?->value)->toBe($id)
        ->and(classifyApproval(substr($id, 0, 3).' '.substr($id, 3))->kind)->toBe(DisbursementSearchKind::NationalId);
});

it('reads text as a name and normalises it', function () {
    $query = classifyApproval('أحمد  جبر');

    expect($query->kind)->toBe(DisbursementSearchKind::Name)->and($query->person?->value)->toBe('احمد جبر');
});

it('rejects other digit runs and one-letter names with a message key', function (string $input, string $key) {
    $query = classifyApproval($input);

    expect($query->kind)->toBe(DisbursementSearchKind::Invalid)->and($query->errorKey)->toBe($key);
})->with([['1234567890123', 'bad_digits'], ['ا', 'name_too_short']]);

it('reads an empty box as no search', function (?string $input) {
    expect(classifyApproval($input)->kind)->toBe(DisbursementSearchKind::None);
})->with([[null], [''], ['   ']]);

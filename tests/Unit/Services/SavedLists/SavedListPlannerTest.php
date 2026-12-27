<?php

use App\Models\SavedListRow;
use App\Repositories\Contracts\SavedListRepository;
use App\Services\SavedLists\SavedListPlanner;
use App\Services\SheetCheck\SheetRow;
use Tests\Support\SheetRules;

beforeEach(function () {
    $this->mock(SavedListRepository::class);
});

it('cuts every long text to its column and names the columns that lost something', function () {
    $long = str_repeat('ا', 300);
    $row = new SheetRow(7, null, $long, $long, null, $long, SheetRow::ID_UNUSABLE, phoneText: $long, taskText: $long, sectorText: $long);

    $values = app(SavedListPlanner::class)->cut($row);

    expect(mb_strlen($values['name']))->toBe(190)
        ->and(mb_strlen($values['search_name']))->toBe(255)
        ->and(mb_strlen($values['national_id_text']))->toBe(40)
        ->and(mb_strlen($values['phone_text']))->toBe(60)
        ->and(mb_strlen($values['task_text']))->toBe(150)
        ->and(mb_strlen($values['sector_text']))->toBe(100)
        ->and($values['cut_fields'])->toContain('name', 'search_name', 'national_id_text', 'phone_text', 'task_text', 'sector_text')
        ->and($values['cut_fields'])->toHaveCount(6);
});

it('keeps a short row as it is', function () {
    $values = app(SavedListPlanner::class)->cut(SheetRules::row(3, 'نادر بسام الطويل', null, ['date' => '2024-05-01']));

    expect($values['row_number'])->toBe(3)
        ->and($values['name'])->toBe('نادر بسام الطويل')
        ->and($values['event_date'])->toBe('2024-05-01')
        ->and($values['national_id'])->toBeNull()
        ->and($values['cut_fields'])->toBeNull();
});

it('reads a saved row again with the state of its ID', function () {
    $stored = new SavedListRow([
        'row_number' => 4,
        'name' => 'نادر بسام الطويل',
        'national_id_text' => '900000001', // @fake-pii
        'event_date' => '2024-05-01',
    ]);

    $row = app(SavedListPlanner::class)->storedRow($stored);

    expect($row->row)->toBe(4)
        ->and($row->idState)->toBe(SheetRow::ID_VALID)
        ->and($row->key)->not->toBe('')
        ->and($row->date)->toBe('2024-05-01')
        ->and($row->governorateId)->toBeNull();
});

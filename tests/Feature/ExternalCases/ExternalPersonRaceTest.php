<?php

use App\Enums\IdStatus;
use App\Models\ExternalPerson;
use App\Models\Governorate;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Repositories\Eloquent\EloquentExternalPersonRepository;
use App\Services\ExternalCases\ExternalPersonUpsertService;
use App\Services\ExternalCases\NewExternalCase;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ExternalCaseHelpers as Ext;

uses(RefreshDatabase::class);

/** A repository whose first lookup finds nobody, as when a simultaneous request has not committed its insert yet. */
function racingExternalPersonRepository(bool $winnerVisibleAfterwards): ExternalPersonRepository
{
    return new class($winnerVisibleAfterwards) extends EloquentExternalPersonRepository
    {
        private int $lookups = 0;

        public function __construct(private readonly bool $winnerVisibleAfterwards) {}

        public function lockByNationalId(string $nationalId): ?ExternalPerson
        {
            return ++$this->lookups === 1 || ! $this->winnerVisibleAfterwards ? null : parent::lockByNationalId($nationalId);
        }
    };
}

function raceInput(Governorate $governorate, string $nationalId): NewExternalCase
{
    $payload = Ext::payload($governorate, ['national_id' => $nationalId]);

    return new NewExternalCase($nationalId, IdStatus::Valid, $payload['person'], []);
}

it('updates the person a simultaneous request inserted first instead of failing with a server error', function () {
    $governorate = Governorate::factory()->create();
    $winner = ExternalPerson::factory()->create(['governorate_id' => $governorate->id]);
    app()->instance(ExternalPersonRepository::class, racingExternalPersonRepository(true));
    $user = Ext::clerk($governorate);

    $person = app(ExternalPersonUpsertService::class)->upsert(raceInput($governorate, $winner->national_id), $user);

    expect($person->getKey())->toBe($winner->getKey())
        ->and($person->full_name)->toBe('اسم تجريبي للشخص')
        ->and(ExternalPerson::withTrashed()->count())->toBe(1);
});

it('rethrows the violation when the winning row cannot be found again', function () {
    $governorate = Governorate::factory()->create();
    $winner = ExternalPerson::factory()->create(['governorate_id' => $governorate->id]);
    app()->instance(ExternalPersonRepository::class, racingExternalPersonRepository(false));

    expect(fn () => app(ExternalPersonUpsertService::class)->upsert(raceInput($governorate, $winner->national_id), Ext::clerk($governorate)))
        ->toThrow(UniqueConstraintViolationException::class);
});

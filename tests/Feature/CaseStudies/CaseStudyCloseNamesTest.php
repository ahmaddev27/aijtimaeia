<?php

use App\Models\Person;
use App\Models\User;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Services\Search\CloseNameQuery;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Support\CaseStudyFormInput;
use Tests\Support\CommittedData;

// InnoDB FULLTEXT only sees committed rows, so the name searches cannot run inside a rolled-back transaction.
uses(DatabaseTruncation::class);

beforeEach(fn () => CommittedData::track());
afterAll(fn () => CommittedData::purge());

function closeNameAsker(): User
{
    return CaseStudyFormInput::user(['case_studies.create']);
}

it('finds a stored name that differs by one letter, with what the id lookup shows', function () {
    $person = Person::factory()->create(['full_name' => 'محمود سالم التجريبي']);
    Person::factory()->create(['full_name' => 'فارس نبيل التمثيلي']);

    $this->actingAs(closeNameAsker())
        ->postJson(route('case-studies.close-names'), ['name' => 'محمد سالم التجريبي'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonCount(1, 'names')
        ->assertJsonPath('names.0.id', $person->id)
        ->assertJsonPath('names.0.relation', 'close')
        ->assertJsonPath('names.0.national_id', $person->national_id)
        ->assertJsonPath('names.0.phone_primary', $person->phone_primary);
});

it('finds the person although one word is misspelt', function (string $typed) {
    $person = Person::factory()->create(['full_name' => 'أسامة عبدالله التمثيلي']);

    $this->actingAs(closeNameAsker())
        ->postJson(route('case-studies.close-names'), ['name' => $typed])
        ->assertOk()
        ->assertJsonPath('names.0.id', $person->id);
})->with([
    'hamza and a split compound' => ['اسامه عبد الله التمثيلي'],
    'last word, two words typed' => ['أسامة التمثلي'],
    'middle word' => ['أسامة عبدالاله التمثيلي'],
]);

it('keeps the typed name, then the names it starts, when the candidates are cut', function () {
    Person::factory()->create(['full_name' => 'محمود سالم فارس التجريبي']);
    $longer = Person::factory()->create(['full_name' => 'محمود سالم التجريبي الثاني']);
    $exact = Person::factory()->create(['full_name' => 'محمود سالم التجريبي']);

    $typed = ArabicNormalizer::forSearch($exact->full_name);
    $expression = app(CloseNameQuery::class)->tiers($typed)[0];
    $found = app(PersonSearchRepository::class)->closeNameCandidates($expression, $typed, 2);

    expect(array_map(fn (Person $person): int => $person->id, $found))->toBe([$exact->id, $longer->id]);
});

it('leaves out deleted people and answers nothing for a single word', function () {
    Person::factory()->create(['full_name' => 'محمود سالم التجريبي'])->delete();
    $asker = closeNameAsker();

    $this->actingAs($asker)->postJson(route('case-studies.close-names'), ['name' => 'محمود سالم التجريبي'])
        ->assertOk()->assertExactJson(['names' => []]);
    $this->actingAs($asker)->postJson(route('case-studies.close-names'), ['name' => 'محمود'])
        ->assertOk()->assertExactJson(['names' => []]);
});

it('requires a name of at most 190 characters', function (array $body) {
    $this->actingAs(closeNameAsker())->postJson(route('case-studies.close-names'), $body)
        ->assertUnprocessable()->assertJsonValidationErrors('name');
})->with([[[]], [['name' => str_repeat('ا', 191)]]]);

it('limits the close names to 90 a minute per user', function () {
    $asker = closeNameAsker();

    foreach (range(1, 90) as $_) {
        $this->actingAs($asker)->postJson(route('case-studies.close-names'), ['name' => 'اسم'])->assertOk();
    }

    $this->actingAs($asker)->postJson(route('case-studies.close-names'), ['name' => 'اسم'])->assertStatus(429);
});

it('opens a chosen person by key even without a national id', function () {
    $person = Person::factory()->create(['national_id' => null, 'id_status' => 'missing']);
    $asker = closeNameAsker();

    $this->actingAs($asker)->postJson(route('case-studies.lookup-person'), ['person_id' => $person->id])
        ->assertOk()
        ->assertJsonPath('state', 'found')
        ->assertJsonPath('person.id', $person->id)
        ->assertJsonPath('person.national_id', null);
    $this->actingAs($asker)->postJson(route('case-studies.lookup-person'), ['person_id' => $person->id + 1000])
        ->assertNotFound();
});

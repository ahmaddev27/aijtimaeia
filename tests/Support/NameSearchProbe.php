<?php

namespace Tests\Support;

use App\Models\Person;
use App\Models\SourceRecord;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * Searches the way a user does, through the persons page, which reads rows. A bare `SELECT COUNT(*) ... MATCH` is
 * answered from the FULLTEXT index alone and counts stale entries, so it cannot prove a person is findable (#385).
 */
final class NameSearchProbe
{
    /** @var list<string> invented first names, one per person, so each person has a word no other person has */
    public const TOKENS = ['زياد', 'نادر', 'وسيم', 'فادي', 'رامز', 'بسام', 'عادل'];

    /** @return list<int> */
    public static function idsFor(TestCase $test, string $query): array
    {
        $viewer = User::factory()->create();
        Permission::findOrCreate('persons.view', 'web');
        $viewer->givePermissionTo('persons.view');

        $page = $test->actingAs($viewer)->get(route('persons.index', ['q' => $query]))->assertOk()->viewData('page');

        return array_map('intval', array_column($page['props']['results']['data'], 'id'));
    }

    public static function approvedName(int $index): string
    {
        return self::TOKENS[$index].' الصفار';
    }

    public static function otherSpelling(int $index): string
    {
        return self::TOKENS[$index].' الحداد';
    }

    /**
     * People whose approved name is approvedName() and whose imported rows hold otherSpelling(); the other-name
     * columns are still empty.
     *
     * @return list<Person>
     */
    public static function peopleWithOtherSpelling(int $count): array
    {
        $people = [];

        foreach (range(0, $count - 1) as $index) {
            $person = Person::factory()->create(['full_name' => self::approvedName($index)]);
            SourceRecord::factory()->create(['person_id' => $person->id, 'raw_data' => ['الاسم رباعي' => self::otherSpelling($index)]]);
            $people[] = $person;
        }

        return $people;
    }

    /**
     * Asserts, through the real search, that every person is found by the approved name and by the other spelling.
     *
     * @param  list<Person>  $people
     */
    public static function assertEveryoneFound(TestCase $test, array $people): void
    {
        foreach ($people as $index => $person) {
            expect(self::idsFor($test, self::approvedName($index)))->toContain($person->id);
            expect(self::idsFor($test, self::otherSpelling($index)))->toContain($person->id);
        }

        expect(self::idsFor($test, 'الحداد'))->toHaveCount(count($people));
    }
}

<?php

use App\Enums\DataReviewStatus;
use App\Enums\DataReviewType;
use App\Models\DataReview;
use App\Models\Person;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;

uses(RefreshDatabase::class);

beforeEach(function () {
    Permission::findOrCreate('data_review.manage', 'web');
    $this->reviewer = User::factory()->create()->givePermissionTo('data_review.manage');
});

/** @return list<list<mixed>> */
function reviewSheetRows(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'drx');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    unlink($path);

    return $rows;
}

it('answers 403 on the export without data_review.manage', function () {
    $this->actingAs(User::factory()->create())->get(route('admin.data-reviews.export'))->assertForbidden();
});

it('streams only the items matching the filters and logs the export', function () {
    $person = Person::factory()->create();
    DataReview::factory()->create(['person_id' => $person->id, 'type' => DataReviewType::PhoneConflict, 'field' => 'phone_primary']);
    DataReview::factory()->count(2)->create();
    DataReview::factory()->create(['status' => DataReviewStatus::Resolved]);

    $response = $this->actingAs($this->reviewer)->get(route('admin.data-reviews.export', ['type' => 'phone_conflict']));
    $content = $response->streamedContent();
    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and(substr($content, 0, 2))->toBe('PK');

    $rows = reviewSheetRows($content);
    // Table, filters and exporter lines, the column headings, then one row per matching item.
    expect($rows)->toHaveCount(4 + 1 + 1)
        ->and($rows[1][0])->toContain(DataReviewType::PhoneConflict->label())
        ->and(end($rows)[8])->toBe($person->full_name);

    $entry = Activity::query()->where('log_name', 'export')->sole();
    expect($entry->properties['rows'])->toBe(1)->and($entry->properties['table'])->toBe('data_reviews');
});

it('exports the open items when no filter is given', function () {
    DataReview::factory()->count(3)->create();
    DataReview::factory()->create(['status' => DataReviewStatus::Dismissed]);

    $content = $this->actingAs($this->reviewer)->get(route('admin.data-reviews.export'))->streamedContent();

    expect(reviewSheetRows($content))->toHaveCount(4 + 1 + 3);
});

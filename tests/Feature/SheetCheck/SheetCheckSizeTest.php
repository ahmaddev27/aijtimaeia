<?php

use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Services\SheetCheck\SheetFile;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

/** The i-th invented name: three words of twenty, so that the names share words as real lists do. */
function scSizeName(int $i): string
{
    $words = [
        'رامز', 'وسام', 'شادي', 'مازن', 'نزار', 'فراس', 'غيث', 'أوس', 'تيم', 'جود',
        'سراج', 'ضياء', 'قصي', 'لؤي', 'مجد', 'نبراس', 'هيثم', 'يزن', 'بهاء', 'إياد',
    ];

    return $words[intdiv($i, 400) % 20].' '.$words[intdiv($i, 20) % 20].' '.$words[$i % 20];
}

it('checks a list of the largest size with a number of statements that does not grow with its rows', function () {
    foreach (range(0, 199) as $i) {
        $name = scSizeName($i * 37);
        Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
    }

    $path = tempnam(sys_get_temp_dir(), 'sc-size');
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['الاسم']));

    foreach (range(0, SheetFile::MAX_PEOPLE - 1) as $i) {
        $writer->addRow(Row::fromValues([scSizeName($i)]));
    }

    $writer->close();

    $user = Form::user(['case_studies.view', 'persons.view']);
    $file = new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

    DB::enableQueryLog();
    $response = $this->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('sheet-check.check'), ['file' => $file])
        ->assertOk()
        ->assertJsonPath('summary.rows', SheetFile::MAX_PEOPLE);

    expect(count(DB::getQueryLog()))->toBeLessThan(40)
        ->and($response->json('summary.people'))->toBe(SheetFile::MAX_PEOPLE);
});

<?php

use App\Enums\SavedListLinkSource;
use App\Models\Person;
use App\Models\SavedList;
use App\Models\SavedListRow;
use App\Services\Lookups\LookupMapCache;
use App\Services\SheetCheck\SheetFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

/**
 * The i-th invented name. Every one of its three words comes from its own twenty, and two words of one twenty differ
 * in three letters, so no two names are near enough to be taken for one person and every row is new.
 */
function slSizeName(int $i): string
{
    $letters = mb_str_split('بتثجحخدذرزسشصضطظعغفق');
    $word = fn (int $index, string $end): string => str_repeat($letters[$index], 3).$end;

    return $word(intdiv($i, 400) % 20, 'ن').' '.$word(intdiv($i, 20) % 20, 'م').' '.$word($i % 20, 'ل');
}

function slSizeFile(): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sl-size');
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['الاسم']));

    foreach (range(0, SheetFile::MAX_PEOPLE - 1) as $i) {
        $writer->addRow(Row::fromValues([slSizeName($i)]));
    }

    $writer->close();

    return new UploadedFile($path, 'list.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/**
 * @param  Closure(): mixed  $request
 * @return array{seconds: float, peakMb: float, statements: int}
 */
function slSizeCost(Closure $request): array
{
    // Counted as they run: a query log of this size would itself fill the memory that is being measured.
    $statements = 0;
    DB::listen(function () use (&$statements): void {
        $statements++;
    });
    memory_reset_peak_usage();
    $baseline = memory_get_usage(true);
    $started = hrtime(true);

    $request();

    return [
        'seconds' => (hrtime(true) - $started) / 1e9,
        'peakMb' => (memory_get_peak_usage(true) - $baseline) / 1048576,
        'statements' => $statements,
    ];
}

it('saves a list of the largest size and adds all of it, each within the limits of one request', function () {
    Queue::fake();
    $user = Form::user(['persons.view', 'saved_lists.view', 'saved_lists.manage', 'persons.create', 'persons.update']);
    $upload = ['file' => slSizeFile()];
    $preview = $this->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route('saved-lists.preview'), $upload)
        ->assertOk()
        ->assertJsonPath('summary.missing', SheetFile::MAX_PEOPLE);

    $save = slSizeCost(fn () => $this->post(route('saved-lists.store'), [
        ...$upload,
        'name' => 'كشف كبير',
        'token' => $preview->json('token'),
        'file_sha256' => $preview->json('file_sha256'),
    ])->assertOk());

    expect($save['seconds'])->toBeLessThan(120.0)
        ->and($save['peakMb'])->toBeLessThan(200.0)
        ->and($save['statements'])->toBeLessThan(SheetFile::MAX_PEOPLE)
        ->and(Person::query()->count())->toBe(0);

    $list = SavedList::query()->sole();
    $add = slSizeCost(fn () => $this->post(route('saved-lists.add-missing', $list->id))->assertSessionHasNoErrors());

    expect($add['seconds'])->toBeLessThan(120.0)
        ->and($add['peakMb'])->toBeLessThan(200.0)
        ->and($add['statements'])->toBeLessThan(6 * SheetFile::MAX_PEOPLE)
        ->and(Person::query()->count())->toBe(SheetFile::MAX_PEOPLE)
        ->and(SavedListRow::query()->where('link_source', SavedListLinkSource::Added->value)->count())->toBe(SheetFile::MAX_PEOPLE);
});

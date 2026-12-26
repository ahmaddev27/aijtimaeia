<?php

use App\Enums\AuditEvent;
use App\Models\CaseStudy;
use App\Models\Person;
use App\Services\Lookups\LookupMapCache;
use App\Support\ArabicNormalizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Reader;
use OpenSpout\Writer\XLSX\Writer;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\CaseStudyFormInput as Form;

uses(RefreshDatabase::class);

beforeEach(fn () => app(LookupMapCache::class)->forgetAll());

/** A list of names only, as the offices send them. */
function scFlowFile(array $names): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'sc-flow');
    $writer = new Writer;
    $writer->openToFile($path);

    foreach (['الاسم', ...$names] as $name) {
        $writer->addRow(Row::fromValues([$name]));
    }

    $writer->close();

    return new UploadedFile($path, 'names.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
}

/** @return array<string, list<mixed>> the names in the file of each worksheet, by sheet name */
function scFlowNames(string $content): array
{
    $path = tempnam(sys_get_temp_dir(), 'sc-flow-read');
    file_put_contents($path, $content);
    $reader = new Reader;
    $reader->open($path);
    $names = [];

    foreach ($reader->getSheetIterator() as $sheet) {
        $names[$sheet->getName()] = [];
        foreach ($sheet->getRowIterator() as $index => $row) {
            $index === 1 || $names[$sheet->getName()][] = $row->toArray()[2];
        }
    }

    $reader->close();
    unlink($path);

    return $names;
}

function scFlowPerson(string $name): Person
{
    return Person::factory()->create(['full_name' => $name, 'search_name' => ArabicNormalizer::forSearch($name)]);
}

it('takes a list of names through review, choice and download', function () {
    $paid = scFlowPerson('رامي فادي الليموني');
    scFlowPerson('رامي فادي الليموني');
    scFlowPerson('ماهر وسيم البرتقالي');
    CaseStudy::factory()->disbursed()->create(['person_id' => $paid->id, 'person_snapshot' => ['full_name' => $paid->full_name]]);

    $user = Form::user(['case_studies.view', 'persons.view', 'case_studies.export']);
    $file = scFlowFile(['رامي فادي الليموني', 'ماهر وسيم البرتقالي', 'سلوى منير العنابي']);
    $send = fn (string $route, array $fields = []) => $this->actingAs($user)->withHeader('Accept', 'application/json')
        ->post(route($route), ['file' => $file, ...$fields]);

    $first = $send('sheet-check.check')->assertOk()
        ->assertJsonPath('summary.review', 1)
        ->assertJsonPath('summary.not_received', 1)
        ->assertJsonPath('summary.not_found', 1)
        ->assertJsonPath('rows.0.status', 'review');
    expect(array_column($first->json('rows.0.candidates'), 'ref'))->toContain('p:'.$paid->id);

    $chosen = [
        'file_sha256' => $first->json('file_sha256'),
        'choices' => json_encode([2 => ['ref' => 'p:'.$paid->id, 'token' => $first->json('rows.0.choice_token')]]),
    ];
    $send('sheet-check.check', $chosen)->assertOk()
        ->assertJsonPath('rows.0.status', 'received')
        ->assertJsonPath('rows.0.matched_by', 'choice')
        ->assertJsonPath('rows.0.choice', 'p:'.$paid->id)
        ->assertJsonPath('summary.review', 0);

    $names = scFlowNames($send('sheet-check.export', $chosen)->assertOk()->streamedContent());

    expect($names)->toBe([
        'استلم' => ['رامي فادي الليموني'],
        'لم يستلم' => ['ماهر وسيم البرتقالي', 'سلوى منير العنابي'],
    ])
        ->and(Activity::query()->where('event', AuditEvent::Checked->value)->count())->toBe(2)
        ->and(Activity::query()->where('event', AuditEvent::Exported->value)->count())->toBe(1);
});

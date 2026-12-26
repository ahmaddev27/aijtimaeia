<?php

use App\Enums\AuditLogName;
use App\Enums\CaseImportType;
use App\Enums\CaseStudyStatus;
use App\Enums\Currency;
use App\Models\CaseStudy;
use App\Models\Correspondence;
use App\Models\Governorate;
use App\Models\Person;
use App\Services\Budgets\BudgetMonth;
use App\Services\Budgets\BudgetPeriod;
use App\Services\Budgets\BudgetReportService;
use App\Services\Lookups\LookupMapCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\BudgetTestKit as Kit;
use Tests\Support\CaseImportWorkbook as Book;
use Tests\Support\CaseStudyFormInput as Form;
use Tests\Support\EditStudyKit as Edit;
use Tests\Support\FakeViteManifest;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
    FakeViteManifest::install();
    Kit::seedFunds();
    app(LookupMapCache::class)->forgetAll();
});
afterEach(function () {
    FakeViteManifest::remove();
    Book::cleanup();
});

/** What the monthly sheet shows as spent on a line in one month of 2026, in shekels. */
function sheetSpent(string $lineKey, int $month): string
{
    Cache::flush();
    $report = app(BudgetReportService::class)->report(new BudgetPeriod(new BudgetMonth(2026, $month), Currency::Ils));

    return collect($report['rows'])->firstWhere('key', $lineKey)['spent'] ?? '0.00';
}

it('walks a study from the form to a corrected payment and its letter, under the same number', function () {
    $this->travelTo(Edit::local('2026-12-05 09:00:00'));
    $governorate = Governorate::factory()->create();
    $person = Person::factory()->create(['gender' => null, 'marital_status' => null, 'governorate_id' => $governorate->id]);
    $clerk = Edit::editor([...Edit::MONEY, 'persons.view', 'case_studies.create', 'correspondences.view', 'correspondences.create']);
    $line = Kit::governorateLine($governorate->id)->key();
    $this->actingAs($clerk);

    $this->post(route('case-studies.store'), Form::body($person->id, ['full_name' => $person->full_name]))->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();
    $this->post(route('disbursements.approve', $study->id), ['amount' => '100', 'currency' => 'ILS'])->assertSessionHasNoErrors();
    $letter = Edit::letter($clerk, $study->fresh());
    $before = Edit::row($letter);
    expect(sheetSpent($line, 12))->toBe('100.00');

    $this->travelTo(Edit::local('2026-12-26 10:00:00'));
    $money = Edit::money($clerk, $study, ['amount' => '150', 'disbursed_on' => '2026-11-30']);
    Edit::save($clerk, $study, $money, ['case_description' => 'يعاني من مرض مزمن', 'family_size' => '8'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('case-studies.show', $study->id))
        ->assertSessionHas('status', __('case_studies.updated_letter', ['letter' => Edit::number($letter)]));

    $after = Edit::row($letter);
    expect(sheetSpent($line, 12))->toBe('0.00')
        ->and(sheetSpent($line, 11))->toBe('150.00')
        ->and($study->fresh()->status)->toBe(CaseStudyStatus::Disbursed)
        ->and($after['outgoing_number'])->toBe($before['outgoing_number'])
        ->and($after['letter_date'])->toBe($before['letter_date'])
        ->and($after['total_amount'])->toBe('150.00')
        ->and($after['reason'])->toBe('مرض مزمن')
        ->and(Edit::line($letter, $study)->amount)->toBe('150.00')
        ->and(Edit::updatedCount(AuditLogName::CaseStudy->value))->toBe(1)
        ->and(Edit::updatedCount(AuditLogName::Correspondence->value))->toBe(1);

    $this->get(route('case-studies.show', $study->id))->assertInertia(fn (Assert $page) => $page
        ->where('study.family_size', 8)
        ->where('study.disbursement.at', '30-11-2026')
        ->where('correspondence.letter.id', $letter->id));
    $this->get(route('correspondences.pdf', $letter->id))->assertOk();
});

it('corrects the amount and the month of an imported study and keeps its letter number', function () {
    $this->travelTo(Edit::local('2026-12-05 08:30:00'));
    $importer = Edit::editor([...Edit::MONEY, 'case_studies.import', 'case_studies.print', 'persons.create', 'correspondences.view', 'correspondences.create']);
    Book::governorate();
    $file = Book::upload([Book::row(Book::disbursedPerson())]);
    $this->actingAs($importer)->post(route('case-studies.import.store'), Book::storeFields($file, CaseImportType::Disbursed, '2026-12-05'))
        ->assertSessionHasNoErrors();
    $study = CaseStudy::query()->sole();
    $line = Kit::governorateLine((int) $study->governorate_id)->key();
    $this->travelTo(Edit::local('2026-12-05 09:10:00'));
    $letter = Edit::letter($importer, $study);
    $data = ['family_size' => '', 'housing_type' => '', 'case_description' => ''];

    Edit::save($importer, $study, Edit::money($importer, $study, ['amount' => '175']), $data)->assertSessionHasNoErrors();
    Edit::save($importer, $study, Edit::money($importer, $study, ['disbursed_on' => '2026-11-20']), $data)->assertSessionHasNoErrors();

    $fresh = Correspondence::query()->sole();
    expect(sheetSpent($line, 12))->toBe('0.00')
        ->and(sheetSpent($line, 11))->toBe('175.00')
        ->and($fresh->id)->toBe($letter->id)
        ->and($fresh->outgoing_number)->toBe($letter->outgoing_number)
        ->and($fresh->total_amount)->toBe('175.00');
    $this->actingAs($importer)->get(route('correspondences.index'))->assertOk();
    $this->get(route('correspondences.pdf', $letter->id))->assertOk();
});

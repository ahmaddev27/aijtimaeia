<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\MartyrLinkStatus;
use App\Models\Governorate;
use App\Models\Martyr;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FakeNationalId;
use Tests\Support\FakeViteManifest;
use Tests\Support\PublicMartyrKit as Kit;

uses(RefreshDatabase::class);

beforeEach(function () {
    FakeViteManifest::install();
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->governorate = Governorate::factory()->create();
    $this->staff = User::factory()->create()->givePermissionTo('martyrs.view', 'martyrs.manage');
    $this->actingAs($this->staff);
});

afterEach(fn () => FakeViteManifest::remove());

it('lists the records with their counts, filters and permissions', function () {
    Kit::martyr(['governorate_id' => $this->governorate->id]);
    Kit::martyr()->update(['link_status' => MartyrLinkStatus::Rejected]);

    $this->get(route('martyrs.index'))->assertOk()->assertInertia(fn ($page) => $page->component('martyrs/index')
        ->has('martyrs.data', 2)
        ->where('martyrs.total', 2)
        ->where('counts', ['open' => 1, 'pending' => 0, 'closed' => 0, 'rejected' => 1])
        ->where('can', ['manage' => true, 'export' => false])
        ->has('options.link_statuses', 4)
        ->where('public_url', fn (string $url) => str_ends_with($url, '/martyrs')));

    $this->get(route('martyrs.index', ['governorate_id' => $this->governorate->id, 'link_status' => 'open']))
        ->assertInertia(fn ($page) => $page->has('martyrs.data', 1)
            ->where('martyrs.data.0.governorate', $this->governorate->name)
            ->where('filters.governorate_id', (string) $this->governorate->id));
});

it('marks and lists the records whose national id is wrong or missing', function () {
    collect(range(1, 40))->each(fn () => Kit::martyr());
    $wrong = collect(range(1, 40))->map(fn () => Kit::martyr(['national_id' => FakeNationalId::withChecksum(false)])->id);
    $bad = [Kit::martyr(['national_id' => null])->id, Kit::martyr(['national_id' => '1234'])->id, ...$wrong]; // @fake-pii

    $this->get(route('martyrs.index', ['bad_id' => 1, 'per_page' => 100]))->assertOk()->assertInertia(fn ($page) => $page
        ->where('bad_id_count', 42)
        ->where('filters.bad_id', '1')
        ->where('martyrs.data', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all() === collect($bad)->sort()->values()->all()
            && collect($rows)->every(fn ($row) => $row['id_problem'] !== null)));

    $this->get(route('martyrs.show', $wrong->first()))
        ->assertInertia(fn ($page) => $page->where('martyr.id_problem', __('martyrs_admin.id_problems.wrong')));
    $this->get(route('martyrs.show', Kit::martyr()))->assertInertia(fn ($page) => $page->where('martyr.id_problem', null));
});

it('searches by name, by national id and by the phone of the agent', function () {
    $wanted = Kit::martyr(['full_name' => 'أحمد تجريبي الأول', 'agent_phone' => '0591111111']); // @fake-pii
    Kit::martyr(['full_name' => 'سعيد تجريبي الثاني', 'agent_phone' => '0562222222']); // @fake-pii

    foreach (['احمد', $wanted->national_id, '059111'] as $q) {
        $this->get(route('martyrs.index', ['q' => $q]))->assertInertia(fn ($page) => $page
            ->has('martyrs.data', 1)
            ->where('martyrs.data.0.id', $wanted->id));
    }
});

it('shows a record without a pending update and audits the view once', function () {
    $martyr = Kit::martyr(['import_note' => 'ملاحظة تجريبية']);

    $this->get(route('martyrs.show', $martyr))->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn ($page) => $page->component('martyrs/show')
            ->where('martyr.national_id', $martyr->national_id)
            ->where('martyr.import_note', 'ملاحظة تجريبية')
            ->has('martyr.sections', 5)
            ->where('pending', null)
            ->where('history', [])
            ->where('can.manage', true));
    $this->get(route('martyrs.show', $martyr))->assertOk();

    expect(Activity::query()->where('log_name', AuditLogName::Martyr->value)->where('event', AuditEvent::Viewed->value)->count())->toBe(1);
});

it('answers 404 for a record that does not exist', function () {
    $this->get(route('martyrs.show', 999999))->assertNotFound();
    $this->get(route('martyrs.edit', 999999))->assertNotFound();
});

it('lets a viewer read but not write', function () {
    $martyr = Kit::martyr();
    $this->actingAs(User::factory()->create()->givePermissionTo('martyrs.view'));

    $this->get(route('martyrs.show', $martyr))->assertOk()->assertInertia(fn ($page) => $page->where('can.manage', false));
    $this->get(route('martyrs.create'))->assertForbidden();
    $this->get(route('martyrs.edit', $martyr))->assertForbidden();
    $this->put(route('martyrs.update', $martyr), ['full_name' => 'اسم آخر'])->assertForbidden();
});

it('creates a partial record from the name alone', function () {
    $this->get(route('martyrs.create'))->assertOk()->assertInertia(fn ($page) => $page->component('martyrs/form')
        ->where('martyr', null)
        ->where('method', 'post')
        ->where('values.national_id', ''));

    $response = $this->post(route('martyrs.store'), ['full_name' => 'اسم تجريبي جديد']);

    $martyr = Martyr::query()->sole();
    $response->assertRedirect(route('martyrs.show', $martyr));
    expect($martyr)->national_id->toBeNull()->link_status->toBe(MartyrLinkStatus::Open)
        ->created_by->toBe($this->staff->id);
});

it('refuses a record without a name or with a national id already stored', function () {
    $other = Kit::martyr();

    $this->post(route('martyrs.store'), ['full_name' => '', 'national_id' => $other->national_id])
        ->assertSessionHasErrors(['full_name', 'national_id']);

    expect(Martyr::query()->count())->toBe(1);
});

it('edits every field and the relatives without moving the link status', function () {
    $martyr = Kit::martyr();
    $martyr->update(['link_status' => MartyrLinkStatus::Rejected]);
    $id = FakeNationalId::withChecksum();

    $this->get(route('martyrs.edit', $martyr))->assertOk()->assertInertia(fn ($page) => $page
        ->where('martyr.id', $martyr->id)
        ->where('method', 'put')
        ->where('values.full_name', $martyr->full_name));

    $this->put(route('martyrs.update', $martyr), [...Kit::form($this->governorate), 'national_id' => $id])
        ->assertRedirect(route('martyrs.show', $martyr));

    $saved = $martyr->fresh();
    expect($saved)->national_id->toBe($id)->salary->toBe('1500.00')->link_status->toBe(MartyrLinkStatus::Rejected)
        ->and($saved->spouses)->toHaveCount(1)
        ->and($saved->children)->toHaveCount(1);
});

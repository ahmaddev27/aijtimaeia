<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Enums\LookupType;
use App\Models\Committee;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRowPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

function presented(): array
{
    return app(AuditRowPresenter::class)->forScreen(Activity::query()->latest('id')->firstOrFail());
}

it('labels a lookup row, its fields and its values in Arabic', function () {
    $committee = Committee::query()->create(['name' => 'لجنة اختبار', 'name_normalized' => 'لجنه اختبار', 'is_active' => true]);
    app(AuditLogger::class)->created(AuditLogName::Lookup, $committee, ['type' => 'committee', 'name' => 'لجنة اختبار', 'is_active' => true]);

    $row = presented();

    expect($row['subject'])->toBe('لجنة #'.$committee->id)
        ->and($row['changes'])->toContain(
            ['field' => 'النوع', 'old' => '—', 'new' => LookupType::Committee->singularLabel()],
            ['field' => 'الاسم', 'old' => '—', 'new' => 'لجنة اختبار'],
            ['field' => 'مفعّل', 'old' => '—', 'new' => 'نعم'],
        );
});

it('labels a lookup update with yes and no', function () {
    $committee = Committee::query()->create(['name' => 'لجنة اختبار', 'name_normalized' => 'لجنه اختبار', 'is_active' => true]);
    app(AuditLogger::class)->updated(AuditLogName::Lookup, $committee, ['is_active' => true], ['is_active' => false]);

    expect(presented()['changes'])->toBe([['field' => 'مفعّل', 'old' => 'نعم', 'new' => 'لا']]);
});

it('labels a role row and its name field in Arabic', function () {
    $role = Role::create(['name' => 'دور اختبار', 'guard_name' => 'web']);
    app(AuditLogger::class)->updated(AuditLogName::Settings, $role, ['name' => 'قديم'], ['name' => 'جديد']);

    $row = presented();

    expect($row['subject'])->toBe('دور #'.$role->id)
        ->and($row['changes'])->toBe([['field' => 'الاسم', 'old' => 'قديم', 'new' => 'جديد']]);
});

it('never shows a class name or a raw field key for an audited model', function () {
    foreach (AuditSubjectType::cases() as $case) {
        expect($case->label())->not->toMatch('/[A-Za-z_]/');
    }

    $user = User::factory()->create();
    app(AuditLogger::class)->event(AuditLogName::User, AuditEvent::Updated, $user, ['reason' => 'x']);

    expect(presented()['details'])->toBe(['السبب: x']);
});

it('offers every audited object type in the filter', function () {
    expect(AuditSubjectType::fromModelClass(Role::class))->toBe(AuditSubjectType::Role)
        ->and(AuditSubjectType::fromModelClass(Committee::class))->toBe(AuditSubjectType::Committee);
});

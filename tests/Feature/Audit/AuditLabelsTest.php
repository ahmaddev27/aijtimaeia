<?php

use App\Enums\AuditEvent;
use App\Enums\AuditLogName;
use App\Enums\AuditSubjectType;
use App\Enums\LookupType;
use App\Enums\Permission;
use App\Enums\RoleName;
use App\Models\BudgetFund;
use App\Models\Committee;
use App\Models\DocumentSequence;
use App\Models\Setting;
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

it('finds every subject type again from its model class', function (AuditSubjectType $case) {
    expect(AuditSubjectType::fromModelClass($case->modelClass()))->toBe($case);
})->with(AuditSubjectType::cases());

it('presents a setting row with Arabic labels and header-mode values, and labels the correspondence recipient key', function () {
    $setting = Setting::query()->create(['key' => 'letter.header_mode', 'value' => '"image"']);
    app(AuditLogger::class)->updated(
        AuditLogName::Settings,
        $setting,
        ['letter.header_mode' => 'blank', 'letter.recipient_name' => 'أ'],
        ['letter.header_mode' => 'image', 'letter.recipient_name' => 'ب'],
    );

    $row = presented();

    expect($row['subject'])->toBe('إعداد #'.$setting->id)
        ->and($row['changes'])->toBe([
            ['field' => 'نمط ترويسة الكتاب', 'old' => 'فراغ للورق المطبوع مسبقاً', 'new' => 'صورة الترويسة'],
            ['field' => 'اسم المرسل إليه في المراسلة', 'old' => 'أ', 'new' => 'ب'],
        ]);
});

it('presents an outgoing-number counter row with an Arabic label', function () {
    $sequence = DocumentSequence::query()->create(['name' => 'outgoing', 'year' => 2026, 'last_number' => 8]);
    app(AuditLogger::class)->updated(AuditLogName::Settings, $sequence, ['next_outgoing_number' => 5], ['next_outgoing_number' => 9]);

    $row = presented();

    expect($row['subject'])->toBe('عدّاد الصادر #'.$sequence->id)
        ->and($row['changes'])->toBe([['field' => 'رقم الصادر التالي', 'old' => '5', 'new' => '9']]);
});

function detailsOf(array $properties): array
{
    app(AuditLogger::class)->event(AuditLogName::User, AuditEvent::Updated, User::factory()->create(), $properties);

    return presented()['details'];
}

it('shows the changed user fields by their Arabic names', function () {
    expect(detailsOf(['fields' => ['name', 'username']]))->toBe(['الحقول: الاسم، اسم المستخدم']);
});

it('shows roles by their Arabic names and keeps a custom role as typed', function () {
    expect(detailsOf(['roles' => ['data_entry', 'دور مخصص']]))->toBe(['الأدوار: '.RoleName::DataEntry->label().'، دور مخصص']);
});

it('shows granted permissions by their Arabic labels', function () {
    expect(detailsOf(['granted' => ['persons.view', 'audit.view']]))
        ->toBe(['صلاحيات أُضيفت: '.Permission::PersonsView->label().'، '.Permission::AuditView->label()]);
});

it('shows the fund of a payment by its name, also one that was switched off, and an unknown one by its number', function () {
    $fund = BudgetFund::query()->create(['name' => 'صندوق اختبار', 'sort_order' => 90, 'is_active' => false]);

    expect(detailsOf(['budget_fund_id' => $fund->id]))->toBe(['البند (الصندوق): صندوق اختبار'])
        ->and(detailsOf(['budget_fund_id' => $fund->id + 1000]))->toBe(['البند (الصندوق): '.($fund->id + 1000)]);
});

it('shows revoked permissions by their Arabic labels', function () {
    expect(detailsOf(['revoked' => ['users.manage']]))->toBe(['صلاحيات سُحبت: '.Permission::UsersManage->label()]);
});

it('shows the filter keys of an export by their Arabic names', function () {
    expect(detailsOf(['filter_keys' => ['governorate_id', 'from']]))->toBe(['الفلاتر المستخدمة: المحافظة، from']);
});

it('shows the exported columns by their Arabic names', function () {
    expect(detailsOf(['columns' => ['full_name', 'phone_primary']]))->toBe(['الأعمدة: الاسم، الجوال']);
});

it('shows a setting key by its Arabic name', function () {
    expect(detailsOf(['key' => 'letter.header_image']))->toBe(['المفتاح: صورة ترويسة الكتاب']);
});

it('shows the action of a setting in Arabic', function (string $action, string $label) {
    expect(detailsOf(['action' => $action]))->toBe(["الإجراء: $label"]);
})->with([['set', 'تعيين'], ['removed', 'إزالة']]);

it('shows text lengths as labelled numbers instead of JSON', function () {
    expect(detailsOf(['text_lengths' => ['q' => 4]]))->toBe(['أطوال النصوص: نص البحث: 4']);
});

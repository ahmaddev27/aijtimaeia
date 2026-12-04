<?php

use App\Services\Audit\AuditRowPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\DataCopyFixtures;

uses(RefreshDatabase::class);

it('shows a data copy entry with Arabic labels on the screen and in the audit export', function () {
    $user = DataCopyFixtures::copier();
    DataCopyFixtures::seedRegistry();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('admin.data-copy.excel'))->streamedContent();

    $entry = Activity::query()->where('log_name', 'export')->sole();
    $presenter = app(AuditRowPresenter::class);
    $details = implode("\n", $presenter->forScreen($entry)['details']);

    expect($details)->toContain('الجدول: نسخة من البيانات')
        ->toContain('الصيغة: Excel')
        ->toContain('عدد أفراد الهيكل: 3')
        ->toContain('عدد الأدوار التنظيمية: 2')
        ->and($presenter->forExport($entry)[5])->toBe(implode("\n", $presenter->forScreen($entry)['details']));
});

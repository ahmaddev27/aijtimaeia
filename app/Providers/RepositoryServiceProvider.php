<?php

namespace App\Providers;

use App\Repositories\Contracts\AuditLogRepository;
use App\Repositories\Contracts\BudgetFundRepository;
use App\Repositories\Contracts\CaseStudyEditRepository;
use App\Repositories\Contracts\CaseStudyImportRepository;
use App\Repositories\Contracts\CaseStudyListRepository;
use App\Repositories\Contracts\CaseStudyReportRepository;
use App\Repositories\Contracts\CaseStudyRepository;
use App\Repositories\Contracts\CorrespondenceRepository;
use App\Repositories\Contracts\CorrespondenceStudyRepository;
use App\Repositories\Contracts\CouncilMemberRepository;
use App\Repositories\Contracts\DashboardStatsRepository;
use App\Repositories\Contracts\DataCopyRepository;
use App\Repositories\Contracts\DataReviewRepository;
use App\Repositories\Contracts\DisbursementRepository;
use App\Repositories\Contracts\DocumentSequenceRepository;
use App\Repositories\Contracts\ExternalCaseBatchRepository;
use App\Repositories\Contracts\ExternalCaseListRepository;
use App\Repositories\Contracts\ExternalCaseRepository;
use App\Repositories\Contracts\ExternalPersonRepository;
use App\Repositories\Contracts\GovernorateBudgetRepository;
use App\Repositories\Contracts\GovernorateHomeRepository;
use App\Repositories\Contracts\GovernorateIntakeRepository;
use App\Repositories\Contracts\GovernorateLetterRepository;
use App\Repositories\Contracts\ImportExclusionRepository;
use App\Repositories\Contracts\IntakeQuotaRepository;
use App\Repositories\Contracts\IntakeTicketAuditRepository;
use App\Repositories\Contracts\IntakeTicketBatchRepository;
use App\Repositories\Contracts\IntakeTicketRepository;
use App\Repositories\Contracts\LookupRepository;
use App\Repositories\Contracts\MartyrRepository;
use App\Repositories\Contracts\MartyrUpdateRepository;
use App\Repositories\Contracts\MemberRequestRepository;
use App\Repositories\Contracts\PendingCaseStudyRepository;
use App\Repositories\Contracts\PersonDetailsRepository;
use App\Repositories\Contracts\PersonReportRepository;
use App\Repositories\Contracts\PersonRepository;
use App\Repositories\Contracts\PersonRoleRepository;
use App\Repositories\Contracts\PersonSearchRepository;
use App\Repositories\Contracts\RoleRepository;
use App\Repositories\Contracts\SavedListRepository;
use App\Repositories\Contracts\SettingsRepository;
use App\Repositories\Contracts\SheetCheckRepository;
use App\Repositories\Contracts\UserRepository;
use App\Repositories\Eloquent\EloquentAuditLogRepository;
use App\Repositories\Eloquent\EloquentBudgetFundRepository;
use App\Repositories\Eloquent\EloquentCaseStudyEditRepository;
use App\Repositories\Eloquent\EloquentCaseStudyImportRepository;
use App\Repositories\Eloquent\EloquentCaseStudyListRepository;
use App\Repositories\Eloquent\EloquentCaseStudyReportRepository;
use App\Repositories\Eloquent\EloquentCaseStudyRepository;
use App\Repositories\Eloquent\EloquentCorrespondenceRepository;
use App\Repositories\Eloquent\EloquentCorrespondenceStudyRepository;
use App\Repositories\Eloquent\EloquentCouncilMemberRepository;
use App\Repositories\Eloquent\EloquentDashboardStatsRepository;
use App\Repositories\Eloquent\EloquentDataCopyRepository;
use App\Repositories\Eloquent\EloquentDataReviewRepository;
use App\Repositories\Eloquent\EloquentDisbursementRepository;
use App\Repositories\Eloquent\EloquentDocumentSequenceRepository;
use App\Repositories\Eloquent\EloquentExternalCaseBatchRepository;
use App\Repositories\Eloquent\EloquentExternalCaseListRepository;
use App\Repositories\Eloquent\EloquentExternalCaseRepository;
use App\Repositories\Eloquent\EloquentExternalPersonRepository;
use App\Repositories\Eloquent\EloquentGovernorateBudgetRepository;
use App\Repositories\Eloquent\EloquentGovernorateHomeRepository;
use App\Repositories\Eloquent\EloquentGovernorateIntakeRepository;
use App\Repositories\Eloquent\EloquentGovernorateLetterRepository;
use App\Repositories\Eloquent\EloquentImportExclusionRepository;
use App\Repositories\Eloquent\EloquentIntakeQuotaRepository;
use App\Repositories\Eloquent\EloquentIntakeTicketAuditRepository;
use App\Repositories\Eloquent\EloquentIntakeTicketBatchRepository;
use App\Repositories\Eloquent\EloquentIntakeTicketRepository;
use App\Repositories\Eloquent\EloquentLookupRepository;
use App\Repositories\Eloquent\EloquentMartyrRepository;
use App\Repositories\Eloquent\EloquentMartyrUpdateRepository;
use App\Repositories\Eloquent\EloquentMemberRequestRepository;
use App\Repositories\Eloquent\EloquentPendingCaseStudyRepository;
use App\Repositories\Eloquent\EloquentPersonDetailsRepository;
use App\Repositories\Eloquent\EloquentPersonReportRepository;
use App\Repositories\Eloquent\EloquentPersonRepository;
use App\Repositories\Eloquent\EloquentPersonRoleRepository;
use App\Repositories\Eloquent\EloquentPersonSearchRepository;
use App\Repositories\Eloquent\EloquentRoleRepository;
use App\Repositories\Eloquent\EloquentSavedListRepository;
use App\Repositories\Eloquent\EloquentSettingsRepository;
use App\Repositories\Eloquent\EloquentSheetCheckRepository;
use App\Repositories\Eloquent\EloquentUserRepository;
use Illuminate\Support\ServiceProvider;

/**
 * Binds each repository contract to its Eloquent implementation.
 *
 * Add one `Contract::class => Implementation::class` line per repository.
 * tests/Arch/RepositoryBindingTest.php fails when a contract has no binding.
 */
class RepositoryServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public const BINDINGS = [
        UserRepository::class => EloquentUserRepository::class,
        DataCopyRepository::class => EloquentDataCopyRepository::class,
        RoleRepository::class => EloquentRoleRepository::class,
        AuditLogRepository::class => EloquentAuditLogRepository::class,
        PersonSearchRepository::class => EloquentPersonSearchRepository::class,
        DataReviewRepository::class => EloquentDataReviewRepository::class,
        PersonRepository::class => EloquentPersonRepository::class,
        PersonRoleRepository::class => EloquentPersonRoleRepository::class,
        ImportExclusionRepository::class => EloquentImportExclusionRepository::class,
        LookupRepository::class => EloquentLookupRepository::class,
        DocumentSequenceRepository::class => EloquentDocumentSequenceRepository::class,
        PersonDetailsRepository::class => EloquentPersonDetailsRepository::class,
        CaseStudyRepository::class => EloquentCaseStudyRepository::class,
        SettingsRepository::class => EloquentSettingsRepository::class,
        DashboardStatsRepository::class => EloquentDashboardStatsRepository::class,
        CaseStudyListRepository::class => EloquentCaseStudyListRepository::class,
        CaseStudyImportRepository::class => EloquentCaseStudyImportRepository::class,
        CaseStudyEditRepository::class => EloquentCaseStudyEditRepository::class,
        PersonReportRepository::class => EloquentPersonReportRepository::class,
        DisbursementRepository::class => EloquentDisbursementRepository::class,
        CaseStudyReportRepository::class => EloquentCaseStudyReportRepository::class,
        PendingCaseStudyRepository::class => EloquentPendingCaseStudyRepository::class,
        ExternalPersonRepository::class => EloquentExternalPersonRepository::class,
        ExternalCaseRepository::class => EloquentExternalCaseRepository::class,
        GovernorateBudgetRepository::class => EloquentGovernorateBudgetRepository::class,
        BudgetFundRepository::class => EloquentBudgetFundRepository::class,
        GovernorateIntakeRepository::class => EloquentGovernorateIntakeRepository::class,
        IntakeQuotaRepository::class => EloquentIntakeQuotaRepository::class,
        IntakeTicketAuditRepository::class => EloquentIntakeTicketAuditRepository::class,
        IntakeTicketBatchRepository::class => EloquentIntakeTicketBatchRepository::class,
        IntakeTicketRepository::class => EloquentIntakeTicketRepository::class,
        ExternalCaseBatchRepository::class => EloquentExternalCaseBatchRepository::class,
        ExternalCaseListRepository::class => EloquentExternalCaseListRepository::class,
        GovernorateHomeRepository::class => EloquentGovernorateHomeRepository::class,
        GovernorateLetterRepository::class => EloquentGovernorateLetterRepository::class,
        MemberRequestRepository::class => EloquentMemberRequestRepository::class,
        CorrespondenceRepository::class => EloquentCorrespondenceRepository::class,
        CorrespondenceStudyRepository::class => EloquentCorrespondenceStudyRepository::class,
        SheetCheckRepository::class => EloquentSheetCheckRepository::class,
        SavedListRepository::class => EloquentSavedListRepository::class,
        CouncilMemberRepository::class => EloquentCouncilMemberRepository::class,
        MartyrRepository::class => EloquentMartyrRepository::class,
        MartyrUpdateRepository::class => EloquentMartyrUpdateRepository::class,
    ];

    /** Contracts that remember an answer for one request, so every service of the request shares one instance. */
    private const SCOPED = [CorrespondenceRepository::class];

    public function register(): void
    {
        foreach (static::BINDINGS as $contract => $implementation) {
            in_array($contract, self::SCOPED, true)
                ? $this->app->scoped($contract, $implementation)
                : $this->app->bind($contract, $implementation);
        }
    }
}

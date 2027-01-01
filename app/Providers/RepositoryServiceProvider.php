<?php

namespace App\Providers;

use App\Repositories\Contracts\AccessProfileRepositoryInterface;
use App\Repositories\Contracts\AdminResultRepositoryInterface;
use App\Repositories\Contracts\CompetencyCriterionWeightRepositoryInterface;
use App\Repositories\Contracts\CompetencyRepositoryInterface;
use App\Repositories\Contracts\CriterionRepositoryInterface;
use App\Repositories\Contracts\CurrentJourneyCompetencyRepositoryInterface;
use App\Repositories\Contracts\DashboardRepositoryInterface;
use App\Repositories\Contracts\HigherEducationCourseRepositoryInterface;
use App\Repositories\Contracts\JourneyProfileRepositoryInterface;
use App\Repositories\Contracts\JourneyRepositoryInterface;
use App\Repositories\Contracts\PasswordResetTokenRepositoryInterface;
use App\Repositories\Contracts\PasswordRecoveryCodeRepositoryInterface;
use App\Repositories\Contracts\ProfessionalCertificationRepositoryInterface;
use App\Repositories\Contracts\ProfessionalExperienceRepositoryInterface;
use App\Repositories\Contracts\SubcriterionRepositoryInterface;
use App\Repositories\Contracts\SystemSummaryRepositoryInterface;
use App\Repositories\Contracts\TemplateExampleRepositoryInterface;
use App\Repositories\Contracts\UserRepositoryInterface;
use App\Repositories\Eloquent\AccessProfileRepository;
use App\Repositories\Eloquent\AdminResultRepository;
use App\Repositories\Eloquent\CompetencyCriterionWeightRepository;
use App\Repositories\Eloquent\CompetencyRepository;
use App\Repositories\Eloquent\CriterionRepository;
use App\Repositories\Eloquent\CurrentJourneyCompetencyRepository;
use App\Repositories\Eloquent\DashboardRepository;
use App\Repositories\Eloquent\HigherEducationCourseRepository;
use App\Repositories\Eloquent\JourneyProfileRepository;
use App\Repositories\Eloquent\JourneyRepository;
use App\Repositories\Eloquent\PasswordResetTokenRepository;
use App\Repositories\Eloquent\PasswordRecoveryCodeRepository;
use App\Repositories\Eloquent\ProfessionalCertificationRepository;
use App\Repositories\Eloquent\ProfessionalExperienceRepository;
use App\Repositories\Eloquent\SubcriterionRepository;
use App\Repositories\Eloquent\SystemSummaryRepository;
use App\Repositories\Eloquent\TemplateExampleRepository;
use App\Repositories\Eloquent\UserRepository;
use Illuminate\Support\ServiceProvider;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RepositoryServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AccessProfileRepositoryInterface::class, AccessProfileRepository::class);
        $this->app->bind(AdminResultRepositoryInterface::class, AdminResultRepository::class);
        $this->app->bind(CompetencyCriterionWeightRepositoryInterface::class, CompetencyCriterionWeightRepository::class);
        $this->app->bind(CompetencyRepositoryInterface::class, CompetencyRepository::class);
        $this->app->bind(CriterionRepositoryInterface::class, CriterionRepository::class);
        $this->app->bind(CurrentJourneyCompetencyRepositoryInterface::class, CurrentJourneyCompetencyRepository::class);
        $this->app->bind(DashboardRepositoryInterface::class, DashboardRepository::class);
        $this->app->bind(HigherEducationCourseRepositoryInterface::class, HigherEducationCourseRepository::class);
        $this->app->bind(JourneyProfileRepositoryInterface::class, JourneyProfileRepository::class);
        $this->app->bind(JourneyRepositoryInterface::class, JourneyRepository::class);
        $this->app->bind(ProfessionalExperienceRepositoryInterface::class, ProfessionalExperienceRepository::class);
        $this->app->bind(ProfessionalCertificationRepositoryInterface::class, ProfessionalCertificationRepository::class);
        $this->app->bind(PasswordResetTokenRepositoryInterface::class, PasswordResetTokenRepository::class);
        $this->app->bind(PasswordRecoveryCodeRepositoryInterface::class, PasswordRecoveryCodeRepository::class);
        $this->app->bind(SubcriterionRepositoryInterface::class, SubcriterionRepository::class);
        $this->app->bind(SystemSummaryRepositoryInterface::class, SystemSummaryRepository::class);
        $this->app->bind(TemplateExampleRepositoryInterface::class, TemplateExampleRepository::class);
        $this->app->bind(UserRepositoryInterface::class, UserRepository::class);
    }
}

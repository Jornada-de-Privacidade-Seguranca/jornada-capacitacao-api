<?php

use App\Http\Controllers\Api\AccessProfileController;
use App\Http\Controllers\Api\AdminResultController;
use App\Http\Controllers\Api\AuthenticatedUserController;
use App\Http\Controllers\Api\CertificationOptionController;
use App\Http\Controllers\Api\CsrfTokenController;
use App\Http\Controllers\Api\CurrentJourneyCompetencyController;
use App\Http\Controllers\Api\CurrentJourneyCoursesController;
use App\Http\Controllers\Api\CurrentJourneyGeneralDataController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\JourneyAnswersController;
use App\Http\Controllers\Api\JourneyCancellationController;
use App\Http\Controllers\Api\JourneyCertificationController;
use App\Http\Controllers\Api\JourneyCertificationsController;
use App\Http\Controllers\Api\JourneyCompetenciesController;
use App\Http\Controllers\Api\JourneyCourseOptionsController;
use App\Http\Controllers\Api\JourneyCoursesController;
use App\Http\Controllers\Api\JourneyFinalizationController;
use App\Http\Controllers\Api\JourneyProfileController;
use App\Http\Controllers\Api\JourneyProfileSelectionController;
use App\Http\Controllers\Api\JourneyResultPdfController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\LogoutController;
use App\Http\Controllers\Api\SystemSummaryController;
use App\Http\Controllers\Api\TemplateExampleController;
use App\Http\Controllers\Api\UserAccountAdministrationController;
use App\Http\Controllers\Api\UserInvitationController;
use App\Http\Controllers\Api\UserJourneyController;
use App\Http\Controllers\Api\UserManagementController;
use App\Http\Controllers\Api\UserPasswordResetController;
use App\Http\Controllers\Api\UserRegistrationController;
use App\Http\Middleware\AuthenticateSessionUser;
use App\Http\Middleware\ValidateSessionCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;

Route::post('/auth/register', UserRegistrationController::class)->middleware('throttle:registration');
Route::post('/auth/invitations/validate', [UserInvitationController::class, 'validate'])
    ->middleware('throttle:invitation-token');
Route::post('/auth/invitations/complete', [UserInvitationController::class, 'complete'])
    ->middleware('throttle:invitation-completion');
Route::post('/auth/password-reset/request', [UserPasswordResetController::class, 'request'])
    ->middleware('throttle:password-reset-request');
Route::post('/auth/password-reset/complete', [UserPasswordResetController::class, 'complete'])
    ->middleware('throttle:password-reset-completion');

// Rota temporaria de teste/scaffold do projeto.
// Quando o projeto nao precisar mais demonstrar o contrato padrao, remova este exemplo.
Route::get('/template-example', TemplateExampleController::class);

// Rota de autenticacao de usuario
Route::middleware([StartSession::class, ValidateSessionCsrfToken::class])->group(function (): void {
    Route::get('/auth/csrf-token', CsrfTokenController::class);
    Route::post('/auth/login', LoginController::class)->middleware('throttle:login');

    Route::middleware(AuthenticateSessionUser::class)->group(function (): void {
        Route::get('/system-summary', SystemSummaryController::class)
            ->middleware('permission:system.view');
        Route::get('/me', AuthenticatedUserController::class);
        Route::patch('/me', [AuthenticatedUserController::class, 'update']);
        Route::get('/admin/users/pending-activation', [UserAccountAdministrationController::class, 'pending'])
            ->middleware('permission:users.view');
        Route::post('/admin/users/{user}/activate', [UserAccountAdministrationController::class, 'activate'])
            ->middleware('permission:users.deactivate');
        Route::post('/admin/users/{user}/deactivate', [UserAccountAdministrationController::class, 'deactivate'])
            ->middleware('permission:users.deactivate');
        Route::post('/admin/user-invitations', [UserInvitationController::class, 'store'])
            ->middleware('permission:users.register')
            ->middleware('throttle:user-invitation');
        Route::get('/admin/results', [AdminResultController::class, 'index'])
            ->middleware('permission:results.view_all');
        Route::get('/admin/results/metrics', [AdminResultController::class, 'metrics'])
            ->middleware('permission:results.view_all');
        Route::get('/users/departments', [AdminResultController::class, 'departments'])
            ->middleware('permission:results.view_all');
        Route::get('/users/with-results', [AdminResultController::class, 'usersWithResults'])
            ->middleware('permission:results.view_all');
        Route::get('/access-profiles', [AccessProfileController::class, 'index'])
            ->middleware('permission:users.view');
        Route::get('/users', [UserManagementController::class, 'index'])
            ->middleware('permission:users.view');
        Route::get('/users/{user}', [UserManagementController::class, 'show'])
            ->whereNumber('user')
            ->middleware('permission:users.view');
        Route::patch('/users/{user}', [UserManagementController::class, 'update'])
            ->whereNumber('user')
            ->middleware('permission:users.manage');
        Route::delete('/users/{user}', [UserManagementController::class, 'destroy'])
            ->whereNumber('user')
            ->middleware('permission:users.manage');
        Route::put('/users/{user}/access-profile', [AccessProfileController::class, 'changeProfile'])
            ->whereNumber('user')
            ->middleware('permission:users.change_profile');
        Route::get('/users/{user}/access-profile-history', [AccessProfileController::class, 'history'])
            ->whereNumber('user')
            ->middleware('permission:users.view');
        Route::put('/me/journey-profile', [JourneyProfileSelectionController::class, 'update']);
        Route::get('/dashboard', DashboardController::class);
        Route::apiResource('journey-profiles', JourneyProfileController::class)
            ->only(['index', 'show']);
        Route::get('/users/{user}/journeys', [UserJourneyController::class, 'index']);
        Route::get('/users/{user}/journeys/metrics', [UserJourneyController::class, 'metrics']);
        Route::get('/journeys/current/certifications/options', CertificationOptionController::class)
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/competencies/options', [CurrentJourneyCompetencyController::class, 'options'])
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/competencies', [CurrentJourneyCompetencyController::class, 'show'])
            ->middleware('permission:journeys.take');
        Route::put('/journeys/current/competencies', [CurrentJourneyCompetencyController::class, 'update'])
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/certifications', [JourneyCertificationController::class, 'show'])
            ->middleware('permission:journeys.take');
        Route::put('/journeys/current/certifications', [JourneyCertificationController::class, 'update'])
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/courses/options', JourneyCourseOptionsController::class)
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/courses', [CurrentJourneyCoursesController::class, 'index'])
            ->middleware('permission:journeys.take');
        Route::put('/journeys/current/courses', [CurrentJourneyCoursesController::class, 'update'])
            ->middleware('permission:journeys.take');
        Route::get('/journeys/current/general-data/options', [CurrentJourneyGeneralDataController::class, 'options'])
            ->middleware('permission:journeys.take');
        Route::put('/journeys/current/general-data', [CurrentJourneyGeneralDataController::class, 'update'])
            ->middleware('permission:journeys.take');
        Route::get('/journeys/{journey}', [UserJourneyController::class, 'show']);
        Route::get('/journeys/{journey}/pdf', JourneyResultPdfController::class);
        Route::post('/users/{user}/journeys', [UserJourneyController::class, 'store']);
        Route::post('/journeys/{journey}/cancel', JourneyCancellationController::class);
        Route::patch('/journeys/{journey}/answers', JourneyAnswersController::class)
            ->middleware('permission:journeys.take');
        Route::post('/journeys/{journey}/courses', JourneyCoursesController::class)
            ->middleware('permission:journeys.take');
        Route::post('/journeys/{journey}/certifications', JourneyCertificationsController::class)
            ->middleware('permission:journeys.take');
        Route::post('/journeys/{journey}/competencies', JourneyCompetenciesController::class)
            ->middleware('permission:journeys.take');
        Route::post('/journeys/current/finalize', JourneyFinalizationController::class)
            ->middleware('permission:journeys.take');
        Route::post('/auth/logout', LogoutController::class);
    });
});

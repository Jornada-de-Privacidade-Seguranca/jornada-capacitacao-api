<?php

namespace Tests\Feature;

use App\Models\Journey;
use App\Models\Usuario;
use App\Services\JourneyService;
use Exception;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Concerns\CreatesJourneyFixtures;
use Tests\TestCase;

class UserJourneyCreateTest extends TestCase
{
    use CreatesJourneyFixtures;
    use RefreshDatabase;

    public function test_common_user_starts_a_new_journey_for_self(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');
        $this->selectJourneyProfile($user, $profile);

        $response = $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Jornada iniciada com sucesso.')
            ->assertJsonPath('data.user_id', $user->PK_USUARIO)
            ->assertJsonPath('data.journey_profile.id', $profile->PK_PERFIS_JORNADA)
            ->assertJsonMissingPath('data.journey_profile.competencies_count')
            ->assertJsonMissingPath('data.journey_profile.knowledge_areas_count')
            ->assertJsonPath('data.finished_at', null)
            ->assertJsonPath('data.status', 'ongoing')
            ->assertJsonPath('data.is_completed', false);

        $this->assertNotNull($response->json('data.id'));
        $this->assertNotNull($response->json('data.started_at'));

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $response->json('data.id'),
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => 2,
            'DH_FIM' => null,
        ]);
    }

    public function test_administrator_starts_a_journey_for_any_user(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $user = $this->activeUser('Joao Souza', 2);
        $profile = $this->journeyProfile('Seguranca');
        $this->selectJourneyProfile($user, $profile);

        $response = $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.user_id', $user->PK_USUARIO);

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $response->json('data.id'),
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => 1,
            'DH_FIM' => null,
        ]);

        $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->assertDatabaseCount('TB_JORNADA', 1);
    }

    public function test_administrator_can_assign_any_profile_before_user_selects_an_initial_profile(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $user = $this->activeUser('Joao Souza', 2);
        $profile = $this->journeyProfile('Seguranca');

        $response = $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.origin', 'assigned')
            ->assertJsonPath('data.journey_profile.id', $profile->PK_PERFIS_JORNADA);

        $this->assertDatabaseHas('TB_JORNADA', [
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => Journey::ATTRIBUTION_ADMIN,
        ]);
        $this->assertDatabaseHas('TB_USUARIO', [
            'PK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIL_JORNADA' => null,
        ]);
        $this->assertNotNull($response->json('data.id'));
    }

    public function test_manager_can_assign_any_profile_before_user_selects_an_initial_profile(): void
    {
        $manager = Usuario::create([
            'FK_TIPO_PERFIL' => 2,
            'FK_TIPO_USUARIO' => 2,
            'NO_USUARIO' => 'Gestor Jornada',
            'DS_EMAIL' => 'gestor.jornada@example.com',
            'ST_ATIVO' => 1,
        ]);
        $user = $this->activeUser('Joao Souza', 2);
        $profile = $this->journeyProfile('Seguranca');

        $this->actingAs($manager)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.origin', 'assigned');

        $this->assertDatabaseHas('TB_JORNADA', [
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => Journey::ATTRIBUTION_ADMIN,
        ]);
    }

    public function test_admin_assignment_does_not_consume_the_users_own_first_journey_selection(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $user = $this->activeUser('Joao Souza', 2);
        $assignedProfile = $this->journeyProfile('Seguranca');
        $selectedProfile = $this->journeyProfile('Privacidade');

        $assignedResponse = $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $assignedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated();

        Journey::query()->whereKey($assignedResponse->json('data.id'))->update(['DH_FIM' => now()]);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $selectedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'JOURNEY_PROFILE_SELECTION_REQUIRED');

        $this->selectJourneyProfile($user, $selectedProfile);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $assignedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'JOURNEY_PROFILE_MISMATCH');

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $selectedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.origin', 'self_started');
    }

    public function test_common_user_cannot_start_journey_for_another_user(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $otherUser = $this->activeUser('Joao Souza', 2);
        $profile = $this->journeyProfile('Privacidade');
        $this->selectJourneyProfile($user, $profile);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$otherUser->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertForbidden()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Voce nao possui permissao para iniciar uma jornada para este usuario.')
            ->assertJsonPath('code', 'PERMISSION_DENIED')
            ->assertJsonPath('errors', []);
    }

    public function test_it_rejects_unauthenticated_user(): void
    {
        $this->withCsrfToken()
            ->postJson('/api/users/1/journeys', ['journey_profile_id' => 1])
            ->assertUnauthorized()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Usuario nao autenticado.')
            ->assertJsonPath('code', 'UNAUTHENTICATED')
            ->assertJsonPath('errors', []);
    }

    public function test_it_rejects_request_without_csrf_token(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');

        $this->actingAs($user)
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertStatus(419)
            ->assertJsonPath('code', 'CSRF_TOKEN_MISMATCH');
    }

    public function test_it_returns_not_found_when_requested_user_does_not_exist(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $profile = $this->journeyProfile('Privacidade');

        $this->actingAs($admin)->withCsrfToken()
            ->postJson('/api/users/999999/journeys', [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Usuario nao encontrado.')
            ->assertJsonPath('code', 'USER_NOT_FOUND')
            ->assertJsonPath('errors', []);
    }

    public function test_it_returns_not_found_when_journey_profile_does_not_exist(): void
    {
        $user = $this->activeUser('Maria Silva', 2);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => 999999,
            ])
            ->assertNotFound()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Perfil de jornada nao encontrado.')
            ->assertJsonPath('code', 'JOURNEY_PROFILE_NOT_FOUND')
            ->assertJsonPath('errors', []);
    }

    public function test_it_requires_profile_selection_before_starting_the_first_journey(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Selecione seu perfil de jornada antes de iniciar a primeira jornada.')
            ->assertJsonPath('code', 'JOURNEY_PROFILE_SELECTION_REQUIRED')
            ->assertJsonPath('errors.journey_profile_id.0', 'Selecione seu perfil de jornada antes de iniciar a primeira jornada.');

        $this->assertDatabaseCount('TB_JORNADA', 0);
    }

    public function test_it_rejects_a_first_journey_for_a_profile_other_than_the_selected_profile(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $selectedProfile = $this->journeyProfile('Privacidade');
        $requestedProfile = $this->journeyProfile('Seguranca');
        $this->selectJourneyProfile($user, $selectedProfile);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $requestedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'A primeira jornada deve usar o perfil de jornada selecionado.')
            ->assertJsonPath('code', 'JOURNEY_PROFILE_MISMATCH')
            ->assertJsonPath('errors.journey_profile_id.0', 'A primeira jornada deve usar o perfil de jornada selecionado.');

        $this->assertDatabaseCount('TB_JORNADA', 0);
        $this->assertDatabaseHas('TB_USUARIO', [
            'PK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIL_JORNADA' => $selectedProfile->PK_PERFIS_JORNADA,
        ]);
    }

    public function test_existing_user_with_journey_history_can_start_without_profile_selection(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $previousProfile = $this->journeyProfile('Seguranca');
        $newProfile = $this->journeyProfile('Privacidade');
        $this->journey($user, $previousProfile, '2026-08-01 09:00:00', '2026-08-01 10:00:00');

        $response = $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $newProfile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.journey_profile.id', $newProfile->PK_PERFIS_JORNADA);

        $this->assertDatabaseCount('TB_JORNADA', 2);
        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $response->json('data.id'),
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $newProfile->PK_PERFIS_JORNADA,
            'DH_FIM' => null,
        ]);
    }

    public function test_it_rejects_missing_required_fields(): void
    {
        $user = $this->activeUser('Maria Silva', 2);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Dados obrigatorios nao informados.')
            ->assertJsonPath('code', 'REQUIRED_FIELDS_MISSING')
            ->assertJsonPath('errors.journey_profile_id.0', 'O perfil de jornada e obrigatorio.');
    }

    public function test_it_rejects_invalid_data(): void
    {
        $user = $this->activeUser('Maria Silva', 2);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => 'abc',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Dados invalidos.')
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.journey_profile_id.0', 'O perfil de jornada deve ser um numero inteiro.');
    }

    #[DataProvider('invalidUserIdentifiers')]
    public function test_it_rejects_invalid_user_identifier(string $userIdentifier): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$userIdentifier}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Identificador do usuario invalido.')
            ->assertJsonPath('code', 'INVALID_USER_IDENTIFIER')
            ->assertJsonPath('errors.user.0', 'O identificador do usuario deve ser um numero inteiro maior ou igual a 1.');

        $this->assertDatabaseCount('TB_JORNADA', 0);
    }

    public static function invalidUserIdentifiers(): array
    {
        return [
            'texto' => ['abc'],
            'zero' => ['0'],
            'negativo' => ['-1'],
        ];
    }

    public function test_it_prevents_creating_new_journey_when_user_has_ongoing_journey(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $ongoingProfile = $this->journeyProfile('Privacidade');
        $requestedProfile = $ongoingProfile;
        $ongoingJourney = $this->journey($user, $ongoingProfile, '2026-08-01 09:00:00');
        $this->selectJourneyProfile($user, $ongoingProfile);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $requestedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Voce ja possui uma jornada em andamento. Finalize ou continue a jornada atual antes de iniciar uma nova.')
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS')
            ->assertJsonPath('errors', []);

        $this->assertDatabaseCount('TB_JORNADA', 1);
        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $ongoingJourney->PK_JORNADA,
            'FK_PERFIS_JORNADA' => $ongoingProfile->PK_PERFIS_JORNADA,
            'DH_FIM' => null,
        ]);
        $this->assertDatabaseCount('TB_JORNADA', 1);
    }

    public function test_administrator_can_queue_one_assigned_journey_behind_users_own_active_journey(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $user = $this->activeUser('Maria Silva', 2);
        $activeProfile = $this->journeyProfile('Privacidade');
        $assignedProfile = $this->journeyProfile('Seguranca');
        $activeJourney = $this->journey($user, $activeProfile, '2026-08-01 09:00:00');
        $activeJourney->update(['TP_JORNADA_ATRIBUIDA' => Journey::ATTRIBUTION_SELF]);

        $queuedResponse = $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $assignedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('message', 'Jornada atribuida para inicio posterior com sucesso.')
            ->assertJsonPath('data.user_id', $user->PK_USUARIO)
            ->assertJsonPath('data.journey_profile.id', $assignedProfile->PK_PERFIS_JORNADA)
            ->assertJsonPath('data.origin', 'assigned')
            ->assertJsonPath('data.assigned_by.id', $admin->PK_USUARIO)
            ->assertJsonPath('data.started_at', null)
            ->assertJsonPath('data.status', 'pending');

        $queuedJourneyId = $queuedResponse->json('data.id');

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $queuedJourneyId,
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_USUARIO_ATRIBUIU' => $admin->PK_USUARIO,
            'TP_JORNADA_ATRIBUIDA' => Journey::ATTRIBUTION_ADMIN,
            'DH_INICIO' => null,
            'DH_FIM' => null,
        ]);
        $this->actingAs($admin)
            ->getJson("/api/journeys/{$queuedJourneyId}")
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.started_at', null);

        $this->assertSame(1, Journey::query()
            ->where('FK_USUARIO', $user->PK_USUARIO)
            ->whereNotNull('DH_INICIO')
            ->whereNull('DH_FIM')
            ->whereNull('DH_CANCELADA_EM')
            ->count());

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $activeProfile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $assignedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->actingAs($admin)
            ->getJson("/api/users/{$user->PK_USUARIO}/journeys?status=pending")
            ->assertOk()
            ->assertJsonPath('meta.pagination.total', 1)
            ->assertJsonPath('data.0.id', $queuedJourneyId)
            ->assertJsonPath('data.0.started_at', null)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('meta.metrics_summary.total_journeys', 2)
            ->assertJsonPath('meta.metrics_summary.ongoing_journeys', 1);
    }

    public function test_administrator_cannot_queue_a_journey_behind_an_active_journey_with_unknown_origin(): void
    {
        $admin = $this->activeUser('Admin Sistema', 1);
        $user = $this->activeUser('Maria Silva', 2);
        $activeProfile = $this->journeyProfile('Privacidade');
        $assignedProfile = $this->journeyProfile('Seguranca');
        $activeJourney = $this->journey($user, $activeProfile, '2026-08-01 09:00:00');

        $this->actingAs($admin)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $assignedProfile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $activeJourney->PK_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => null,
            'DH_INICIO' => '2026-08-01 09:00:00',
        ]);
        $this->assertDatabaseCount('TB_JORNADA', 1);
    }

    public function test_it_blocks_own_journey_start_when_an_assigned_journey_is_pending(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Seguranca');
        Journey::query()->create([
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'TP_JORNADA_ATRIBUIDA' => Journey::ATTRIBUTION_ADMIN,
            'DH_CRIADO_EM' => '2026-08-01 09:00:00',
            'DH_INICIO' => null,
            'DH_FIM' => null,
        ]);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->assertDatabaseCount('TB_JORNADA', 1);
    }

    public function test_it_allows_creating_new_journey_when_previous_journeys_are_finished(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');
        $this->selectJourneyProfile($user, $profile);
        $this->journey($user, $profile, '2026-08-01 09:00:00', '2026-08-01 10:00:00');

        $response = $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated()
            ->assertJsonPath('data.status', 'ongoing');

        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $response->json('data.id'),
            'FK_USUARIO' => $user->PK_USUARIO,
            'FK_PERFIS_JORNADA' => $profile->PK_PERFIS_JORNADA,
            'DH_FIM' => null,
        ]);
    }

    public function test_it_prevents_multiple_ongoing_journeys_across_profiles(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $initialProfile = $this->journeyProfile('Privacidade');
        $otherProfile = $this->journeyProfile('Seguranca');
        $this->selectJourneyProfile($user, $initialProfile);

        $first = $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $initialProfile->PK_PERFIS_JORNADA,
            ])
            ->assertCreated();

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $otherProfile->PK_PERFIS_JORNADA,
            ])
            ->assertConflict()
            ->assertJsonPath('code', 'JOURNEY_IN_PROGRESS');

        $this->assertDatabaseCount('TB_JORNADA', 1);
        $this->assertDatabaseHas('TB_JORNADA', [
            'PK_JORNADA' => $first->json('data.id'),
            'FK_PERFIS_JORNADA' => $initialProfile->PK_PERFIS_JORNADA,
            'DH_FIM' => null,
        ]);
    }

    public function test_it_returns_standard_error_when_journey_creation_fails(): void
    {
        $user = $this->activeUser('Maria Silva', 2);
        $profile = $this->journeyProfile('Privacidade');
        $journeyService = Mockery::mock(JourneyService::class);
        $journeyService->shouldReceive('startForUser')->once()->andThrow(new Exception('Unexpected failure.'));
        $this->app->instance(JourneyService::class, $journeyService);

        $this->actingAs($user)->withCsrfToken()
            ->postJson("/api/users/{$user->PK_USUARIO}/journeys", [
                'journey_profile_id' => $profile->PK_PERFIS_JORNADA,
            ])
            ->assertInternalServerError()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Nao foi possivel iniciar a jornada no momento.')
            ->assertJsonPath('code', 'JOURNEY_CREATION_FAILED')
            ->assertJsonPath('errors', []);
    }
}

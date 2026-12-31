<?php

namespace Tests\Feature;

use App\Models\JourneyProfile;
use App\Models\ProfileType;
use App\Models\Usuario;
use App\Repositories\Contracts\UserRepositoryInterface;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class UserRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_registers_a_user_pending_admin_activation(): void
    {
        $profileType = ProfileType::query()->where('NO_TIPO_PERFIL', 'Usuário')->firstOrFail();
        $this->assertSame(ProfileType::USER_ID, (int) $profileType->PK_TIPO_PERFIL);
        $journeyProfile = JourneyProfile::query()->firstOrFail();

        $payload = [
            'name' => ' Maria Silva ',
            'email' => 'MARIA.SILVA@example.com',
            'password' => 'SenhaSegura123',
            'password_confirmation' => 'SenhaSegura123',
            'organization' => ' Secretaria de Governo ',
            'department' => ' Privacidade ',
            'registration_number' => ' MAT-123 ',
            'journey_profile_id' => $journeyProfile->PK_PERFIS_JORNADA,
        ];
        $response = $this->postJson('/api/auth/register', $payload);

        $response
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Solicitação de cadastro recebida.')
            ->assertJsonPath('data', null);

        $this->assertDatabaseHas('TB_USUARIO', [
            'NO_USUARIO' => 'Maria Silva',
            'DS_EMAIL' => 'maria.silva@example.com',
            'NO_ORGAO_EMPRESA' => 'Secretaria de Governo',
            'NO_SETOR' => 'Privacidade',
            'NU_MATRICULA' => 'MAT-123',
            'FK_TIPO_PERFIL' => $profileType->PK_TIPO_PERFIL,
            'FK_PERFIL_JORNADA' => $journeyProfile->PK_PERFIS_JORNADA,
            'ST_ATIVO' => 2,
        ]);

        $user = Usuario::query()->where('DS_EMAIL', 'maria.silva@example.com')->firstOrFail();

        $this->assertTrue(Hash::check('SenhaSegura123', $user->DS_SENHA));

        $duplicateResponse = $this->postJson('/api/auth/register', $payload);
        $duplicateResponse->assertOk()->assertContent($response->getContent());
    }

    public function test_it_accepts_maximum_length_email_and_persists_password_hash(): void
    {
        $email = str_repeat('a', 64).'@'.str_repeat('b', 32).'.io';

        $this->postJson('/api/auth/register', $this->validPayload([
            'email' => $email,
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $user = Usuario::query()->where('DS_EMAIL', $email)->firstOrFail();

        $this->assertSame(100, strlen($user->DS_EMAIL));
        $this->assertGreaterThan(50, strlen($user->DS_SENHA));
        $this->assertTrue(Hash::check('SenhaSegura123', $user->DS_SENHA));
    }

    public function test_it_rejects_name_without_last_name(): void
    {
        $this->postJson('/api/auth/register', $this->validPayload(['name' => 'Maria']))
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Validation error.')
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.name.0', 'Informe nome e sobrenome.');
    }

    public function test_it_rejects_an_unknown_selected_journey_profile(): void
    {
        $this->postJson('/api/auth/register', $this->validPayload([
            'journey_profile_id' => 999999,
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonPath('errors.journey_profile_id.0', 'Informe um perfil de jornada valido.');

        $this->assertDatabaseMissing('TB_USUARIO', [
            'DS_EMAIL' => 'maria.silva@example.com',
        ]);
    }

    public function test_it_rejects_missing_required_fields(): void
    {
        $this->postJson('/api/auth/register', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure([
                'errors' => [
                    'name',
                    'email',
                    'password',
                    'organization',
                    'department',
                    'registration_number',
                ],
            ])
            ->assertJsonMissingPath('errors.profile_type_id');
    }

    public function test_it_ignores_profile_type_sent_in_the_request(): void
    {
        $cases = ['administrator' => 1, 'manager' => 2, 'unknown' => 999, 'text' => 'admin'];

        foreach (array_keys($cases) as $index => $case) {
            $email = "maria.{$case}@example.com";

            // Um IP por caso, por causa do limite de 3 cadastros por minuto
            $this->fromIp('198.51.100.'.($index + 1))->postJson('/api/auth/register', $this->validPayload([
                'email' => $email,
                'profile_type_id' => $cases[$case],
            ]))
                ->assertOk()
                ->assertJsonPath('data', null);

            $this->assertDatabaseHas('TB_USUARIO', [
                'DS_EMAIL' => $email,
                'FK_TIPO_PERFIL' => ProfileType::USER_ID,
            ]);
        }
    }

    public function test_it_rejects_invalid_payload(): void
    {
        $this->postJson('/api/auth/register', $this->validPayload([
            'email' => 'email-invalido',
            'password' => 'curta',
            'password_confirmation' => 'diferente',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure([
                'errors' => [
                    'email',
                    'password',
                ],
            ]);
    }

    public function test_it_uses_a_generic_response_for_an_existing_account(): void
    {
        Usuario::create([
            'NO_USUARIO' => 'Maria Silva',
            'NO_ORGAO_EMPRESA' => 'Secretaria de Governo',
            'NO_SETOR' => 'Privacidade',
            'NU_MATRICULA' => 'MAT-123',
            'DS_EMAIL' => 'maria.silva@example.com',
            'DS_SENHA' => Hash::make('SenhaSegura123'),
            'ST_ATIVO' => 2,
        ]);

        $this->postJson('/api/auth/register', $this->validPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Solicitação de cadastro recebida.')
            ->assertJsonPath('data', null)
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('errors');

        $this->assertSame(1, Usuario::query()->where('DS_EMAIL', 'maria.silva@example.com')->count());
    }

    public function test_it_uses_a_generic_response_when_existing_account_email_case_differs(): void
    {
        Usuario::create([
            'NO_USUARIO' => 'Maria Silva',
            'NO_ORGAO_EMPRESA' => 'Secretaria de Governo',
            'NO_SETOR' => 'Privacidade',
            'NU_MATRICULA' => 'MAT-123',
            'DS_EMAIL' => 'usuario@email.com',
            'DS_SENHA' => Hash::make('SenhaSegura123'),
            'ST_ATIVO' => 2,
        ]);

        $this->postJson('/api/auth/register', $this->validPayload([
            'email' => 'Usuario@Email.com',
        ]))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Solicitação de cadastro recebida.')
            ->assertJsonPath('data', null)
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('errors');
    }

    public function test_it_uses_a_generic_response_when_database_unique_email_constraint_is_violated(): void
    {
        $repository = Mockery::mock(UserRepositoryInterface::class);
        $repository->shouldReceive('existsByEmail')->once()->andReturnFalse();
        $repository->shouldReceive('create')->once()->andThrow(new QueryException(
            connectionName: 'testing',
            sql: 'insert into "TB_USUARIO" ("DS_EMAIL") values (?)',
            bindings: ['maria.silva@example.com'],
            previous: new \Exception('UNIQUE constraint failed: TB_USUARIO.DS_EMAIL'),
        ));

        $this->app->instance(UserRepositoryInterface::class, $repository);

        $this->postJson('/api/auth/register', $this->validPayload())
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Solicitação de cadastro recebida.')
            ->assertJsonPath('data', null)
            ->assertJsonMissingPath('code')
            ->assertJsonMissingPath('errors');
    }

    public function test_it_rate_limits_registration_attempts_by_ip(): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->fromIp('203.0.113.20')->postJson('/api/auth/register', [])
                ->assertUnprocessable()
                ->assertJsonPath('code', 'VALIDATION_ERROR');
        }

        $this->fromIp('203.0.113.20')->postJson('/api/auth/register', [])
            ->assertTooManyRequests()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Muitas tentativas. Tente novamente mais tarde.')
            ->assertJsonPath('code', 'TOO_MANY_ATTEMPTS')
            ->assertJsonPath('errors', []);
    }

    private function validPayload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Maria Silva',
            'email' => 'maria.silva@example.com',
            'password' => 'SenhaSegura123',
            'password_confirmation' => 'SenhaSegura123',
            'organization' => 'Secretaria de Governo',
            'department' => 'Privacidade',
            'registration_number' => 'MAT-123',
        ], $overrides);
    }

    private function fromIp(string $ip): self
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }
}

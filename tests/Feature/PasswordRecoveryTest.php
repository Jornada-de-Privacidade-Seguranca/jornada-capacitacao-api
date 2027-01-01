<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Mockery;
use Psr\Log\LoggerInterface;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_user_can_issue_codes_after_reauthentication_and_only_hashes_are_stored(): void
    {
        $user = $this->activeUser();
        $logger = Mockery::mock(LoggerInterface::class);
        foreach (['emergency', 'alert', 'critical', 'error', 'warning', 'notice', 'info', 'debug', 'log'] as $level) {
            $logger->shouldNotReceive($level);
        }
        Log::swap($logger);

        $response = $this->actingAs($user)->postJsonWithCsrf('/api/auth/recovery-codes', [
            'current_password' => 'CurrentPassword123',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['recovery_codes']]);

        $codes = $response->json('data.recovery_codes');
        $this->assertCount(10, $codes);
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[A-F0-9]{32}$/', $code);
        }

        $stored = DB::table('TB_CODIGO_RECUPERACAO_SENHA')->where('FK_USUARIO', $user->PK_USUARIO)->pluck('DS_HASH');
        $this->assertCount(10, $stored);
        foreach ($stored as $hash) {
            $this->assertFalse(in_array($hash, $codes, true));
        }
        $this->assertTrue(collect($stored)->contains(fn (string $hash): bool => Hash::check($codes[0], $hash)));
    }

    public function test_code_issuance_requires_authentication_and_current_password(): void
    {
        $this->postJsonWithCsrf('/api/auth/recovery-codes', ['current_password' => 'CurrentPassword123'])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $user = $this->activeUser();
        $this->actingAs($user)->postJsonWithCsrf('/api/auth/recovery-codes', ['current_password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_CURRENT_PASSWORD');

        $this->assertDatabaseCount('TB_CODIGO_RECUPERACAO_SENHA', 0);
    }

    public function test_regenerating_codes_invalidates_the_previous_set(): void
    {
        $user = $this->activeUser();
        $oldCodes = $this->issueCodes($user);
        $newCodes = $this->issueCodes($user);

        $this->assertNotSame($oldCodes, $newCodes);
        $this->assertDatabaseCount('TB_CODIGO_RECUPERACAO_SENHA', 10);

        $this->postJson('/api/auth/password-recovery', $this->recoveryPayload($user, $oldCodes[0]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_RECOVERY_REQUEST');
    }

    public function test_recovery_consumes_one_code_invalidates_the_rest_and_invalidates_old_sessions(): void
    {
        $user = $this->activeUser();
        $codes = $this->issueCodes($user);

        $this->postJson('/api/auth/password-recovery', $this->recoveryPayload($user, $codes[0]))
            ->assertOk()
            ->assertJsonPath('data', null);

        $freshUser = $user->fresh();
        $this->assertTrue(Hash::check('NewPassword123', (string) $freshUser->DS_SENHA));
        $this->assertSame(1, (int) $freshUser->NU_VERSAO_SESSAO);
        $this->assertTrue((bool) $freshUser->ST_AVISO_RECUPERACAO_SENHA);
        $this->assertDatabaseCount('TB_CODIGO_RECUPERACAO_SENHA', 1);
        $this->assertDatabaseHas('TB_CODIGO_RECUPERACAO_SENHA', [
            'FK_USUARIO' => $user->PK_USUARIO,
        ]);
        $this->assertNotNull(DB::table('TB_CODIGO_RECUPERACAO_SENHA')->where('FK_USUARIO', $user->PK_USUARIO)->value('DH_USADO_EM'));

        $this->actingAs($freshUser)->withSession(['auth_session_version' => 0])
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');

        $this->postJson('/api/auth/password-recovery', $this->recoveryPayload($user, $codes[1]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_RECOVERY_REQUEST');
    }

    public function test_recovery_response_does_not_disclose_unknown_accounts_or_invalid_codes(): void
    {
        $user = $this->activeUser();
        $wrongForExisting = $this->postJson('/api/auth/password-recovery', $this->recoveryPayload($user, str_repeat('A', 32)));
        $wrongForUnknown = $this->postJson('/api/auth/password-recovery', [
            ...$this->recoveryPayload($user, str_repeat('A', 32)),
            'email' => 'unknown@example.com',
        ]);

        $wrongForExisting->assertUnprocessable()
            ->assertJsonPath('message', 'As informacoes de recuperacao sao invalidas.')
            ->assertJsonPath('code', 'INVALID_RECOVERY_REQUEST');
        $wrongForUnknown->assertUnprocessable()
            ->assertJsonPath('message', 'As informacoes de recuperacao sao invalidas.')
            ->assertJsonPath('code', 'INVALID_RECOVERY_REQUEST');
    }

    public function test_recovery_attempts_are_limited_by_ip_and_account(): void
    {
        $user = $this->activeUser();
        $payload = $this->recoveryPayload($user, str_repeat('A', 32));

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->from('198.51.100.20')->postJson('/api/auth/password-recovery', $payload)->assertUnprocessable();
        }

        $this->from('198.51.100.20')->postJson('/api/auth/password-recovery', $payload)->assertTooManyRequests();
    }

    public function test_next_login_shows_internal_recovery_notice_once(): void
    {
        $user = $this->activeUser();
        $codes = $this->issueCodes($user);
        $this->postJson('/api/auth/password-recovery', $this->recoveryPayload($user, $codes[0]))->assertOk();

        $this->postJsonWithCsrf('/api/auth/login', [
            'email' => $user->DS_EMAIL,
            'password' => 'NewPassword123',
        ])->assertOk()->assertJsonPath('data.password_recovery_notice', true);

        $this->postJsonWithCsrf('/api/auth/login', [
            'email' => $user->DS_EMAIL,
            'password' => 'NewPassword123',
        ])->assertOk()->assertJsonPath('data.password_recovery_notice', false);
    }

    private function activeUser(): Usuario
    {
        return Usuario::query()->create([
            'FK_TIPO_PERFIL' => 3,
            'FK_TIPO_USUARIO' => 2,
            'NO_USUARIO' => 'Maria Silva',
            'NO_ORGAO_EMPRESA' => 'Jornada',
            'NO_SETOR' => 'Privacidade',
            'DS_EMAIL' => 'maria.silva@example.com',
            'DS_SENHA' => Hash::make('CurrentPassword123'),
            'ST_ATIVO' => 1,
        ]);
    }

    /** @return list<string> */
    private function issueCodes(Usuario $user): array
    {
        return $this->actingAs($user)->postJsonWithCsrf('/api/auth/recovery-codes', [
            'current_password' => 'CurrentPassword123',
        ])->assertOk()->json('data.recovery_codes');
    }

    /** @return array{email: string, recovery_code: string, password: string, password_confirmation: string} */
    private function recoveryPayload(Usuario $user, string $code): array
    {
        return [
            'email' => $user->DS_EMAIL,
            'recovery_code' => $code,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ];
    }
}

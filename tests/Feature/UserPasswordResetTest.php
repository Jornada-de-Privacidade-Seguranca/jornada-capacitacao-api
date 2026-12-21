<?php

namespace Tests\Feature;

use App\Mail\UserPasswordResetMail;
use App\Models\Usuario;
use App\Services\UserPasswordResetService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\PendingMail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class UserPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.default' => 'smtp']);
    }

    public function test_reset_request_sends_a_hashed_temporary_token_without_disclosing_it_in_the_response(): void
    {
        $this->user('Maria Silva', 'maria@example.com');

        $this->postJson('/api/auth/password-reset/request', ['email' => ' MARIA@EXAMPLE.COM '])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null)
            ->assertJsonMissingPath('data.token');

        $record = DB::table('password_reset_tokens')->where('email', 'maria@example.com')->first();
        $this->assertNotNull($record);
        $this->assertNotSame('plain-token', $record->token);

        $resetToken = $this->sentResetToken();
        $this->assertNotSame('', $resetToken);
        $this->assertTrue(Hash::check($resetToken, $record->token));
        $this->assertStringContainsString('redefinir-senha', $this->sentResetUrl());
        Mail::assertSent(UserPasswordResetMail::class, fn (UserPasswordResetMail $mail): bool => $mail->email === 'maria@example.com');
    }

    public function test_unknown_and_invitation_pending_emails_receive_the_same_response_without_replacing_invitation_token(): void
    {
        $this->user('Conta Pendente', 'pending@example.com', null, 2);
        $invitationHash = Hash::make('invitation-token');
        DB::table('password_reset_tokens')->insert([
            'email' => 'pending@example.com',
            'token' => $invitationHash,
            'created_at' => now(),
        ]);

        $unknownResponse = $this->postJson('/api/auth/password-reset/request', ['email' => 'unknown@example.com'])
            ->assertOk();
        $pendingResponse = $this->postJson('/api/auth/password-reset/request', ['email' => 'pending@example.com'])
            ->assertOk();

        $this->assertSame($unknownResponse->json(), $pendingResponse->json());
        $this->assertTrue(Hash::check(
            'invitation-token',
            (string) DB::table('password_reset_tokens')->where('email', 'pending@example.com')->value('token'),
        ));
        Mail::assertNothingSent();
    }

    public function test_valid_token_changes_password_and_is_consumed_once(): void
    {
        $user = $this->user('Maria Silva', 'maria@example.com');
        $token = 'valid-reset-token';
        DB::table('password_reset_tokens')->insert([
            'email' => 'maria@example.com',
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $payload = [
            'email' => 'MARIA@EXAMPLE.COM',
            'token' => $token,
            'password' => 'NovaSenhaSegura123',
            'password_confirmation' => 'NovaSenhaSegura123',
        ];

        $this->postJson('/api/auth/password-reset/complete', $payload)
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertTrue(Hash::check('NovaSenhaSegura123', (string) $user->fresh()->DS_SENHA));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'maria@example.com']);

        $this->postJsonWithCsrf('/api/auth/login', [
            'email' => 'maria@example.com',
            'password' => 'SenhaSegura123',
        ])->assertUnauthorized();

        $this->postJsonWithCsrf('/api/auth/login', [
            'email' => 'maria@example.com',
            'password' => 'NovaSenhaSegura123',
        ])->assertOk();

        $this->postJson('/api/auth/password-reset/complete', array_merge($payload, [
            'password' => 'OutraSenhaSegura123',
            'password_confirmation' => 'OutraSenhaSegura123',
        ]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_PASSWORD_RESET_TOKEN');

        $this->assertTrue(Hash::check('NovaSenhaSegura123', (string) $user->fresh()->DS_SENHA));
    }

    public function test_invalid_and_expired_tokens_do_not_change_password_or_consume_the_stored_token(): void
    {
        $user = $this->user('Maria Silva', 'maria@example.com');
        $token = 'valid-reset-token';
        DB::table('password_reset_tokens')->insert([
            'email' => 'maria@example.com',
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $payload = [
            'email' => 'maria@example.com',
            'password' => 'NovaSenhaSegura123',
            'password_confirmation' => 'NovaSenhaSegura123',
        ];

        $this->postJson('/api/auth/password-reset/complete', array_merge($payload, ['token' => 'wrong-token']))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_PASSWORD_RESET_TOKEN');
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'maria@example.com']);

        DB::table('password_reset_tokens')
            ->where('email', 'maria@example.com')
            ->update(['created_at' => now()->subMinutes((int) config('auth.passwords.users.expire') + 1)]);

        $this->postJson('/api/auth/password-reset/complete', array_merge($payload, ['token' => $token]))
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_PASSWORD_RESET_TOKEN');

        $this->assertTrue(Hash::check('SenhaSegura123', (string) $user->fresh()->DS_SENHA));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'maria@example.com']);
    }

    public function test_deactivated_accounts_cannot_request_or_complete_a_password_reset(): void
    {
        $user = $this->user('Conta desativada', 'inactive@example.com', 'SenhaSegura123', 0);
        $token = 'valid-reset-token';
        DB::table('password_reset_tokens')->insert([
            'email' => 'inactive@example.com',
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $unknownResponse = $this->postJson('/api/auth/password-reset/request', ['email' => 'unknown@example.com'])
            ->assertOk();
        $inactiveResponse = $this->postJson('/api/auth/password-reset/request', ['email' => 'inactive@example.com'])
            ->assertOk();

        $this->assertSame($unknownResponse->json(), $inactiveResponse->json());
        Mail::assertNothingSent();

        $this->postJson('/api/auth/password-reset/complete', [
            'email' => 'inactive@example.com',
            'token' => $token,
            'password' => 'OutraSenhaSegura123',
            'password_confirmation' => 'OutraSenhaSegura123',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'INVALID_PASSWORD_RESET_TOKEN');

        $this->assertTrue(Hash::check('SenhaSegura123', (string) $user->fresh()->DS_SENHA));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'inactive@example.com']);
    }

    public function test_password_reset_request_returns_the_generic_response_and_removes_token_when_transport_fails(): void
    {
        $this->user('Maria Silva', 'maria@example.com');
        $pendingMail = Mockery::mock(PendingMail::class);
        $providerFailure = new RuntimeException('SMTP credentials rejected for private-reset-token');
        $loggedContext = null;

        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
        ]);
        Mail::shouldReceive('to')
            ->once()
            ->with('maria@example.com')
            ->andReturn($pendingMail);
        $pendingMail->shouldReceive('send')
            ->once()
            ->with(Mockery::type(UserPasswordResetMail::class))
            ->andThrow($providerFailure);
        Log::shouldReceive('warning')
            ->once()
            ->with('Password reset request could not be processed.', Mockery::on(function (array $context) use (&$loggedContext): bool {
                $loggedContext = $context;

                return true;
            }));

        $this->postJson('/api/auth/password-reset/request', ['email' => 'maria@example.com'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data', null);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'maria@example.com']);
        $this->assertSame([
            'mailer' => 'smtp',
            'transport' => 'smtp',
            'exception_class' => RuntimeException::class,
            'exception_code' => 0,
        ], $loggedContext);
        $this->assertStringNotContainsString('maria@example.com', json_encode($loggedContext));
        $this->assertStringNotContainsString('private-reset-token', json_encode($loggedContext));
    }

    public function test_password_reset_completion_validates_token_password_and_confirmation(): void
    {
        $this->postJson('/api/auth/password-reset/complete', [
            'email' => 'maria@example.com',
            'password' => 'short',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonValidationErrors(['token', 'password']);
    }

    public function test_unknown_and_inactive_accounts_do_not_trigger_token_hashing(): void
    {
        $this->user('Conta desativada', 'inactive@example.com', 'SenhaSegura123', 0);
        Hash::shouldReceive('make')->never();

        $this->postJson('/api/auth/password-reset/request', ['email' => 'unknown@example.com'])->assertOk();
        $this->postJson('/api/auth/password-reset/request', ['email' => 'inactive@example.com'])->assertOk();
    }

    public function test_password_reset_requests_are_limited_per_ip_across_different_emails(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->fromIp('203.0.113.43')->postJson('/api/auth/password-reset/request', [
                'email' => "unknown{$attempt}@example.com",
            ])->assertOk();
        }

        $this->fromIp('203.0.113.43')->postJson('/api/auth/password-reset/request', [
            'email' => 'another@example.com',
        ])->assertTooManyRequests()->assertJsonPath('code', 'TOO_MANY_ATTEMPTS');
    }

    public function test_fourth_password_reset_request_in_one_minute_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->fromIp('203.0.113.42')->postJson('/api/auth/password-reset/request', [
                'email' => 'unknown@example.com',
            ])->assertOk();
        }

        $this->fromIp('203.0.113.42')->postJson('/api/auth/password-reset/request', [
            'email' => 'unknown@example.com',
        ])
            ->assertTooManyRequests()
            ->assertJsonPath('code', 'TOO_MANY_ATTEMPTS');
    }

    public function test_password_reset_invalidates_existing_database_sessions(): void
    {
        config(['session.driver' => 'database']);
        $user = $this->user('Maria Silva', 'maria@example.com');

        $loginResponse = $this->postJsonWithCsrf('/api/auth/login', [
            'email' => 'maria@example.com',
            'password' => 'SenhaSegura123',
        ])->assertOk();
        $sessionCookie = $loginResponse->getCookie(config('session.cookie'), false);
        $this->assertNotNull($sessionCookie);
        $sessionId = $sessionCookie->getValue();
        $this->assertDatabaseHas('sessions', [
            'id' => $sessionId,
            'user_id' => $user->PK_USUARIO,
        ]);

        $token = 'valid-reset-token';
        DB::table('password_reset_tokens')->insert([
            'email' => 'maria@example.com',
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $this->postJson('/api/auth/password-reset/complete', [
            'email' => 'maria@example.com',
            'token' => $token,
            'password' => 'NovaSenhaSegura123',
            'password_confirmation' => 'NovaSenhaSegura123',
        ])->assertOk();

        $this->assertDatabaseMissing('sessions', ['id' => $sessionId]);
        Auth::forgetGuards();
        $this->app->forgetInstance('session.store');
        $this->app['session']->forgetDrivers();
        $this->withCredentials()
            ->withUnencryptedCookies([config('session.cookie') => $sessionId])
            ->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'UNAUTHENTICATED');
    }

    public function test_password_reset_rolls_back_when_sessions_use_a_different_connection(): void
    {
        $user = $this->user('Maria Silva', 'maria@example.com');
        $token = 'valid-reset-token';
        DB::table('password_reset_tokens')->insert([
            'email' => 'maria@example.com',
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $defaultConnection = (string) config('database.default');
        config([
            'database.connections.separate_sessions' => config("database.connections.{$defaultConnection}"),
            'session.driver' => 'database',
            'session.connection' => 'separate_sessions',
        ]);

        try {
            app(UserPasswordResetService::class)->resetPassword('maria@example.com', $token, 'NovaSenhaSegura123');
            $this->fail('Expected a cross-connection session reset to be rejected.');
        } catch (LogicException $exception) {
            $this->assertSame('Password reset requires sessions on the default database connection.', $exception->getMessage());
        }

        $this->assertTrue(Hash::check('SenhaSegura123', (string) $user->fresh()->DS_SENHA));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'maria@example.com']);
    }

    public function test_password_reset_request_does_not_store_a_token_when_mailer_would_log_it(): void
    {
        $this->user('Maria Silva', 'maria@example.com');
        config([
            'mail.default' => 'log',
            'mail.mailers.log.transport' => 'log',
        ]);
        Log::shouldReceive('warning')
            ->once()
            ->with('Password reset email delivery skipped: log mailer configured.', [
                'mailer' => 'log',
                'transport' => 'log',
            ]);

        $this->postJson('/api/auth/password-reset/request', ['email' => 'maria@example.com'])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'maria@example.com']);
        Mail::assertNothingSent();
    }

    private function sentResetToken(): string
    {
        $token = '';
        Mail::assertSent(UserPasswordResetMail::class, function (UserPasswordResetMail $mail) use (&$token): bool {
            parse_str((string) parse_url($mail->resetUrl, PHP_URL_QUERY), $query);
            $token = (string) ($query['token'] ?? '');

            return true;
        });

        return $token;
    }

    private function sentResetUrl(): string
    {
        $url = '';
        Mail::assertSent(UserPasswordResetMail::class, function (UserPasswordResetMail $mail) use (&$url): bool {
            $url = $mail->resetUrl;

            return true;
        });

        return $url;
    }

    private function user(string $name, string $email, ?string $password = 'SenhaSegura123', int $status = 1): Usuario
    {
        return Usuario::query()->create([
            'FK_TIPO_PERFIL' => 3,
            'FK_TIPO_USUARIO' => 2,
            'NO_USUARIO' => $name,
            'DS_EMAIL' => $email,
            'DS_SENHA' => $password === null ? null : Hash::make($password),
            'ST_ATIVO' => $status,
        ]);
    }

    private function fromIp(string $ip): self
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }
}

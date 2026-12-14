<?php

namespace Tests\Feature;

use App\Mail\UserPasswordResetMail;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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

    public function test_password_reset_request_does_not_store_a_token_when_mailer_would_log_it(): void
    {
        $this->user('Maria Silva', 'maria@example.com');
        config([
            'mail.default' => 'log',
            'mail.mailers.log.transport' => 'log',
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
}

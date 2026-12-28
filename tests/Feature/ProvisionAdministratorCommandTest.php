<?php

namespace Tests\Feature;

use App\Mail\UserInvitationMail;
use App\Models\ProfileType;
use App\Models\Usuario;
use App\Services\UserInvitationService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProvisionAdministratorCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.frontend_url' => 'https://frontend.example.test',
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
        ]);
        Mail::fake();
    }

    public function test_it_provisions_an_admin_with_a_one_time_invitation_before_the_password_is_set(): void
    {
        $email = 'initial.admin@example.com';

        $this->artisan('jornada:provision-admin', ['email' => $email])
            ->expectsOutputToContain('A pessoa definirá a própria senha antes da ativação.')
            ->assertExitCode(Command::SUCCESS);

        $admin = Usuario::query()->where('DS_EMAIL', $email)->firstOrFail();
        $this->assertSame(ProfileType::ADMIN_ID, (int) $admin->FK_TIPO_PERFIL);
        $this->assertSame(2, (int) $admin->FK_TIPO_USUARIO);
        $this->assertSame(2, (int) $admin->ST_ATIVO);
        $this->assertSame(2, (int) $admin->TP_ATIVACAO);
        $this->assertNull($admin->DS_SENHA);
        $this->assertNull($admin->DH_ATIVACAO);

        $tokenRecord = DB::table('password_reset_tokens')->where('email', $email)->first();
        $this->assertNotNull($tokenRecord);

        $token = '';
        Mail::assertSent(UserInvitationMail::class, function (UserInvitationMail $mail) use ($email, &$token): bool {
            parse_str((string) parse_url($mail->invitationUrl, PHP_URL_QUERY), $query);
            $token = (string) ($query['token'] ?? '');

            return $mail->email === $email;
        });

        $this->assertNotSame('', $token);
        $this->assertNotSame($token, $tokenRecord->token);
        $this->assertTrue(Hash::check($token, $tokenRecord->token));

        $this->postJson('/api/auth/invitations/complete', [
            'email' => $email,
            'token' => $token,
            'password' => 'UniqueAdminPassword123',
            'password_confirmation' => 'UniqueAdminPassword123',
            'name' => 'Initial Administrator',
            'organization' => 'Jornada',
            'department' => 'Security',
            'registration_number' => 'ADMIN-001',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', $email)
            ->assertJsonPath('data.profile_type_id', ProfileType::ADMIN_ID)
            ->assertJsonPath('data.active_status', 1);

        $this->assertDatabaseHas('TB_USUARIO', [
            'PK_USUARIO' => $admin->PK_USUARIO,
            'FK_TIPO_PERFIL' => ProfileType::ADMIN_ID,
            'ST_ATIVO' => 1,
            'DS_EMAIL' => $email,
        ]);
        $this->assertTrue(Hash::check('UniqueAdminPassword123', $admin->fresh()->DS_SENHA));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $email]);
    }

    public function test_it_does_not_reassign_an_existing_account_to_administrator(): void
    {
        $this->artisan('jornada:provision-admin', ['email' => 'user@jornada.local'])
            ->expectsOutputToContain('Use um endereço exclusivo para o novo administrador.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseHas('TB_USUARIO', [
            'DS_EMAIL' => 'user@jornada.local',
            'FK_TIPO_PERFIL' => ProfileType::USER_ID,
            'ST_ATIVO' => 1,
        ]);
        Mail::assertNothingSent();
    }

    public function test_it_does_not_elevate_an_existing_pending_user_invitation(): void
    {
        $inviter = Usuario::query()->where('DS_EMAIL', 'user@jornada.local')->firstOrFail();
        app(UserInvitationService::class)->invite($inviter, 'pending.user@example.com');
        $tokenBefore = DB::table('password_reset_tokens')->where('email', 'pending.user@example.com')->firstOrFail();

        $this->artisan('jornada:provision-admin', ['email' => 'pending.user@example.com'])
            ->expectsOutputToContain('Use um endereço exclusivo para o novo administrador.')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseHas('TB_USUARIO', [
            'DS_EMAIL' => 'pending.user@example.com',
            'FK_TIPO_PERFIL' => ProfileType::USER_ID,
            'ST_ATIVO' => 2,
            'DS_SENHA' => null,
        ]);
        $tokenAfter = DB::table('password_reset_tokens')->where('email', 'pending.user@example.com')->firstOrFail();
        $this->assertSame($tokenBefore->token, $tokenAfter->token);
        $this->assertSame($tokenBefore->created_at, $tokenAfter->created_at);
        Mail::assertSentCount(1, UserInvitationMail::class);
    }

    public function test_it_rejects_an_invalid_email_without_creating_an_account(): void
    {
        $this->artisan('jornada:provision-admin', ['email' => 'not-an-email'])
            ->expectsOutputToContain('Informe um endereço de e-mail válido')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseMissing('TB_USUARIO', ['DS_EMAIL' => 'not-an-email']);
        Mail::assertNothingSent();
    }
}

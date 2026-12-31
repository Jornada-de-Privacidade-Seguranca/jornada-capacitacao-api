<?php

namespace Tests\Feature;

use App\Models\ProfileType;
use App\Models\Usuario;
use App\Services\UserInvitationService;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProvisionAdministratorCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.frontend_url' => 'https://frontend.example.test',
        ]);
    }

    public function test_it_provisions_an_admin_with_a_one_time_invitation_before_the_password_is_set(): void
    {
        $email = 'initial.admin@example.com';

        $this->artisan('jornada:provision-admin', ['email' => $email])
            ->expectsOutputToContain('Copie o link abaixo e compartilhe com a pessoa:')
            ->expectsOutputToContain('/definir-senha-inicial?email=initial.admin%40example.com&token=')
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

        $this->assertNotSame('', $tokenRecord->token);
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
    }

    public function test_it_rejects_an_invalid_email_without_creating_an_account(): void
    {
        $this->artisan('jornada:provision-admin', ['email' => 'not-an-email'])
            ->expectsOutputToContain('Informe um endereço de e-mail válido')
            ->assertExitCode(Command::FAILURE);

        $this->assertDatabaseMissing('TB_USUARIO', ['DS_EMAIL' => 'not-an-email']);
    }
}

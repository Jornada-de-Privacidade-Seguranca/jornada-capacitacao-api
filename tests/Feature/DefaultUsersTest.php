<?php

namespace Tests\Feature;

use App\Models\Usuario;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DefaultUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_does_not_create_a_default_administrator_user(): void
    {
        $this->assertDatabaseMissing('TB_USUARIO', ['DS_EMAIL' => 'admin@jornada.local']);
    }

    public function test_security_migration_disables_the_legacy_admin_account_on_existing_installations(): void
    {
        $legacyAdmin = Usuario::query()->create([
            'FK_TIPO_PERFIL' => 1,
            'FK_TIPO_USUARIO' => 1,
            'NO_USUARIO' => 'Legacy Administrator',
            'NO_ORGAO_EMPRESA' => 'Jornada',
            'NO_SETOR' => 'Administracao',
            'DS_EMAIL' => 'admin@jornada.local',
            'DS_SENHA' => Hash::make('legacy-password'),
            'ST_ATIVO' => 1,
        ]);
        $currentAdmin = Usuario::query()->create([
            'FK_TIPO_PERFIL' => 1,
            'FK_TIPO_USUARIO' => 1,
            'NO_USUARIO' => 'Provisioned Administrator',
            'NO_ORGAO_EMPRESA' => 'Jornada',
            'NO_SETOR' => 'Administracao',
            'DS_EMAIL' => 'current.admin@example.com',
            'DS_SENHA' => Hash::make('unique-password'),
            'ST_ATIVO' => 1,
        ]);
        $this->actingAs($legacyAdmin);

        $migration = require database_path('migrations/2026_12_28_000000_disable_legacy_admin_account.php');
        $migration->up();

        $this->assertSame(0, (int) $legacyAdmin->fresh()->ST_ATIVO);
        $this->assertNull($legacyAdmin->fresh()->DS_SENHA);
        $this->assertSame(1, (int) $currentAdmin->fresh()->ST_ATIVO);
        $this->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'ACCOUNT_NOT_ACTIVATED');
    }

    public function test_migration_creates_default_common_user(): void
    {
        $user = Usuario::query()
            ->where('DS_EMAIL', 'user@jornada.local')
            ->firstOrFail();

        $this->assertSame(2, (int) $user->FK_TIPO_USUARIO);
        $this->assertSame(1, (int) $user->ST_ATIVO);
        $this->assertTrue(Hash::check('usere123', (string) $user->DS_SENHA));

        $this->postJsonWithCsrf('/api/auth/login', [
            'email' => 'user@jornada.local',
            'password' => 'usere123',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email', 'user@jornada.local')
            ->assertJsonPath('data.role', 'common_user')
            ->assertJsonPath('data.profile.id', 3)
            ->assertJsonPath('data.profile.name', 'Usuário')
            ->assertJsonPath('data.profile.permissions', ['journeys.take', 'results.view_own']);
    }

    public function test_user_activation_route_is_no_longer_registered(): void
    {
        $this->patchJson('/api/users/1/activate')
            ->assertNotFound();
    }
}

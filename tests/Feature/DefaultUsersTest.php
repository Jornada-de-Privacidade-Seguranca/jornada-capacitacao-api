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

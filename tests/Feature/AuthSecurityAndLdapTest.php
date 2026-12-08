<?php

namespace Tests\Feature;

use App\Domain\Solicitudes\Services\LdapAuthenticator;
use App\Filament\Pages\Auth\Login as FilamentLoginPage;
use App\Models\Motorista;
use App\Models\TipoLicencia;
use App\Models\UnidadSolicitante;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Mockery;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthSecurityAndLdapTest extends TestCase
{
    use DatabaseTransactions;

    private function ensureRoles(): void
    {
        foreach ([
            'super_admin',
            'admin',
            'jefe',
            'operativo',
            'liquidador',
            'ti',
            'solicitante',
            'motorista',
            'propietario_vehiculo',
            'bancada',
        ] as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }
    }

    public function test_ldap_username_normalization_strips_domain_email_and_spaces(): void
    {
        $this->assertSame('jperez', LdapAuthenticator::normalizeUsername('  jperez  '));
        $this->assertSame('jperez', LdapAuthenticator::normalizeUsername('ASAMBLEA\\JPerez'));
        $this->assertSame('jperez', LdapAuthenticator::normalizeUsername('JPerez@asamblea.gob.sv'));
        $this->assertSame('jefe.transporte', LdapAuthenticator::normalizeUsername('  JEFE.TRANSPORTE '));
    }

    public function test_can_access_panel_allows_staff_including_ti_and_liquidador_and_blocks_jefe_solicitante_motorista_and_inactive(): void
    {
        $this->ensureRoles();
        $panel = Mockery::mock(Panel::class);

        foreach (['super_admin', 'admin', 'operativo', 'liquidador', 'ti'] as $allowedRole) {
            $user = User::factory()->create(['activo' => true]);
            $user->assignRole($allowedRole);

            $this->assertTrue(
                $user->canAccessPanel($panel),
                "El rol {$allowedRole} debería poder acceder al panel Filament."
            );
        }

        foreach (['jefe', 'solicitante', 'motorista', 'propietario_vehiculo', 'bancada'] as $blockedRole) {
            $user = User::factory()->create(['activo' => true]);
            $user->assignRole($blockedRole);

            $this->assertFalse(
                $user->canAccessPanel($panel),
                "El rol {$blockedRole} NO debe poder acceder al panel Filament."
            );
        }

        $inactiveAdmin = User::factory()->create(['activo' => false]);
        $inactiveAdmin->assignRole('admin');
        $this->assertFalse($inactiveAdmin->canAccessPanel($panel));
    }

    public function test_jefe_gets_403_when_accessing_admin_panel_and_web_reports_but_can_login_via_api(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => false]);

        $jefe = User::factory()->create([
            'username' => 'jefe.bloqueo.test',
            'password' => Hash::make('ClaveJefe123'),
            'activo' => true,
        ]);
        $jefe->assignRole('jefe');

        $this->actingAs($jefe)
            ->get('/admin')
            ->assertStatus(403);

        $this->actingAs($jefe)
            ->get('/reportes/flota-vehicular/pdf')
            ->assertStatus(403);

        $this->postJson('/api/auth/login', [
            'username' => 'jefe.bloqueo.test',
            'password' => 'ClaveJefe123',
        ])->assertStatus(200)
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_propietario_vehiculo_and_bancada_receive_all_three_solicitud_flags_in_auth_endpoints(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => false]);

        $unidadRestringida = UnidadSolicitante::create([
            'codigo' => 'UNI-REST-01',
            'nombre' => 'Unidad Solo Transporte',
            'siglas' => 'UST',
            'estado' => true,
            'puede_solicitar_transporte' => true,
            'puede_solicitar_mantenimiento' => false,
            'puede_solicitar_combustible' => false,
        ]);

        $propietario = User::factory()->create([
            'username' => 'prop.vehiculo.test',
            'password' => Hash::make('ClaveProp123'),
            'unidad_solicitante_id' => $unidadRestringida->id,
            'activo' => true,
        ]);
        $propietario->assignRole('propietario_vehiculo');

        $loginProp = $this->postJson('/api/auth/login', [
            'username' => 'prop.vehiculo.test',
            'password' => 'ClaveProp123',
        ])->assertStatus(200)
            ->assertJsonPath('user.unidad.transporte', true)
            ->assertJsonPath('user.unidad.mantenimiento', true)
            ->assertJsonPath('user.unidad.combustible', true)
            ->assertJsonPath('user.permisos_solicitud.transporte', true)
            ->assertJsonPath('user.permisos_solicitud.mantenimiento', true)
            ->assertJsonPath('user.permisos_solicitud.combustible', true)
            ->assertJsonPath('user.permisos_solicitud.puede_indicar_solicitada_para', false);

        $this->withHeader('Authorization', 'Bearer '.$loginProp->json('token'))
            ->getJson('/api/auth/me')
            ->assertStatus(200)
            ->assertJsonPath('permisos_solicitud.combustible', true)
            ->assertJsonPath('permisos_solicitud.puede_indicar_solicitada_para', false);

        $bancada = User::factory()->create([
            'username' => 'asistente.bancada.test',
            'password' => Hash::make('ClaveBanc123'),
            'unidad_solicitante_id' => $unidadRestringida->id,
            'activo' => true,
        ]);
        $bancada->assignRole('bancada');

        $this->postJson('/api/auth/login', [
            'username' => 'asistente.bancada.test',
            'password' => 'ClaveBanc123',
        ])->assertStatus(200)
            ->assertJsonPath('user.unidad.transporte', true)
            ->assertJsonPath('user.unidad.mantenimiento', true)
            ->assertJsonPath('user.unidad.combustible', true)
            ->assertJsonPath('user.permisos_solicitud.puede_indicar_solicitada_para', true);
    }

    public function test_can_access_panel_has_no_local_environment_bypass(): void
    {
        $this->ensureRoles();
        $this->app['env'] = 'local';
        $panel = Mockery::mock(Panel::class);

        $solicitante = User::factory()->create(['activo' => true]);
        $solicitante->assignRole('solicitante');

        $this->assertFalse($solicitante->canAccessPanel($panel));
    }

    public function test_login_rate_limiter_isolates_attempts_by_username_on_shared_ip(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => false]);
        RateLimiter::clear('usuario.a|127.0.0.1');
        RateLimiter::clear('usuario.b|127.0.0.1');

        $userA = User::factory()->create([
            'username' => 'usuario.a',
            'password' => Hash::make('Correcta123!'),
            'activo' => true,
        ]);
        $userA->assignRole('solicitante');

        $userB = User::factory()->create([
            'username' => 'usuario.b',
            'password' => Hash::make('Correcta123!'),
            'activo' => true,
        ]);
        $userB->assignRole('solicitante');

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/login', [
                'username' => 'usuario.a',
                'password' => 'incorrecta',
            ])->assertStatus(401);
        }

        // El 6.º intento de usuario.a es bloqueado con 429...
        $this->postJson('/api/auth/login', [
            'username' => 'usuario.a',
            'password' => 'incorrecta',
        ])->assertStatus(429);

        // ...pero usuario.b en la misma IP compartida puede iniciar sesión sin problema.
        $this->postJson('/api/auth/login', [
            'username' => 'usuario.b',
            'password' => 'Correcta123!',
        ])->assertStatus(200);
    }

    public function test_motorista_authenticates_with_local_pin_even_when_ldap_is_enabled(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => true]);

        $ldapMock = Mockery::mock(LdapAuthenticator::class);
        $ldapMock->shouldNotReceive('authenticate');
        $this->app->instance(LdapAuthenticator::class, $ldapMock);

        $user = User::factory()->create([
            'username' => '77009901',
            'password' => Hash::make('4321'),
            'activo' => true,
        ]);
        $user->assignRole('motorista');

        $this->postJson('/api/auth/login', [
            'username' => '77009901',
            'password' => '4321',
        ])->assertStatus(200)
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_motorista_can_login_with_hyphenated_phone_number(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => true]);

        $ldapMock = Mockery::mock(LdapAuthenticator::class);
        $ldapMock->shouldNotReceive('authenticate');
        $this->app->instance(LdapAuthenticator::class, $ldapMock);

        $user = User::factory()->create([
            'username' => '77009902',
            'password' => Hash::make('1234'),
            'activo' => true,
        ]);
        $user->assignRole('motorista');

        $this->postJson('/api/auth/login', [
            'username' => '7700-9902',
            'password' => '1234',
        ])->assertStatus(200)
            ->assertJsonPath('user.username', '77009902');
    }

    public function test_inactive_user_cannot_login_and_existing_tokens_are_revoked_on_deactivation(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => false]);

        $user = User::factory()->create([
            'username' => 'solicitante.test',
            'password' => Hash::make('Clave12345'),
            'activo' => true,
        ]);
        $user->assignRole('solicitante');

        $login = $this->postJson('/api/auth/login', [
            'username' => 'solicitante.test',
            'password' => 'Clave12345',
        ])->assertStatus(200);

        $token = $login->json('token');

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(200);

        // Desactivar usuario revoca sus tokens activos.
        $user->update(['activo' => false]);

        $this->assertSame(0, $user->tokens()->count());

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(401);

        $this->postJson('/api/auth/login', [
            'username' => 'solicitante.test',
            'password' => 'Clave12345',
        ])->assertStatus(403);

        // Reactivar el usuario permite volver a iniciar sesión normalmente.
        $user->update(['activo' => true]);

        $this->postJson('/api/auth/login', [
            'username' => 'solicitante.test',
            'password' => 'Clave12345',
        ])->assertStatus(200)
            ->assertJsonStructure(['token']);
    }

    public function test_inactive_motorista_cannot_login_and_active_token_is_blocked_by_middleware(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => true]);

        $tipoLicencia = TipoLicencia::firstOrCreate(['nombre' => 'LIVIANA'], ['activo' => true]);

        $user = User::factory()->create([
            'username' => '77009903',
            'password' => Hash::make('5678'),
            'activo' => true,
        ]);
        $user->assignRole('motorista');

        $motorista = Motorista::create([
            'user_id' => $user->id,
            'tipo_licencia_id' => $tipoLicencia->id,
            'nombre' => 'MOTORISTA PRUEBA',
            'numero_empleado' => 999903,
            'telefono' => '7700-9903',
            'activo' => true,
        ]);

        $token = $user->createToken('vercel')->plainTextToken;

        // Simula desactivación directa en BD (sin disparar hook) para probar middleware cuenta.activa.
        Motorista::where('id', $motorista->id)->update(['activo' => false]);

        $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/auth/me')
            ->assertStatus(403);

        $this->postJson('/api/auth/login', [
            'username' => '77009903',
            'password' => '5678',
        ])->assertStatus(403);

        // Reactivar el motorista permite volver a iniciar sesión normalmente.
        $motorista->update(['activo' => true]);

        $this->postJson('/api/auth/login', [
            'username' => '77009903',
            'password' => '5678',
        ])->assertStatus(200)
            ->assertJsonStructure(['token']);
    }

    public function test_new_ldap_user_authenticates_only_once_without_double_bind(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => true]);

        $ldapMock = Mockery::mock(LdapAuthenticator::class);
        $ldapMock->shouldReceive('authenticate')
            ->once()
            ->with('nuevo.ad', 'ClaveAD123')
            ->andReturn(true);
        $ldapMock->shouldReceive('findUser')
            ->once()
            ->with('nuevo.ad')
            ->andReturn([
                'username' => 'nuevo.ad',
                'name' => 'Empleado Nuevo AD',
                'email' => 'nuevo.ad@asamblea.gob.sv',
            ]);
        $this->app->instance(LdapAuthenticator::class, $ldapMock);

        $this->postJson('/api/auth/login', [
            'username' => 'ASAMBLEA\\Nuevo.AD',
            'password' => 'ClaveAD123',
        ])->assertStatus(200)
            ->assertJsonPath('user.username', 'nuevo.ad')
            ->assertJsonPath('user.unidad', null);

        $this->assertDatabaseHas('users', [
            'username' => 'nuevo.ad',
            'email' => 'nuevo.ad@asamblea.gob.sv',
            'activo' => 1,
        ]);
    }

    public function test_ldap_email_collision_returns_401_instead_of_500(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => true]);

        User::factory()->create([
            'username' => 'otro.usuario',
            'email' => 'colision@asamblea.gob.sv',
            'activo' => true,
        ]);

        $ldapMock = Mockery::mock(LdapAuthenticator::class);
        $ldapMock->shouldReceive('authenticate')->once()->andReturn(true);
        $ldapMock->shouldReceive('findUser')->once()->andReturn([
            'username' => 'nuevo.colision',
            'name' => 'Usuario Colision',
            'email' => 'colision@asamblea.gob.sv',
        ]);
        $this->app->instance(LdapAuthenticator::class, $ldapMock);

        $this->postJson('/api/auth/login', [
            'username' => 'nuevo.colision',
            'password' => 'ClaveAD123',
        ])->assertStatus(401);
    }

    public function test_web_reports_redirect_guests_to_admin_login_and_block_solicitante_with_403(): void
    {
        $this->ensureRoles();

        $this->get('/reportes/flota-vehicular/pdf')
            ->assertRedirect('/admin/login');

        $solicitante = User::factory()->create(['activo' => true]);
        $solicitante->assignRole('solicitante');

        $this->actingAs($solicitante)
            ->get('/reportes/flota-vehicular/pdf')
            ->assertStatus(403);
    }

    public function test_web_exception_returns_html_while_api_exception_returns_json(): void
    {
        $this->get('/ruta-web-inexistente-prueba-404')
            ->assertStatus(404)
            ->assertHeaderMissing('Content-Type', 'application/json');

        $this->getJson('/api/ruta-api-inexistente-prueba-404')
            ->assertStatus(404)
            ->assertJson(['message' => 'Resource not found']);
    }

    public function test_motorista_activation_saves_phone_and_temporary_pin_in_motoristas_catalog(): void
    {
        $this->ensureRoles();
        $tipoLicencia = TipoLicencia::firstOrCreate(['nombre' => 'LIVIANA'], ['activo' => true]);

        $motorista = Motorista::create([
            'tipo_licencia_id' => $tipoLicencia->id,
            'nombre' => 'MOTORISTA AUTO REGISTRO',
            'numero_empleado' => 888001,
            'telefono' => null,
            'activo' => true,
        ]);

        $response = $this->postJson('/api/auth/motorista/activar-cuenta', [
            'numero_expediente' => '888001',
            'telefono' => '7700-8801',
        ])->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.username', '77008801');

        $pinTemporal = $response->json('data.pin_temporal');
        $motorista->refresh();

        $this->assertNotNull($motorista->user_id);
        $this->assertSame('7700-8801', $motorista->telefono);
        $this->assertSame($pinTemporal, $motorista->pin_acceso);

        // Al cambiar a su PIN definitivo, también se actualiza pin_acceso en el catálogo.
        $token = $motorista->user->createToken('app')->plainTextToken;
        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/auth/motorista/cambiar-pin-inicial', [
                'pin' => '4589',
                'pin_confirmation' => '4589',
            ])->assertStatus(200)
            ->assertJsonPath('status', true);

        $motorista->refresh();
        $this->assertSame('4589', $motorista->pin_acceso);
        $this->assertFalse((bool) $motorista->user->fresh()->debe_cambiar_password);

        // Una vez activado, no permite volver a activar ni sobrescribir teléfono/PIN.
        $this->postJson('/api/auth/motorista/activar-cuenta', [
            'numero_expediente' => '888001',
            'telefono' => '7999-9999',
        ])->assertStatus(422)
            ->assertJsonPath('status', false);

        $motorista->refresh();
        $this->assertSame('7700-8801', $motorista->telefono);
        $this->assertSame('4589', $motorista->pin_acceso);
    }

    public function test_motorista_activation_rejects_phone_without_digits(): void
    {
        $this->ensureRoles();
        $tipoLicencia = TipoLicencia::firstOrCreate(['nombre' => 'LIVIANA'], ['activo' => true]);

        Motorista::create([
            'tipo_licencia_id' => $tipoLicencia->id,
            'nombre' => 'MOTORISTA TELEFONO INVALIDO',
            'numero_empleado' => 888002,
            'telefono' => null,
            'activo' => true,
        ]);

        $this->postJson('/api/auth/motorista/activar-cuenta', [
            'numero_expediente' => '888002',
            'telefono' => '---',
        ])->assertStatus(422)
            ->assertJson(['status' => false]);
    }

    public function test_internal_manuals_route_requires_super_admin_or_ti_role(): void
    {
        $this->ensureRoles();

        $this->get('/manuales-internos/manual-super-admin')
            ->assertRedirect('/admin/login');

        $operativo = User::factory()->create(['activo' => true]);
        $operativo->assignRole('operativo');

        $this->actingAs($operativo)
            ->get('/manuales-internos/manual-super-admin')
            ->assertStatus(403);

        $ti = User::factory()->create(['activo' => true]);
        $ti->assignRole('ti');

        $this->actingAs($ti)
            ->get('/manuales-internos/manual-super-admin')
            ->assertStatus(200);

        $this->actingAs($ti)
            ->get('/manuales-internos/no-existe')
            ->assertStatus(404);
    }

    public function test_can_access_panel_matches_role_names_case_insensitively(): void
    {
        Role::firstOrCreate(['name' => 'Liquidador', 'guard_name' => 'web']);
        $panel = Mockery::mock(Panel::class);

        $user = User::factory()->create(['activo' => true]);
        $user->assignRole('Liquidador');

        $this->assertTrue($user->canAccessPanel($panel));
    }

    public function test_filament_login_returns_validation_error_instead_of_403_or_419_when_user_cannot_access_panel(): void
    {
        $this->ensureRoles();
        config(['ldap.enabled' => false]);

        $solicitante = User::factory()->create([
            'username' => 'solicitante.panel.test',
            'password' => Hash::make('Clave12345'),
            'activo' => true,
        ]);
        $solicitante->assignRole('solicitante');

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        Livewire::test(FilamentLoginPage::class)
            ->set('data.username', 'solicitante.panel.test')
            ->set('data.password', 'Clave12345')
            ->call('authenticate')
            ->assertHasErrors(['data.username']);

        $this->assertGuest();
    }
}

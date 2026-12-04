<?php

namespace Tests\Feature;

use App\Models\AsignacionVehiculoMotorista;
use App\Models\Motorista;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolicitudCombustibleTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operativo', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    private function createVehiculoWithMotorista(): array
    {
        $vehiculo = Vehiculo::factory()->create();
        $motorista = Motorista::factory()->create();

        AsignacionVehiculoMotorista::create([
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'desde' => now()->subMonth(),
            'hasta' => null,
            'vigente' => true,
        ]);

        return ['vehiculo' => $vehiculo, 'motorista' => $motorista];
    }

    public function test_usuario_puede_crear_solicitud_combustible(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        ['vehiculo' => $vehiculo, 'motorista' => $motorista] = $this->createVehiculoWithMotorista();

        $payload = [
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'destino_actividad' => 'Ruta San Salvador - Santa Ana',
            'fecha_solicitud' => now()->toDateString(),
            'cantidad_combustible' => 45.5,
        ];

        $response = $this->postJson('/api/solicitudes-combustible', $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('solicitudes_combustible', [
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'solicitante_id' => $user->id,
            'cantidad_combustible' => 45.5,
        ]);
    }

    public function test_creacion_falla_sin_campos_requeridos(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/solicitudes-combustible', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'vehiculo_id',
            'destino_actividad',
            'fecha_solicitud',
            'cantidad_combustible',
        ]);
    }
}

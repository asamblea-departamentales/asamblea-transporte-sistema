<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehiculo;
use App\Models\VehTipoMantenimiento;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolicitudMantenimientoTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operativo', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_usuario_puede_crear_solicitud_mantenimiento(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $vehiculo = Vehiculo::factory()->create();
        $tipoMantenimiento = VehTipoMantenimiento::firstOrCreate(
            ['nombre' => 'Cambio de Aceite'],
            ['activo' => true]
        );

        $payload = [
            'vehiculo_id' => $vehiculo->id,
            'veh_tipo_mantenimiento_id' => $tipoMantenimiento->id,
            'tipo_solicitud' => 'taller',
            'detalle' => 'El vehículo presenta ruidos extraños en el motor, necesita revisión urgente.',
            'fecha_sugerida' => now()->addWeek()->toDateString(),
            'costo_estimado' => 150.00,
            'observaciones' => 'Priorizar por ser vehículo de uso diario.',
        ];

        $response = $this->postJson('/api/solicitudes-mantenimiento', $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('solicitudes_mantenimiento', [
            'vehiculo_id' => $vehiculo->id,
            'veh_tipo_mantenimiento_id' => $tipoMantenimiento->id,
            'solicitante_id' => $user->id,
            'tipo_solicitud' => 'taller',
        ]);
    }

    public function test_creacion_falla_sin_campos_requeridos(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/solicitudes-mantenimiento', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'vehiculo_id',
            'veh_tipo_mantenimiento_id',
            'tipo_solicitud',
            'detalle',
            'fecha_sugerida',
        ]);
    }
}

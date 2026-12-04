<?php

namespace Tests\Feature;

use App\Models\SolicitudTransporte;
use App\Models\TipoVehiculo;
use App\Models\UnidadSolicitante;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SolicitudTransporteTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operativo', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    private function createUnidad(): UnidadSolicitante
    {
        return UnidadSolicitante::firstOrCreate(
            ['codigo' => 'DPT-001'],
            [
                'nombre' => 'Dirección General',
                'siglas' => 'DG',
                'estado' => true,
                'puede_solicitar_transporte' => true,
                'puede_solicitar_mantenimiento' => true,
                'puede_solicitar_combustible' => true,
            ]
        );
    }

    public function test_usuario_puede_crear_solicitud_transporte(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $unidad = $this->createUnidad();
        $tipoVehiculo = TipoVehiculo::firstOrCreate(['nombre' => 'Camioneta'], ['activo' => true]);

        $payload = [
            'unidad_solicitante_id' => $unidad->id,
            'motivo_actividad' => 'Reunión de trabajo fuera de la oficina',
            'origen' => 'San Salvador',
            'destino_principal' => 'Santa Tecla',
            'fecha_salida' => now()->addWeek()->toDateTimeString(),
            'fecha_retorno' => now()->addWeek()->addHours(4)->toDateTimeString(),
            'cantidad_personas' => 3,
            'prioridad' => 'alta',
            'tipo_vehiculo' => 'Camioneta',
            'encargado' => 'Juan Pérez',
        ];

        $response = $this->postJson('/api/solicitudes-transporte', $payload);

        $response->assertStatus(201);

        $this->assertDatabaseHas('solicitud_transportes', [
            'unidad_solicitante_id' => $unidad->id,
            'solicitante_id' => $user->id,
            'motivo_actividad' => 'Reunión de trabajo fuera de la oficina',
            'origen' => 'San Salvador',
            'destino' => 'Santa Tecla',
            'cantidad_personas' => 3,
        ]);
    }

    public function test_creacion_falla_sin_campos_requeridos(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $response = $this->postJson('/api/solicitudes-transporte', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'unidad_solicitante_id',
            'motivo_actividad',
            'origen',
            'destino_principal',
            'fecha_salida',
            'cantidad_personas',
            'prioridad',
            'tipo_vehiculo',
            'encargado',
        ]);
    }

    public function test_jefe_puede_aprobar_solicitud(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $solicitante->assignRole('admin');

        $jefe = User::factory()->create();
        $jefe->assignRole('jefe');

        $unidad = $this->createUnidad();
        $tipoVehiculo = TipoVehiculo::firstOrCreate(['nombre' => 'Camioneta'], ['activo' => true]);

        Sanctum::actingAs($solicitante);

        $payload = [
            'unidad_solicitante_id' => $unidad->id,
            'motivo_actividad' => 'Reunión importante',
            'origen' => 'San Salvador',
            'destino_principal' => 'Santa Ana',
            'fecha_salida' => now()->addWeek()->toDateTimeString(),
            'fecha_retorno' => now()->addWeek()->addHours(4)->toDateTimeString(),
            'cantidad_personas' => 2,
            'prioridad' => 'alta',
            'tipo_vehiculo' => 'Camioneta',
            'encargado' => 'Carlos López',
        ];

        $createResponse = $this->postJson('/api/solicitudes-transporte', $payload);
        $createResponse->assertStatus(201);

        $solicitud = SolicitudTransporte::where('solicitante_id', $solicitante->id)->first();
        $this->assertNotNull($solicitud);
        $this->assertEquals('pendiente', $solicitud->estado->value);

        Sanctum::actingAs($jefe);

        $aprobarResponse = $this->postJson("/api/solicitudes-transporte/{$solicitud->codigo}/aprobar");
        $aprobarResponse->assertStatus(200);

        $solicitud->refresh();
        $this->assertEquals('aprobada', $solicitud->estado->value);
    }
}

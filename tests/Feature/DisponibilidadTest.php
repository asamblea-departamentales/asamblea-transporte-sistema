<?php

namespace Tests\Feature;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Models\AsignacionVehiculoMotorista;
use App\Models\Motorista;
use App\Models\SolicitudTransporte;
use App\Models\TipoVehiculo;
use App\Models\UnidadSolicitante;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DisponibilidadTest extends TestCase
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

    public function test_asignacion_rechaza_vehiculo_no_disponible(): void
    {
        $this->setUpRoles();

        $operativo = User::factory()->create();
        $operativo->assignRole('operativo');

        $vehiculo = Vehiculo::factory()->create();
        $motorista = Motorista::factory()->create();
        TipoVehiculo::firstOrCreate(['nombre' => 'Camioneta'], ['activo' => true]);

        AsignacionVehiculoMotorista::create([
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'desde' => now()->subMonth(),
            'hasta' => null,
            'vigente' => true,
        ]);

        $unidad = $this->createUnidad();

        $solicitante = User::factory()->create();
        $solicitante->assignRole('admin');

        $solicitudOcupada = SolicitudTransporte::create([
            'unidad_solicitante_id' => $unidad->id,
            'solicitante_id' => $solicitante->id,
            'motivo_actividad' => 'Viaje existente',
            'origen' => 'San Salvador',
            'destino' => 'Santa Ana',
            'fecha_salida' => now()->addDays(5),
            'fecha_retorno' => now()->addDays(5)->addHours(4),
            'cantidad_personas' => 2,
            'prioridad' => 'media',
            'prioridad_grupo' => 'media',
            'estado' => EstadoSolicitudEnum::EN_EJECUCION,
            'tipo_vehiculo_nombre' => 'Camioneta',
            'encargado' => 'Test User',
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'horas_estimadas' => 4.0,
        ]);

        $vehiculo->refresh();
        $this->assertFalse($vehiculo->esta_disponible, 'El vehículo con viaje activo debería estar marcado como no disponible.');

        $solicitudNueva = SolicitudTransporte::create([
            'unidad_solicitante_id' => $unidad->id,
            'solicitante_id' => $solicitante->id,
            'motivo_actividad' => 'Nueva solicitud',
            'origen' => 'San Salvador',
            'destino' => 'Sonsonate',
            'fecha_salida' => now()->addDays(5),
            'fecha_retorno' => now()->addDays(5)->addHours(3),
            'cantidad_personas' => 1,
            'prioridad' => 'media',
            'prioridad_grupo' => 'media',
            'estado' => EstadoSolicitudEnum::EN_REVISION,
            'tipo_vehiculo_nombre' => 'Camioneta',
            'encargado' => 'Test User',
            'horas_estimadas' => 3.0,
        ]);

        Sanctum::actingAs($operativo);

        $response = $this->postJson("/api/solicitudes-transporte/{$solicitudNueva->codigo}/asignar-recursos", [
            'vehiculo_id' => $vehiculo->id,
            'motorista_id' => $motorista->id,
            'justificacion' => 'Asignación de prueba con vehículo ocupado',
        ]);

        $response->assertStatus(422);
        $response->assertJson(['message' => "El vehículo {$vehiculo->placa} seleccionado ya no está disponible."]);
    }
}

<?php

namespace Tests\Feature;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Services\Lotes\LoteCombustibleService;
use App\Domain\Solicitudes\Services\SolicitudCombustibleService;
use App\Models\ContratoCombustible;
use App\Models\HistorialEstado;
use App\Models\SerieCarga;
use App\Models\SolicitudCombustible;
use App\Models\User;
use App\Models\Vehiculo;
use App\Notifications\SolicitudEstadoActualizada;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LoteCombustibleNotificacionTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
    }

    private function createSolicitudAprobada(User $solicitante, Vehiculo $vehiculo): SolicitudCombustible
    {
        return SolicitudCombustible::factory()->aprobada()->create([
            'solicitante_id' => $solicitante->id,
            'vehiculo_id' => $vehiculo->id,
            'fecha_solicitud' => now()->toDateString(),
        ]);
    }

    private function createContratoYSerie(): array
    {
        $contrato = ContratoCombustible::create([
            'numero_contrato' => 'CT-TEST-'.fake()->unique()->numberBetween(1000, 9999),
            'nombre' => 'Contrato de prueba',
            'monto_inicial' => 100000,
            'monto_disponible' => 100000,
            'fecha_inicio' => now()->startOfMonth()->toDateString(),
            'fecha_fin' => now()->addYear()->toDateString(),
            'activo' => true,
            'observaciones' => null,
        ]);

        $serie = SerieCarga::create([
            'contrato_id' => $contrato->id,
            'nombre' => 'SERIE-TEST-'.fake()->unique()->numberBetween(1000, 9999),
            'valor' => 100,
            'valor_compra' => 90,
            'fecha_emision' => now()->toDateString(),
            'fecha_vencimiento' => now()->addYear()->toDateString(),
            'fecha_recibido' => now()->toDateString(),
            'correlativo_inicio' => 1,
            'correlativo_fin' => 100,
            'cantidad' => 100,
            'correlativo_actual' => 1,
            'observaciones' => null,
            'activo' => true,
        ]);

        return [$contrato, $serie];
    }

    private function completarLoteConSolicitud(SolicitudCombustible $solicitud, int $operadorId): void
    {
        Sanctum::actingAs(User::findOrFail($operadorId));

        [$contrato, $serie] = $this->createContratoYSerie();

        $service = app(LoteCombustibleService::class);
        $lote = $service->crearLote(['fecha' => now()->toDateString()], $operadorId);

        $detalle = $service->agregarVehiculo($lote->id, [
            'vehiculo_id' => $solicitud->vehiculo_id,
            'solicitud_combustible_id' => $solicitud->id,
            'monto_asignado' => 500,
            'numero_ticket' => $solicitud->ticket,
        ]);

        $detalle->update([
            'numero_serie' => $serie->nombre,
            'numero_contrato' => $contrato->numero_contrato,
            'tipo_combustible_id' => $solicitud->vehiculo->veh_tipo_combustible_id,
            'cantidad_galones' => 5,
        ]);

        $service->finalizarLote($lote->id, $operadorId);
        $service->iniciarAsignacion($lote->id, $operadorId);
        $service->completarLote($lote->id, $operadorId);
    }

    public function test_completar_lote_cambia_solicitud_a_asignada(): void
    {
        $solicitante = User::factory()->create();
        $operador = User::factory()->create();
        $vehiculo = Vehiculo::factory()->create();
        $solicitud = $this->createSolicitudAprobada($solicitante, $vehiculo);

        $this->completarLoteConSolicitud($solicitud, $operador->id);

        $this->assertSame(
            EstadoSolicitudEnum::ASIGNADA->value,
            $solicitud->fresh()->estado->value
        );
    }

    public function test_completar_lote_notifica_exactamente_una_vez_al_solicitante(): void
    {
        $solicitante = User::factory()->create();
        $operador = User::factory()->create();
        $vehiculo = Vehiculo::factory()->create();
        $solicitud = $this->createSolicitudAprobada($solicitante, $vehiculo);

        $this->completarLoteConSolicitud($solicitud, $operador->id);

        $count = DB::table('notifications')
            ->where('type', SolicitudEstadoActualizada::class)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $solicitante->id)
            ->count();

        $this->assertSame(1, $count);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudEstadoActualizada::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $solicitante->id,
            'data->tipo' => 'asignada',
            'data->modulo' => 'combustible',
        ]);
    }

    public function test_completar_lote_registra_un_unico_historial_de_estado(): void
    {
        $solicitante = User::factory()->create();
        $operador = User::factory()->create();
        $vehiculo = Vehiculo::factory()->create();
        $solicitud = $this->createSolicitudAprobada($solicitante, $vehiculo);

        $this->completarLoteConSolicitud($solicitud, $operador->id);

        $count = HistorialEstado::query()
            ->where('entidad_tipo', 'solicitud_combustible')
            ->where('entidad_id', $solicitud->id)
            ->where('estado_nuevo', EstadoSolicitudEnum::ASIGNADA->value)
            ->count();

        $this->assertSame(1, $count);
    }

    public function test_observar_registra_exactamente_un_historial_y_una_notificacion(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $jefe = User::factory()->create();
        $jefe->assignRole('jefe');

        $vehiculo = Vehiculo::factory()->create();
        $solicitud = SolicitudCombustible::factory()->pendiente()->create([
            'solicitante_id' => $solicitante->id,
            'vehiculo_id' => $vehiculo->id,
        ]);

        app(SolicitudCombustibleService::class)
            ->observar($solicitud, $jefe->id, 'Observación de prueba');

        $this->assertSame(EstadoSolicitudEnum::EN_REVISION->value, $solicitud->fresh()->estado->value);

        $historial = HistorialEstado::query()
            ->where('entidad_tipo', 'solicitud_combustible')
            ->where('entidad_id', $solicitud->id)
            ->get();

        $this->assertCount(1, $historial);
        $this->assertSame(EstadoSolicitudEnum::PENDIENTE->value, $historial[0]->estado_anterior);
        $this->assertSame(EstadoSolicitudEnum::EN_REVISION->value, $historial[0]->estado_nuevo);

        $count = DB::table('notifications')
            ->where('type', SolicitudEstadoActualizada::class)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $solicitante->id)
            ->count();

        $this->assertSame(1, $count);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudEstadoActualizada::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $solicitante->id,
            'data->tipo' => 'observada',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Services\SolicitudWorkflowService;
use App\Models\Motorista;
use App\Models\SolicitudTransporte;
use App\Models\TipoVehiculo;
use App\Models\UnidadSolicitante;
use App\Models\User;
use App\Notifications\SolicitudEstadoActualizada;
use App\Notifications\SolicitudPendienteAprobacion;
use App\Notifications\ViajeAsignado;
use App\Notifications\ViajeProgramado;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NotificacionesInAppTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operativo', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'ti', 'guard_name' => 'web']);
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

    private function createSolicitud(EstadoSolicitudEnum $estado, int $solicitanteId): SolicitudTransporte
    {
        TipoVehiculo::firstOrCreate(['nombre' => 'Camioneta'], ['activo' => true]);

        return SolicitudTransporte::create([
            'unidad_solicitante_id' => $this->createUnidad()->id,
            'solicitante_id' => $solicitanteId,
            'motivo_actividad' => 'Reunión de trabajo',
            'origen' => 'San Salvador',
            'destino' => 'Santa Ana',
            'fecha_salida' => now()->addWeek()->toDateTimeString(),
            'fecha_retorno' => now()->addWeek()->addHours(4)->toDateTimeString(),
            'cantidad_personas' => 2,
            'prioridad' => 'media',
            'prioridad_grupo' => 'media',
            'estado' => $estado,
            'tipo_vehiculo_nombre' => 'Camioneta',
            'encargado' => 'Test User',
        ]);
    }

    public function test_aprobacion_notifica_al_solicitante_en_app(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $jefe = User::factory()->create(['activo' => true]);
        $jefe->assignRole('jefe');

        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::PENDIENTE, $solicitante->id);

        Sanctum::actingAs($jefe);

        $response = $this->postJson("/api/solicitudes-transporte/{$solicitud->codigo}/aprobar");
        $response->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudEstadoActualizada::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $solicitante->id,
            'data->tipo' => 'aprobada',
            'data->modulo' => 'transporte',
        ]);
    }

    public function test_pre_aprobacion_notifica_a_jefatura_y_solicitante(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $jefe = User::factory()->create(['activo' => true]);
        $jefe->assignRole('jefe');
        $admin = User::factory()->create(['activo' => true]);
        $admin->assignRole('admin');

        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::EN_REVISION, $solicitante->id);

        $workflow = app(SolicitudWorkflowService::class);
        $workflow->transicionar($solicitud, EstadoSolicitudEnum::PRE_APROBADA, $jefe, null, ['accion' => 'pre_aprobar']);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudPendienteAprobacion::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $jefe->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudPendienteAprobacion::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $admin->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'type' => SolicitudEstadoActualizada::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $solicitante->id,
            'data->tipo' => 'pre_aprobada',
        ]);
    }

    public function test_me_notificaciones_devuelve_la_lista_del_usuario(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::PENDIENTE, $user->id);

        $user->notify(new SolicitudEstadoActualizada($solicitud, 'aprobada'));
        $user->notify(new SolicitudEstadoActualizada($solicitud, 'asignada'));

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/me/notificaciones?per_page=20');

        $response->assertStatus(200);
        $response->assertJsonCount(2, 'data');
        $response->assertJsonFragment(['tipo' => 'aprobada']);
        $response->assertJsonFragment(['tipo' => 'asignada']);
        $response->assertJsonFragment(['modulo' => 'transporte']);
    }

    public function test_marcar_todas_las_notificaciones_como_leidas(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::PENDIENTE, $user->id);

        $user->notify(new SolicitudEstadoActualizada($solicitud, 'rechazada'));
        $user->notify(new SolicitudPendienteAprobacion($solicitud));

        Sanctum::actingAs($user);

        $response = $this->putJson('/api/me/notificaciones/marcar-todas');
        $response->assertStatus(200);

        $user->unsetRelation('notifications');
        $user->unsetRelation('unreadNotifications');
        $user->unsetRelation('readNotifications');

        $this->assertSame(0, $user->unreadNotifications->count());
        $this->assertSame(2, $user->readNotifications->count());
    }

    public function test_aprobar_con_motorista_asignado_genera_viaje_asignado(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $jefe = User::factory()->create(['activo' => true]);
        $jefe->assignRole('jefe');
        $motorista = Motorista::factory()->create();

        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::PENDIENTE, $solicitante->id);
        $solicitud->update(['motorista_id' => $motorista->id]);

        Sanctum::actingAs($jefe);

        $response = $this->postJson("/api/solicitudes-transporte/{$solicitud->codigo}/aprobar");
        $response->assertStatus(200);

        $this->assertDatabaseHas('notifications', [
            'type' => ViajeAsignado::class,
            'notifiable_type' => Motorista::class,
            'notifiable_id' => $motorista->id,
        ]);
    }

    public function test_programar_genera_viaje_programado_y_no_viaje_asignado(): void
    {
        $this->setUpRoles();

        $solicitante = User::factory()->create();
        $jefe = User::factory()->create(['activo' => true]);
        $jefe->assignRole('jefe');
        $motorista = Motorista::factory()->create();

        $solicitud = $this->createSolicitud(EstadoSolicitudEnum::PRE_APROBADA, $solicitante->id);
        $solicitud->update(['motorista_id' => $motorista->id]);

        $workflow = app(SolicitudWorkflowService::class);
        $workflow->transicionar($solicitud, EstadoSolicitudEnum::PROGRAMADA, $jefe, null, ['accion' => 'programar']);

        $this->assertDatabaseHas('notifications', [
            'type' => ViajeProgramado::class,
            'notifiable_type' => Motorista::class,
            'notifiable_id' => $motorista->id,
        ]);

        $viajesAsignados = DB::table('notifications')
            ->where('type', ViajeAsignado::class)
            ->where('notifiable_type', Motorista::class)
            ->where('notifiable_id', $motorista->id)
            ->count();

        $this->assertSame(0, $viajesAsignados);
    }
}

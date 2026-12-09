<?php

// -----------------------------------------------------------------------------
// CONTROLADOR DE VIAJES DEL MOTORISTA
// -----------------------------------------------------------------------------
// Este controlador permite al motorista gestionar sus propios viajes desde
// el sistema: iniciar un viaje, registrar la llegada al destino, iniciar
// el retorno y finalizar el viaje. Cada paso registra la hora exacta en
// que ocurrió y guarda un historial de lo que sucedió.

namespace App\Http\Controllers\Api;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Events\SolicitudEstadoCambiado;
use App\Domain\Solicitudes\Services\EstadoFlotaService;
use App\Domain\Solicitudes\Services\SolicitudTransporteService;
use App\Http\Controllers\Controller;
use App\Models\BitacoraEvento;
use App\Models\SolicitudTransporte;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class MotoristaViajeController extends Controller
{
    public function __construct(
        protected SolicitudTransporteService $service
    ) {}

    private function verificarOwnership(SolicitudTransporte $solicitud): void
    {
        $motorista = Auth::user()->motorista;
        if (! $motorista || $solicitud->motorista_id !== $motorista->id) {
            abort(Response::HTTP_FORBIDDEN, 'Este viaje no te está asignado.');
        }
    }

    private function resolverTimestampReal(Request $request): Carbon
    {
        $raw = $request->input('timestamp_real');
        if (empty($raw)) {
            return now();
        }

        return Carbon::parse($raw)->timezone(config('app.timezone'));
    }

    public function iniciar(Request $request, SolicitudTransporte $solicitud)
    {
        $this->verificarOwnership($solicitud);

        $request->validate([
            'timestamp_real' => 'nullable|date_format:Y-m-d\TH:i:s.v\Z,Y-m-d H:i:s',
        ]);

        return DB::transaction(function () use ($solicitud, $request) {
            $solicitud = SolicitudTransporte::lockForUpdate()->findOrFail($solicitud->id);

            if (! in_array($solicitud->estado, [
                EstadoSolicitudEnum::PROGRAMADA,
                EstadoSolicitudEnum::APROBADA,
                EstadoSolicitudEnum::ASIGNADA,
            ], true)) {
                return response()->json([
                    'message' => 'El viaje no está en un estado que permita iniciarlo.',
                ], 422);
            }

            $anterior = $solicitud->estado;
            $solicitud->estado = EstadoSolicitudEnum::EN_EJECUCION;
            $solicitud->fecha_salida_real = $this->resolverTimestampReal($request);
            $solicitud->save();

            app(EstadoFlotaService::class)->aplicarPorEstado($solicitud);

            SolicitudEstadoCambiado::dispatch(
                $solicitud,
                $anterior,
                EstadoSolicitudEnum::EN_EJECUCION,
                Auth::user(),
                ['comentario' => 'Viaje iniciado por el motorista.', 'accion' => 'iniciar_viaje'],
            );

            BitacoraEvento::create([
                'entidad_tipo' => 'solicitud_transporte',
                'entidad_id' => $solicitud->id,
                'accion' => 'INICIAR_VIAJE_MOTORISTA',
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'message' => 'Viaje iniciado.',
                'fecha_salida_real' => $solicitud->fecha_salida_real,
            ]);
        });
    }

    public function llegadaDestino(Request $request, SolicitudTransporte $solicitud)
    {
        $this->verificarOwnership($solicitud);

        if ($solicitud->estado !== EstadoSolicitudEnum::EN_EJECUCION) {
            return response()->json(['message' => 'El viaje debe estar en ejecución.'], 422);
        }

        $request->validate([
            'timestamp_real' => 'nullable|date_format:Y-m-d\TH:i:s.v\Z,Y-m-d H:i:s',
        ]);

        $solicitud->fecha_llegada_destino = $this->resolverTimestampReal($request);
        $solicitud->save();

        return response()->json([
            'message' => 'Llegada registrada.',
            'fecha_llegada_destino' => $solicitud->fecha_llegada_destino,
        ]);
    }

    public function iniciarRetorno(Request $request, SolicitudTransporte $solicitud)
    {
        $this->verificarOwnership($solicitud);

        if (! $solicitud->fecha_llegada_destino) {
            return response()->json([
                'message' => 'Debe registrar la llegada a destino primero.',
            ], 422);
        }

        $request->validate([
            'timestamp_real' => 'nullable|date_format:Y-m-d\TH:i:s.v\Z,Y-m-d H:i:s',
        ]);

        $solicitud->fecha_inicio_retorno = $this->resolverTimestampReal($request);
        $solicitud->save();

        return response()->json([
            'message' => 'Retorno iniciado.',
            'fecha_inicio_retorno' => $solicitud->fecha_inicio_retorno,
        ]);
    }

    public function finalizar(Request $request, SolicitudTransporte $solicitud)
    {
        $this->verificarOwnership($solicitud);

        if ($solicitud->estado !== EstadoSolicitudEnum::EN_EJECUCION) {
            return response()->json([
                'message' => 'El viaje debe estar en ejecución para finalizarlo.',
            ], 422);
        }

        $request->validate([
            'timestamp_real' => 'nullable|date_format:Y-m-d\TH:i:s.v\Z,Y-m-d H:i:s',
        ]);

        if ($solicitud->fecha_salida_real && ! $solicitud->fecha_retorno_real) {
            $solicitud->fecha_retorno_real = $this->resolverTimestampReal($request);
            $solicitud->save();
        }

        $solicitud = $this->service->finalizar($solicitud, Auth::id());

        return response()->json([
            'message' => 'Viaje finalizado con éxito.',
            'horas_reales' => $solicitud->horas_reales,
            'horas_espera' => $solicitud->horas_espera,
        ]);
    }

    public function show(SolicitudTransporte $solicitud)
    {
        $this->verificarOwnership($solicitud);

        $solicitud->load(['solicitante', 'vehiculo.vehMarca', 'vehiculo.vehModelo']);

        $vehiculoNombre = trim(implode(' ', array_filter([
            $solicitud->vehiculo?->vehMarca?->nombre,
            $solicitud->vehiculo?->vehModelo?->nombre,
        ])));

        return response()->json([
            'id' => $solicitud->id,
            'codigo' => $solicitud->codigo,
            'fecha' => $solicitud->fecha_salida?->format('Y-m-d'),
            'fecha_salida' => $solicitud->fecha_salida?->toIso8601String(),
            'hora_salida' => $solicitud->fecha_salida?->format('h:i A'),
            'origen' => $solicitud->origen,
            'destino' => $solicitud->destino,
            'estado' => strtoupper($solicitud->estado->value),
            'solicitante' => $solicitud->solicitante?->name ?? 'Desconocido',
            'solicitado_por' => $solicitud->solicitante?->name ?? 'Desconocido',
            'solicitada_para' => $solicitud->solicitada_para,
            'encargado' => $solicitud->encargado,
            'vehiculo' => $solicitud->vehiculo ? [
                'id' => $solicitud->vehiculo->id,
                'placa' => $solicitud->vehiculo->placa,
                'marca' => $solicitud->vehiculo->vehMarca?->nombre,
                'modelo' => $solicitud->vehiculo->vehModelo?->nombre,
                'label' => trim($vehiculoNombre.($solicitud->vehiculo->placa ? ' · '.$solicitud->vehiculo->placa : '')),
            ] : null,
            'fecha_salida_real' => $solicitud->fecha_salida_real,
            'fecha_llegada_destino' => $solicitud->fecha_llegada_destino,
            'fecha_inicio_retorno' => $solicitud->fecha_inicio_retorno,
            'fecha_retorno_real' => $solicitud->fecha_retorno_real,
        ]);
    }
}

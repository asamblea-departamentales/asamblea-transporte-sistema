<?php

// -----------------------------------------------------------------------------
// CONTROLADOR DE SOLICITUDES DE MANTENIMIENTO
// -----------------------------------------------------------------------------
// Este controlador permite crear solicitudes de mantenimiento para vehículos
// (taller o llantas). Maneja todo el proceso: crear, enviar, aprobar,
// rechazar, finalizar y cancelar. También permite a los jefes hacer
// observaciones, pre-aprobar y evaluar si el trabajo quedó bien hecho
// (conforme, observaciones, no conforme).

namespace App\Http\Controllers\Api;

use App\Domain\Solicitudes\Enums\AccionBitacoraEnum;
use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Enums\PrioridadSolicitudEnum;
use App\Domain\Solicitudes\Services\AuditoriaService;
use App\Domain\Solicitudes\Services\Reportes\ReporteOrdenTrabajoService;
use App\Domain\Solicitudes\Services\SolicitudMantenimientoService;
use App\Http\Requests\StoreSolicitudMantenimientoRequest;
use App\Models\SolicitudMantenimiento;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SolicitudMantenimientoController extends BaseSolicitudController
{
    public function __construct(
        protected SolicitudMantenimientoService $service
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $query = SolicitudMantenimiento::query()
            ->with(['vehiculo.vehMarca', 'vehiculo.vehModelo', 'tipoMantenimiento', 'solicitante', 'aprobador']);

        if (! $user->hasAnyRole(['jefe', 'admin', 'ti', 'super_admin'])) {
            $query->where('solicitante_id', $user->id);
        }

        return response()->json(
            $query->orderByDesc('created_at')->paginate(10)
        );
    }

    public function store(StoreSolicitudMantenimientoRequest $request)
    {
        $data = $request->validated();

        // ASIGNACIÓN AUTOMÁTICA EN BACKEND
        // Al igual que en combustible, asignamos MEDIA por defecto
        $data['prioridad'] = PrioridadSolicitudEnum::MEDIA;

        try {
            // Creamos la solicitud como BORRADOR inicialmente
            $solicitud = SolicitudMantenimiento::create([
                ...$data,
                'solicitante_id' => Auth::id(),
                'estado' => EstadoSolicitudEnum::BORRADOR,
            ]);

            // Se envía automáticamente a PENDIENTE usando el service
            $solicitud = $this->service->enviarSolicitud($solicitud, Auth::id());

            return response()->json(
                $solicitud->fresh()->load(['vehiculo.vehMarca', 'vehiculo.vehModelo', 'tipoMantenimiento', 'solicitante']),
                201
            );
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function show(SolicitudMantenimiento $solicitud)
    {
        $this->authorizeView($solicitud);

        return response()->json(
            $solicitud->load(['vehiculo.vehMarca', 'vehiculo.vehModelo', 'tipoMantenimiento', 'solicitante', 'aprobador', 'historialEstados'])
        );
    }

    public function enviar(SolicitudMantenimiento $solicitud)
    {
        $this->authorizeOwner($solicitud);

        try {
            $solicitud = $this->service->enviarSolicitud($solicitud, Auth::id());

            return response()->json([
                'message' => 'Solicitud enviada correctamente.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    public function finalizar(Request $request, SolicitudMantenimiento $solicitud)
    {
        $this->authorizeOwner($solicitud);

        $data = $request->validate([
            'fecha_realizada' => ['required', 'date'],
            'costo_real' => ['required', 'numeric', 'min:0'],
            'adjuntos' => ['required', 'array', 'min:1'],
            'adjuntos.*' => ['file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ]);

        $rutas = [];
        foreach ($request->file('adjuntos') as $archivo) {
            $rutas[] = $archivo->store('mantenimiento/comprobantes', 'public');
        }

        try {
            $solicitud = $this->service->completar($solicitud, Auth::id(), [
                'fecha_realizada' => $data['fecha_realizada'],
                'costo_real' => $data['costo_real'],
                'adjuntos' => $rutas,
            ]);

            return response()->json([
                'message' => 'Mantenimiento finalizado con éxito.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    // ── POST /api/mantenimiento/{solicitud}/cancelar ─────────
    public function cancelar(Request $request, SolicitudMantenimiento $solicitud)
    {
        $this->authorizeOwner($solicitud);

        $data = $request->validate([
            'motivo_cancelacion' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        try {
            $solicitud = $this->service->cancelar($solicitud, Auth::id(), $data['motivo_cancelacion']);

            return response()->json([
                'message' => 'Solicitud cancelada.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ── POST /api/maintenance-requests/{solicitud}/observacion
    public function observacion(Request $request, SolicitudMantenimiento $solicitud)
    {
        $this->authorizeJefe();

        $data = $request->validate([
            'comentario' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $solicitud = $this->service->observar($solicitud, Auth::id(), $data['comentario']);

            return response()->json([
                'message' => 'Observación registrada.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ── POST /api/maintenance-requests/{solicitud}/pre-aprobar
    public function preAprobar(SolicitudMantenimiento $solicitud)
    {
        $this->authorizeJefe();

        try {
            $solicitud = $this->service->preAprobar($solicitud, Auth::id());

            return response()->json([
                'message' => 'Solicitud pre-aprobada.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ── POST /api/maintenance-requests/{solicitud}/aprobar
    public function aprobar(Request $request, SolicitudMantenimiento $solicitud)
    {
        $this->authorizeJefe();

        $data = $request->validate([
            'observaciones' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $solicitud = $this->service->aprobar($solicitud, Auth::id(), $data['observaciones']);

            return response()->json([
                'message' => 'Solicitud aprobada.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ── POST /api/maintenance-requests/{solicitud}/rechazar
    public function rechazar(Request $request, SolicitudMantenimiento $solicitud)
    {
        $this->authorizeJefe();

        $data = $request->validate([
            'motivo_rechazo' => ['required', 'string', 'max:2000'],
        ]);

        try {
            $solicitud = $this->service->rechazar($solicitud, Auth::id(), $data['motivo_rechazo']);

            return response()->json([
                'message' => 'Solicitud rechazada.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // ── POST /api/maintenance-requests/{solicitud}/en-ejecucion
    public function iniciarEjecucion(SolicitudMantenimiento $solicitud)
    {
        $this->authorizeJefe();

        try {
            $solicitud = $this->service->iniciarEjecucion($solicitud, Auth::id());

            return response()->json([
                'message' => 'Mantenimiento en ejecución.',
                'data' => $solicitud->fresh()->load(['vehiculo', 'tipoMantenimiento', 'solicitante']),
            ]);
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    // Agregado para el proceso de evaluacion de mantenimiento
    public function evaluar(Request $request, SolicitudMantenimiento $solicitud)
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'operativo', 'liquidador', 'super_admin'])) {
            return response()->json(['message' => 'No tienes permiso para realizar esta acción.'], 403);
        }

        $data = $request->validate([
            'estado' => ['required', 'in:conforme,observaciones,no_conforme'],
            'comentario' => ['nullable', 'string'],
        ]);

        try {
            $solicitud = $this->service->evaluar(
                $solicitud,
                auth()->id(),
                $data['estado'],
                $data['comentario']
            );

            return response()->json([
                'message' => 'Evaluación registrada.',
                'data' => $solicitud,
            ]);

        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * Orden de trabajo individual para jefatura.
     */
    public function ordenTrabajo(Request $request, SolicitudMantenimiento $solicitud, ReporteOrdenTrabajoService $service)
    {
        $this->authorizeJefe();
        $this->authorizeDocumento($solicitud, ['aprobada', 'en_ejecucion', 'completada', 'liquidada']);

        $filters = $request->merge([
            'solicitud_id' => $solicitud->id,
        ])->only([
            'solicitud_id',
        ]);

        $rows = $service->buildQuery($filters)
            ->orderBy('fecha_sugerida', 'asc')
            ->get();

        if ($rows->isEmpty()) {
            abort(404, 'No se encontró una solicitud válida para generar la orden de trabajo.');
        }

        $kpis = $service->getKpis($filters);

        app(AuditoriaService::class)->registrar(
            AccionBitacoraEnum::EXPORTAR_PDF,
            'solicitudes_mantenimiento',
            null,
            ['cantidad_registros' => $rows->count(), 'tipo' => 'orden_trabajo']
        );

        return Pdf::loadView('reports.reporte_orden_trabajo_pdf', [
            'rows' => $rows,
            'filters' => $filters,
            'kpis' => $kpis,
            'service' => $service,
            'rangeLabel' => "Orden de trabajo #{$solicitud->codigo}",
        ])->setPaper('a4', 'portrait')
            ->stream('orden_trabajo_mantenimiento.pdf');
    }
}

<?php

namespace App\Filament\Pages;

use App\Domain\Solicitudes\Enums\EstadoLoteEnum;
use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Enums\PrioridadSolicitudEnum;
use App\Domain\Solicitudes\Services\Lotes\LoteCombustibleService;
use App\Domain\Solicitudes\Services\Operativo\AprobacionesService;
use App\Domain\Solicitudes\Services\Operativo\BandejaOperativaService;
use App\Domain\Solicitudes\Services\Operativo\RevisionOperativaService;
use App\Domain\Solicitudes\Services\SolicitudMantenimientoService;
use App\Domain\Solicitudes\Services\SolicitudTransporteService;
use App\Filament\Resources\AsignacionCombustibleLoteResource;
use App\Filament\Resources\SolicitudTransporteResource;
use App\Models\AsignacionCombustibleLote;
use App\Models\AsignacionCombustibleLoteDetalle;
use App\Models\BitacoraEvento;
use App\Models\ContratoMantenimiento;
use App\Models\Motorista;
use App\Models\SolicitudCombustible;
use App\Models\SolicitudMantenimiento;
use App\Models\SolicitudTransporte;
use App\Models\SugerenciaAsignacion;
use App\Models\User;
use App\Models\Vehiculo;
use Carbon\Carbon;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Form;
use Filament\Notifications\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\WithPagination;

class GestionOperativaSolicitudes extends Page implements Forms\Contracts\HasForms
{
    use InteractsWithForms;
    use WithPagination;

    protected $listeners = [
        'asignarRecursos' => 'asignarRecursosDesdeFilament',
        'aprobarConDecision' => 'aprobarConDecision',

        'desbloquearTransporte' => 'desbloquearTransporte',
    ];

    protected static ?string $navigationGroup = 'Gestión Operativa';

    protected static ?string $navigationLabel = 'Gestión Operativa de Solicitudes';

    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.pages.gestion-operativa-solicitudes';

    public string $etapa = 'bandeja';

    public ?string $date_from = null;

    public ?string $date_to = null;

    public ?string $tipo = null;

    public ?string $prioridad = null;

    public ?string $prioridad_grupo = null;

    public ?string $estado = null;

    // Cache del match actual para Asignación Previa (evita recargar página)
    public ?int $matchSolicitudId = null;

    public ?array $matchActual = null;

    public int $kpi_total = 0;

    public int $kpi_a = 0;

    public int $kpi_b = 0;

    public int $kpi_c = 0;

    public string $kpi_a_label = 'A';

    public string $kpi_b_label = 'B';

    public string $kpi_c_label = 'C';

    // FIX #1: operativo también necesita acceder a esta página
    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            'super_admin',
            'ti',
            'jefe',
            'operativo',
        ]) ?? false;
    }

    public function mount(): void
    {
        $this->date_from = now()->startOfMonth()->startOfDay()->toDateTimeString();
        $this->date_to = now()->endOfMonth()->endOfDay()->toDateTimeString();

        // Redirigir al jefe directo a aprobaciones al entrar
        if (auth()->user()?->hasRole('jefe') && ! auth()->user()?->hasAnyRole(['super_admin', 'ti'])) {
            $this->etapa = 'aprobaciones';
        }

        $this->form->fill($this->getFilterState());
        $this->refreshKpis();
    }

    public function updated($propertyName): void
    {
        if (in_array($propertyName, [
            'date_from',
            'date_to',
            'tipo',
            'prioridad',
            'prioridad_grupo',
            'estado',
        ], true)) {
            $this->resetPage();
            $this->refreshKpis();
        }
    }

    // FIX #2: Método centralizado para verificar acceso a etapa por rol
    protected function puedeAccederEtapa(string $etapa): bool
    {
        $user = auth()->user();

        if ($user->hasAnyRole(['super_admin', 'ti'])) {
            return true;
        }

        if ($user->hasRole('operativo')) {
            return in_array($etapa, ['bandeja', 'revision'], true);
        }

        if ($user->hasRole('jefe')) {
            return $etapa === 'aprobaciones';
        }

        return false;
    }

    // FIX #3: Bloquear cambio de etapa si el rol no tiene permiso
    public function cambiarEtapa(string $etapa): void
    {
        if (! $this->puedeAccederEtapa($etapa)) {
            Notification::make()
                ->title('No tienes permiso para acceder a esta etapa')
                ->danger()
                ->send();

            return;
        }

        $this->etapa = $etapa;
        $this->estado = null;
        $this->resetPage();
        $this->refreshKpis();
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Grid::make(12)->schema([
                Forms\Components\Select::make('tipo')
                    ->label('Tipo')
                    ->options([
                        'transporte' => 'Transporte',
                        'combustible' => 'Combustible',
                        'mantenimiento' => 'Mantenimiento',
                    ])
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 2]),

                Forms\Components\Select::make('prioridad')
                    ->label('Prioridad')
                    ->options(
                        collect(PrioridadSolicitudEnum::cases())
                            ->mapWithKeys(fn ($c) => [$c->value => strtoupper($c->value)])
                    )
                    ->native(false)
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 2]),

                Forms\Components\Select::make('prioridad_grupo')
                    ->label('Prioridad Grupo')
                    ->options([
                        'critica' => 'CRÍTICA',
                        'alta' => 'ALTA',
                        'media' => 'MEDIA',
                        'baja' => 'BAJA',
                    ])
                    ->native(false)
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 2]),

                Forms\Components\Select::make('estado')
                    ->label('Estado')
                    ->options($this->estadosOptions())
                    ->native(false)
                    ->searchable()
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 2]),

                Forms\Components\DateTimePicker::make('date_from')
                    ->label('Desde')
                    ->seconds(false)
                    ->native(false)
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 3]),

                Forms\Components\DateTimePicker::make('date_to')
                    ->label('Hasta')
                    ->seconds(false)
                    ->native(false)
                    ->live()
                    ->columnSpan(['default' => 12, 'md' => 3]),
            ]),
        ])->statePath('');
    }

    public function getRowsProperty(): Collection
    {
        return match ($this->etapa) {
            'bandeja' => app(BandejaOperativaService::class)->obtenerSolicitudes($this->getFilterStateWithStage()),
            'revision' => app(RevisionOperativaService::class)->obtenerSolicitudes($this->getFilterStateWithStage()),
            'aprobaciones' => app(AprobacionesService::class)->obtenerSolicitudes($this->getFilterStateWithStage()),
            default => collect(),
        };
    }

    public function getPaginatedRowsProperty()
    {
        $perPage = 8;
        $page = $this->getPage();

        return new LengthAwarePaginator(
            $this->rows->forPage($page, $perPage)->values(),
            $this->rows->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'pageName' => 'page']
        );
    }

    // FIX #4a: tomarParaRevision — solo operativo
    public function tomarParaRevision(string $tipo, int $id): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(BandejaOperativaService::class)
            ->tomarParaRevision($tipo, $id, auth()->id(), 'Tomada desde flujo operativo.');

        $this->refreshKpis();
        $this->resetPage();

        Notification::make()
            ->title('Solicitud enviada a revisión')
            ->success()
            ->send();
    }

    // cambiarPrioridad — operativo y superiores
    public function cambiarPrioridad(string $tipo, int $id, string $prioridad): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(BandejaOperativaService::class)
            ->actualizarPrioridad($tipo, $id, $prioridad, auth()->id());

        Notification::make()
            ->title('Prioridad actualizada')
            ->success()
            ->send();

        $this->refreshKpis();
    }

    // observarRevision — operativo y superiores
    public function observarRevision(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(RevisionOperativaService::class)->observar(
            $tipo,
            $id,
            auth()->id(),
            $data['comentario'],
            $this->armarValidaciones($data),
        );

        Notification::make()
            ->title('Observación registrada')
            ->success()
            ->send();
    }

    // FIX #4c: validar — solo operativo
    public function validar(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        if (empty(trim($data['comentario'] ?? ''))) {
            Notification::make()->title('El comentario de validación es obligatorio')->danger()->send();

            return;
        }

        if (! $this->checklistValidacionCompleto($data)) {
            Notification::make()
                ->title('Debe marcar todos los puntos del checklist de validación (Datos completos, Fechas válidas, Recursos disponibles y Reglas mínimas)')
                ->danger()
                ->send();

            return;
        }

        app(RevisionOperativaService::class)->validarYPreaprobar(
            $tipo,
            $id,
            auth()->id(),
            $data['comentario'],
            $this->armarValidaciones($data),
        );

        $this->refreshKpis();
        $this->resetPage();

        $checks = collect($this->armarValidaciones($data))
            ->filter(fn ($v) => is_bool($v) && $v)
            ->keys()
            ->map(fn ($k) => match ($k) {
                'datos_completos' => 'Datos completos',
                'fechas_validas' => 'Fechas válidas',
                'recursos_disponibles' => 'Recursos disponibles',
                'reglas_minimas' => 'Reglas mínimas',
                default => $k,
            })
            ->implode(' · ');

        Notification::make()
            ->title('Solicitud enviada a preaprobación')
            ->body("Validación: {$checks}")
            ->success()
            ->send();
    }

    // FIX #4d: aprobar — solo jefe
    public function aprobar(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(AprobacionesService::class)->aprobar(
            $tipo,
            $id,
            auth()->id(),
            $data['comentario'],
            $data['firma'] ?? null,
        );

        $this->refreshKpis();
        $this->resetPage();

        // Notificación enriquecida para transporte
        if ($tipo === 'transporte') {
            $urlAsignacion = SolicitudTransporteResource::getUrl('view', ['record' => $id]);

            Notification::make()
                ->title('Solicitud de transporte aprobada')
                ->body('El vehículo y motorista pueden asignarse desde el detalle de la solicitud.')
                ->success()
                ->actions([
                    Action::make('ir_a_asignacion')
                        ->label('Asignar transporte ahora →')
                        ->url($urlAsignacion)
                        ->button()
                        ->color('primary'),
                ])
                ->persistent()
                ->send();

            return;
        }

        // Notificación enriquecida para combustible
        if ($tipo === 'combustible') {
            $urlLotes = AsignacionCombustibleLoteResource::getUrl('dashboard');

            Notification::make()
                ->title('Solicitud de combustible aprobada')
                ->body('La asignación física se realiza desde el módulo de Lotes de Combustible.')
                ->success()
                ->actions([
                    Action::make('ir_a_lotes')
                        ->label('Ir a Lotes de Combustible →')
                        ->url($urlLotes)
                        ->button()
                        ->color('primary'),
                ])
                ->persistent()
                ->send();

            return;
        }

        // Notificación enriquecida para mantenimiento
        if ($tipo === 'mantenimiento') {
            $urlOrden = route('reportes.orden-trabajo.pdf', ['solicitud_id' => $id]);

            Notification::make()
                ->title('Solicitud de mantenimiento aprobada')
                ->body('La orden de trabajo puede generarse desde el detalle de la solicitud.')
                ->success()
                ->actions([
                    Action::make('ir_orden')
                        ->label('Generar orden de trabajo →')
                        ->url($urlOrden)
                        ->openUrlInNewTab()
                        ->button()
                        ->color('primary'),
                ])
                ->persistent()
                ->send();

            return;
        }

        // Notificación genérica para otros tipos
        Notification::make()
            ->title('Solicitud aprobada')
            ->success()
            ->send();
    }

    // FIX #4e: rechazar — solo jefe
    public function rechazar(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(AprobacionesService::class)->rechazar(
            $tipo,
            $id,
            auth()->id(),
            $data['comentario']
        );

        $this->refreshKpis();
        $this->resetPage();

        Notification::make()
            ->title('Solicitud rechazada')
            ->success()
            ->send();
    }

    // FIX #4f: condicionar — solo jefe
    public function condicionar(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        app(AprobacionesService::class)->condicionar(
            $tipo,
            $id,
            auth()->id(),
            $data['comentario']
        );

        $this->refreshKpis();
        $this->resetPage();

        Notification::make()
            ->title('Solicitud condicionada')
            ->success()
            ->send();
    }

    // reabrir — solo jefe (acción de resolución administrativa)
    public function reabrir(string $tipo, int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        if ($tipo === 'transporte') {
            $solicitud = SolicitudTransporte::findOrFail($id);
            app(SolicitudTransporteService::class)->desbloquear($solicitud, auth()->id());
        } else {
            app(AprobacionesService::class)->reabrir(
                $tipo,
                $id,
                auth()->id(),
                $data['comentario']
            );
        }

        $this->refreshKpis();
        $this->resetPage();

        Notification::make()
            ->title('Solicitud reabierta')
            ->success()
            ->send();
    }

    // ═════════════════════════════════════════════════════
    // NUEVOS — Módulo de Aprobación (Filament)
    // ═════════════════════════════════════════════════════

    public function asignarRecursosDesdeFilament(int $id, int $vehiculoId, int $motoristaId, ?string $justificacion = null): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        $solicitud = SolicitudTransporte::findOrFail($id);

        try {
            $result = app(SolicitudTransporteService::class)->asignarRecursos(
                $solicitud, auth()->id(), $vehiculoId, $motoristaId, $justificacion
            );

            $this->refreshKpis();
            $this->resetPage();

            Notification::make()
                ->title('Recursos asignados. Solicitud enviada a pre-aprobación.')
                ->success()
                ->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function validarYAsignarRecursos(int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        if (empty(trim($data['comentario'] ?? ''))) {
            Notification::make()->title('El comentario de validación es obligatorio')->danger()->send();

            return;
        }

        if (! $this->checklistValidacionCompleto($data)) {
            Notification::make()
                ->title('Debe marcar todos los puntos del checklist de validación (Datos completos, Fechas válidas, Recursos disponibles y Reglas mínimas)')
                ->danger()
                ->send();

            return;
        }

        if (empty($data['vehiculo_id'])) {
            Notification::make()->title('Debe seleccionar un vehículo')->danger()->send();

            return;
        }

        if (empty($data['motorista_id'])) {
            Notification::make()->title('Debe seleccionar un motorista')->danger()->send();

            return;
        }

        try {
            $solicitud = SolicitudTransporte::findOrFail($id);

            $solicitud->comentario_jefe = $data['comentario'];
            if (array_key_exists('observaciones', $solicitud->getAttributes())) {
                $solicitud->observaciones = $data['comentario'];
            }
            $solicitud->save();

            BitacoraEvento::create([
                'entidad_tipo' => 'transporte',
                'entidad_id' => $solicitud->id,
                'accion' => 'VALIDAR_PREAPROBAR',
                'user_id' => auth()->id(),
                'datos_extras' => [
                    'comentario' => $data['comentario'],
                    'validaciones' => $this->armarValidaciones($data),
                ],
            ]);

            app(SolicitudTransporteService::class)->asignarRecursos(
                $solicitud,
                auth()->id(),
                $data['vehiculo_id'],
                $data['motorista_id'],
                $data['justificacion'] ?? null,
            );

            $this->refreshKpis();
            $this->resetPage();

            $vehiculo = Vehiculo::find($data['vehiculo_id']);
            $motorista = Motorista::find($data['motorista_id']);

            $checks = collect($this->armarValidaciones($data))
                ->filter(fn ($v) => is_bool($v) && $v)
                ->keys()
                ->map(fn ($k) => match ($k) {
                    'datos_completos' => 'Datos completos',
                    'fechas_validas' => 'Fechas válidas',
                    'recursos_disponibles' => 'Recursos disponibles',
                    'reglas_minimas' => 'Reglas mínimas',
                    default => $k,
                })
                ->implode(' · ');

            Notification::make()
                ->title('Solicitud validada y recursos asignados')
                ->body("{$checks} | {$vehiculo?->placa} — {$motorista?->nombre}")
                ->success()
                ->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function aprobarConDecision(int $id, string $decisionFinal, string $comentario, ?string $firma = null): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        $solicitud = SolicitudTransporte::findOrFail($id);

        try {
            $result = app(SolicitudTransporteService::class)->aprobarConDecision(
                $solicitud, auth()->id(), $decisionFinal, $comentario, $firma
            );

            $this->refreshKpis();
            $this->resetPage();

            Notification::make()
                ->title('Solicitud aprobada con decisión')
                ->success()
                ->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function desbloquearTransporte(int $id): void
    {
        if (! auth()->user()->hasAnyRole(['jefe', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        $solicitud = SolicitudTransporte::findOrFail($id);

        try {
            app(SolicitudTransporteService::class)->desbloquear($solicitud, auth()->id());

            $this->refreshKpis();
            $this->resetPage();

            Notification::make()
                ->title('Solicitud desbloqueada para re-asignación')
                ->success()
                ->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function vehiculosDisponibles(): array
    {
        return Vehiculo::disponibles()
            ->orderBy('placa')
            ->get()
            ->pluck('placa', 'id')
            ->toArray();
    }

    public function motoristasDisponibles(): array
    {
        return Motorista::disponibles()
            ->orderBy('nombre')
            ->get()
            ->pluck('nombre', 'id')
            ->toArray();
    }

    public function getVehiculosConMotorista(): array
    {
        return Vehiculo::with('asignacionVigenteMotorista.motorista')
            ->disponibles()
            ->orderBy('placa')
            ->get()
            ->map(fn ($v) => [
                'id' => $v->id,
                'placa' => $v->placa,
                'motorista_id' => $v->asignacionVigenteMotorista?->motorista_id,
                'motorista_nombre' => $v->asignacionVigenteMotorista?->motorista?->nombre,
            ])
            ->keyBy('id')
            ->toArray();
    }

    public function getSugerencia(int $solicitudId): ?array
    {
        $sug = SugerenciaAsignacion::where('solicitud_id', $solicitudId)->first();
        if (! $sug) {
            return null;
        }

        return [
            'vehiculo_sugerido_id' => $sug->vehiculo_sugerido_id,
            'vehiculo_sugerido_placa' => $sug->vehiculoSugerido?->placa,
            'motorista_sugerido_id' => $sug->motorista_sugerido_id,
            'motorista_sugerido_nombre' => $sug->motoristaSugerido?->nombre,
        ];
    }

    public function getLotesDelDiaProperty(): array
    {
        $lotes = AsignacionCombustibleLote::whereDate('fecha', today())
            ->with(['detalles' => function ($q) {
                $q->whereNull('solicitud_combustible_id')
                    ->with('vehiculo:id,placa');
            }])
            ->where('estado', EstadoLoteEnum::BORRADOR)
            ->orderBy('created_at', 'desc')
            ->get()
            ->filter(fn ($l) => $l->detalles->isNotEmpty())
            ->values();

        return $lotes->toArray();
    }

    public function getDetalleSugerido(int $solicitudId): ?array
    {
        $solicitud = SolicitudCombustible::select('id', 'vehiculo_id', 'codigo', 'ticket', 'valor_total', 'fecha_solicitud', 'cantidad_combustible')
            ->with('vehiculo:id,placa')
            ->findOrFail($solicitudId);

        if (! $solicitud->vehiculo_id) {
            return null;
        }

        $fechaObjetivo = $solicitud->fecha_solicitud
            ? Carbon::parse($solicitud->fecha_solicitud)->format('Y-m-d')
            : today()->format('Y-m-d');

        $lote = AsignacionCombustibleLote::whereDate('fecha', $fechaObjetivo)
            ->where('estado', EstadoLoteEnum::BORRADOR)
            ->with('creador')
            ->first();

        if (! $lote && $fechaObjetivo !== today()->format('Y-m-d')) {
            $lote = AsignacionCombustibleLote::whereDate('fecha', today())
                ->where('estado', EstadoLoteEnum::BORRADOR)
                ->with('creador')
                ->first();
        }

        if (! $lote) {
            return null;
        }

        // 1. Buscar si esta misma solicitud ya está en el lote (ej. importada previamente con monto 0)
        $detalle = AsignacionCombustibleLoteDetalle::where('lote_id', $lote->id)
            ->where('solicitud_combustible_id', $solicitud->id)
            ->first();

        // 2. Si no, buscar si el vehículo tiene un espacio pre-cargado sin solicitud
        if (! $detalle) {
            $detalle = AsignacionCombustibleLoteDetalle::where('lote_id', $lote->id)
                ->where('vehiculo_id', $solicitud->vehiculo_id)
                ->whereNull('solicitud_combustible_id')
                ->first();
        }

        $vehiculo = $solicitud->vehiculo;

        return [
            'lote_id' => $lote->id,
            'lote_fecha' => $lote->fecha?->format('d/m/Y') ?? $fechaObjetivo,
            'lote_fecha_iso' => $lote->fecha?->format('Y-m-d') ?? $fechaObjetivo,
            'detalle_id' => $detalle?->id,
            'tiene_detalle_previo' => $detalle !== null,
            'placa' => $vehiculo?->placa ?? $detalle?->placa_cache,
            'ticket' => $solicitud->ticket,
            'codigo' => $solicitud->codigo,
            'monto_actual' => (float) ($detalle?->monto_asignado ?? 0),
            'establecido_por' => $this->formatNombreUsuario($lote->creador),
            'tiene_reserva' => $vehiculo?->tiene_reserva_activa ?? false,
            'nivel_combustible' => $vehiculo?->ultimaRecepcionEntrega?->nivel_combustible,
        ];
    }

    public function asignacionPreviaCombustible(int $solicitudId, int $detalleId, float $monto = 0): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        try {
            $detalle = AsignacionCombustibleLoteDetalle::findOrFail($detalleId);

            if ($detalle->solicitud_combustible_id) {
                Notification::make()->title('Este detalle ya tiene una solicitud asignada')->danger()->send();

                return;
            }

            if ($monto <= 0) {
                Notification::make()->title('El monto debe ser mayor a 0')->danger()->send();

                return;
            }

            $detalle->update([
                'solicitud_combustible_id' => $solicitudId,
                'monto_asignado' => $monto,
                'asignado_por' => auth()->id(),
                'fecha_asignacion' => now(),
                'estado_asignacion' => 'asignado',
            ]);

            $this->refreshKpis();

            Notification::make()
                ->title('Solicitud asignada al lote correctamente')
                ->body("Monto: \${$monto}")
                ->success()
                ->send();
        } catch (\Exception $e) {
            Notification::make()->title('Error al asignar: '.$e->getMessage())->danger()->send();
        }
    }

    public function validarYAsignarCombustible(int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        if (empty(trim($data['comentario'] ?? ''))) {
            Notification::make()->title('El comentario de validación es obligatorio')->danger()->send();

            return;
        }

        if (! $this->checklistValidacionCompleto($data)) {
            Notification::make()
                ->title('Debe marcar todos los puntos del checklist de validación (Datos completos, Fechas válidas, Recursos disponibles y Reglas mínimas)')
                ->danger()
                ->send();

            return;
        }

        $cubrirConReserva = (bool) ($data['cubrir_con_reserva'] ?? false);
        $crearLote = (bool) ($data['crear_lote'] ?? false);
        $loteIdSolicitado = ! empty($data['lote_id']) ? (int) $data['lote_id'] : null;
        $detalleId = ! empty($data['detalle_id']) ? (int) $data['detalle_id'] : null;

        if ($cubrirConReserva) {
            $detalleId = null;
            $monto = 0;
        } else {
            $monto = (float) ($data['monto'] ?? 0);
            if ($monto <= 0) {
                Notification::make()->title('El monto debe ser mayor a 0')->danger()->send();

                return;
            }

            if (! $crearLote && ! $detalleId && ! $loteIdSolicitado) {
                Notification::make()
                    ->title('No hay un lote disponible para asignar')
                    ->danger()
                    ->send();

                return;
            }
        }

        try {
            \DB::beginTransaction();

            $solicitud = SolicitudCombustible::findOrFail($id);
            $lote = null;
            $loteReusado = false;

            if (! $cubrirConReserva && ! $detalleId) {
                $fechaDefault = $solicitud->fecha_solicitud
                    ? Carbon::parse($solicitud->fecha_solicitud)->format('Y-m-d')
                    : today()->format('Y-m-d');
                $fechaLote = $data['fecha_lote'] ?? $fechaDefault;

                if ($loteIdSolicitado) {
                    $loteExistente = AsignacionCombustibleLote::where('id', $loteIdSolicitado)
                        ->where('estado', EstadoLoteEnum::BORRADOR)
                        ->first();
                } else {
                    $loteExistente = AsignacionCombustibleLote::whereDate('fecha', $fechaLote)
                        ->where('estado', EstadoLoteEnum::BORRADOR)
                        ->first();
                }

                if ($loteExistente) {
                    $lote = $loteExistente;
                    $loteReusado = true;
                } else {
                    $lote = app(LoteCombustibleService::class)->crearLote([
                        'fecha' => $fechaLote,
                        'observaciones' => $data['observaciones_lote'] ?? null,
                    ], auth()->id());
                    $loteReusado = false;
                }

                // Reusar detalle si esta solicitud ya estaba en el lote o si el vehículo tiene un espacio libre
                $detalleExistente = AsignacionCombustibleLoteDetalle::where('lote_id', $lote->id)
                    ->where('solicitud_combustible_id', $id)
                    ->first();

                if (! $detalleExistente) {
                    $detalleExistente = AsignacionCombustibleLoteDetalle::where('lote_id', $lote->id)
                        ->where('vehiculo_id', $solicitud->vehiculo_id)
                        ->whereNull('solicitud_combustible_id')
                        ->first();
                }

                if ($detalleExistente) {
                    $detalleId = $detalleExistente->id;
                } else {
                    $detalle = app(LoteCombustibleService::class)->agregarVehiculo($lote->id, [
                        'vehiculo_id' => $solicitud->vehiculo_id,
                        'solicitud_combustible_id' => $id,
                        'monto_asignado' => $monto,
                        'cantidad_galones' => $solicitud->cantidad_combustible ?? 0,
                        'numero_ticket' => $solicitud->ticket,
                    ]);
                    $detalleId = $detalle->id;
                }
            }

            app(RevisionOperativaService::class)->validarYPreaprobar(
                'combustible',
                $id,
                auth()->id(),
                $data['comentario'],
                $this->armarValidaciones($data),
                $monto,
            );

            if ($cubrirConReserva) {
                // ─────────────────────────────────────────────────────────────
                // Flujo: Cubrir con reserva
                // ─────────────────────────────────────────────────────────────
                // El vehículo ya cuenta con combustible de un viaje anterior
                // (marcado como "tiene_reserva" en Recepción/Entrega).
                // Se pre-aprueba la solicitud sin vincularla a un detalle de lote,
                // ya que no requiere asignación de combustible nueva.
                // ─────────────────────────────────────────────────────────────
                $vehiculo = $solicitud->vehiculo;

                BitacoraEvento::create([
                    'entidad_tipo' => 'combustible',
                    'entidad_id' => $id,
                    'accion' => 'VALIDAR_PREAPROBAR',
                    'user_id' => auth()->id(),
                    'datos_extras' => [
                        'comentario' => $data['comentario'],
                        'validaciones' => $this->armarValidaciones($data),
                        'cubierto_con_reserva' => true,
                        'nivel_combustible' => $vehiculo?->ultimaRecepcionEntrega?->nivel_combustible,
                        'placa' => $vehiculo?->placa,
                        'mensaje' => 'Solicitud cubierta con reserva del vehículo '.($vehiculo?->placa ?? 'N/A').'. No requiere asignación de combustible.',
                    ],
                ]);
            } else {
                $detalle = AsignacionCombustibleLoteDetalle::with('lote')->findOrFail($detalleId);

                if ($detalle->solicitud_combustible_id && (int) $detalle->solicitud_combustible_id !== $id) {
                    \DB::rollBack();
                    Notification::make()->title('Este detalle ya tiene otra solicitud asignada')->danger()->send();

                    return;
                }

                $lote ??= $detalle->lote;

                $detalle->update([
                    'solicitud_combustible_id' => $id,
                    'monto_asignado' => $monto,
                    'cantidad_galones' => $solicitud->cantidad_combustible ?? 0,
                    'asignado_por' => auth()->id(),
                    'fecha_asignacion' => now(),
                    'estado_asignacion' => 'asignado',
                ]);
            }

            \DB::commit();

            $this->refreshKpis();
            $this->resetPage();

            $checks = collect($this->armarValidaciones($data))
                ->filter(fn ($v) => is_bool($v) && $v)
                ->keys()
                ->map(fn ($k) => match ($k) {
                    'datos_completos' => 'Datos completos',
                    'fechas_validas' => 'Fechas válidas',
                    'recursos_disponibles' => 'Recursos disponibles',
                    'reglas_minimas' => 'Reglas mínimas',
                    default => $k,
                })
                ->implode(' · ');

            if ($cubrirConReserva) {
                Notification::make()
                    ->title('Solicitud validada y cubierta con reserva')
                    ->body("{$checks} | El vehículo ya contaba con combustible suficiente.")
                    ->success()
                    ->send();
            } elseif ($lote && ! $loteReusado && $crearLote) {
                $fechaFmt = $lote->fecha?->format('d/m/Y') ?? '';
                Notification::make()
                    ->title('Solicitud validada y asignada a lote nuevo')
                    ->body("{$checks} | Lote #{$lote->id} ({$fechaFmt}). Monto: \${$monto}")
                    ->success()
                    ->send();
            } else {
                $loteInfo = $lote ? "Lote #{$lote->id} (".$lote->fecha?->format('d/m/Y').')' : 'Lote del día';
                Notification::make()
                    ->title('Solicitud validada y agregada al lote existente')
                    ->body("{$checks} | {$loteInfo}. Monto: \${$monto}")
                    ->success()
                    ->send();
            }
        } catch (\Exception $e) {
            \DB::rollBack();
            Notification::make()->title('Error: '.$e->getMessage())->danger()->send();
        }
    }

    private function formatNombreUsuario(?User $user): string
    {
        if (! $user) {
            return '—';
        }

        $name = $user->name;
        if ($name && ! str_contains($name, '.') && ctype_upper(mb_substr($name, 0, 1))) {
            return $name;
        }

        $username = $user->username ?? $name;
        if (! $username) {
            return '—';
        }

        return collect(explode('.', $username))
            ->map(fn ($part) => ucfirst(strtolower(trim($part))))
            ->implode(' ');
    }

    public function getVehiculoTieneReserva(int $solicitudId): bool
    {
        $solicitud = SolicitudCombustible::with('vehiculo')->find($solicitudId);

        return $solicitud?->vehiculo?->tiene_reserva_activa ?? false;
    }

    // ─────────────────────────────────────────────────────────────
    // Carga bajo demanda del match para Asignación Previa
    // Se invoca desde Alpine al abrir el modal, así siempre trae
    // datos frescos aunque el Jefe haya creado el lote en otra
    // pestaña minutos antes.
    // ─────────────────────────────────────────────────────────────
    public function cargarMatch(int $solicitudId): void
    {
        $this->matchSolicitudId = $solicitudId;
        $this->matchActual = $this->getDetalleSugerido($solicitudId);
    }

    public function getContratosActivosProperty(): array
    {
        return ContratoMantenimiento::where('activo', true)
            ->where('monto_disponible', '>', 0)
            ->with('proveedor:id,nombre')
            ->orderBy('nombre')
            ->get()
            ->toArray();
    }

    public function getContratoSugerido(int $solicitudId): ?array
    {
        $solicitud = SolicitudMantenimiento::find($solicitudId);
        if (! $solicitud) {
            return null;
        }

        $sugerido = app(SolicitudMantenimientoService::class)
            ->generarSugerencia($solicitud);

        if (! $sugerido) {
            return null;
        }

        return [
            'id' => $sugerido->id,
            'nombre' => $sugerido->nombre,
            'numero_contrato' => $sugerido->numero_contrato,
            'proveedor_nombre' => $sugerido->proveedor?->nombre,
            'monto_disponible' => $sugerido->monto_disponible,
        ];
    }

    public function validarYAsignarMantenimiento(int $id, array $data): void
    {
        if (! auth()->user()->hasAnyRole(['operativo', 'super_admin', 'ti'])) {
            Notification::make()->title('Sin permiso')->danger()->send();

            return;
        }

        if (empty(trim($data['comentario'] ?? ''))) {
            Notification::make()->title('El comentario de validación es obligatorio')->danger()->send();

            return;
        }

        if (! $this->checklistValidacionCompleto($data)) {
            Notification::make()
                ->title('Debe marcar todos los puntos del checklist de validación (Datos completos, Fechas válidas, Recursos disponibles y Reglas mínimas)')
                ->danger()
                ->send();

            return;
        }

        if (empty($data['contrato_id'])) {
            Notification::make()->title('Debe seleccionar un contrato')->danger()->send();

            return;
        }

        try {
            $solicitud = SolicitudMantenimiento::findOrFail($id);

            $solicitud->observaciones = $data['comentario'];
            $solicitud->save();

            BitacoraEvento::create([
                'entidad_tipo' => 'mantenimiento',
                'entidad_id' => $solicitud->id,
                'accion' => 'VALIDAR_PREAPROBAR',
                'user_id' => auth()->id(),
                'datos_extras' => [
                    'comentario' => $data['comentario'],
                    'validaciones' => $this->armarValidaciones($data),
                ],
            ]);

            app(SolicitudMantenimientoService::class)->asignarRecursos(
                $solicitud,
                auth()->id(),
                $data['contrato_id'],
                $data['justificacion'] ?? null,
            );

            $this->refreshKpis();
            $this->resetPage();

            $contrato = ContratoMantenimiento::find($data['contrato_id']);

            $checks = collect($this->armarValidaciones($data))
                ->filter(fn ($v) => is_bool($v) && $v)
                ->keys()
                ->map(fn ($k) => match ($k) {
                    'datos_completos' => 'Datos completos',
                    'fechas_validas' => 'Fechas válidas',
                    'recursos_disponibles' => 'Recursos disponibles',
                    'reglas_minimas' => 'Reglas mínimas',
                    default => $k,
                })
                ->implode(' · ');

            Notification::make()
                ->title('Solicitud validada y contrato asignado')
                ->body("{$checks} | {$contrato?->nombre}")
                ->success()
                ->send();
        } catch (\DomainException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public function usuariosOptions(): array
    {
        return User::orderBy('name')->pluck('name', 'id')->toArray();
    }

    public function limpiarFiltros(): void
    {
        $this->date_from = null;
        $this->date_to = null;
        $this->tipo = null;
        $this->prioridad = null;
        $this->prioridad_grupo = null;
        $this->estado = null;

        $this->form->fill($this->getFilterState());
        $this->resetPage();
        $this->refreshKpis();
    }

    public function setMesActual(): void
    {
        $this->date_from = now()->startOfMonth()->startOfDay()->toDateTimeString();
        $this->date_to = now()->endOfMonth()->endOfDay()->toDateTimeString();

        $this->form->fill($this->getFilterState());
        $this->resetPage();
        $this->refreshKpis();
    }

    private function refreshKpis(): void
    {
        $kpis = match ($this->etapa) {
            'bandeja' => app(BandejaOperativaService::class)->getKpis($this->getFilterStateWithStage()),
            'revision' => app(RevisionOperativaService::class)->getKpis($this->getFilterStateWithStage()),
            'aprobaciones' => app(AprobacionesService::class)->getKpis($this->getFilterStateWithStage()),
            default => ['total' => 0, 'transporte' => 0, 'combustible' => 0, 'mantenimiento' => 0],
        };

        $this->kpi_total = $kpis['total'] ?? 0;
        $this->kpi_a = $kpis['transporte'] ?? 0;
        $this->kpi_b = $kpis['combustible'] ?? 0;
        $this->kpi_c = $kpis['mantenimiento'] ?? 0;

        $this->kpi_a_label = 'Transporte';
        $this->kpi_b_label = 'Combustible';
        $this->kpi_c_label = 'Mantenimiento';
    }

    private function checklistValidacionCompleto(array $data): bool
    {
        return ! empty($data['datos_completos'])
            && ! empty($data['fechas_validas'])
            && ! empty($data['recursos_disponibles'])
            && ! empty($data['reglas_minimas']);
    }

    private function armarValidaciones(array $data): array
    {
        return [
            'datos_completos' => (bool) ($data['datos_completos'] ?? false),
            'fechas_validas' => (bool) ($data['fechas_validas'] ?? false),
            'recursos_disponibles' => (bool) ($data['recursos_disponibles'] ?? false),
            'reglas_minimas' => (bool) ($data['reglas_minimas'] ?? false),
            'hallazgos' => $data['hallazgos'] ?? null,
        ];
    }

    // FIX: estadosOptions ahora varía según rol además de etapa
    private function estadosOptions(): array
    {
        $user = auth()->user();

        // TI y super_admin ven todos los estados relevantes
        if ($user?->hasAnyRole(['super_admin', 'ti'])) {
            return [
                EstadoSolicitudEnum::PENDIENTE->value => 'Pendiente',
                EstadoSolicitudEnum::EN_REVISION->value => 'En revisión',
                EstadoSolicitudEnum::PRE_APROBADA->value => 'Pre-aprobada',
                EstadoSolicitudEnum::APROBADA->value => 'Aprobada',
                EstadoSolicitudEnum::RECHAZADA->value => 'Rechazada',
            ];
        }

        return match ($this->etapa) {
            'bandeja' => [
                EstadoSolicitudEnum::PENDIENTE->value => 'Pendiente',
                EstadoSolicitudEnum::EN_REVISION->value => 'En revisión',
            ],
            'revision' => [
                EstadoSolicitudEnum::EN_REVISION->value => 'En revisión',
            ],
            'aprobaciones' => [
                EstadoSolicitudEnum::PRE_APROBADA->value => 'Pre-aprobada',
            ],
            default => [],
        };
    }

    private function getFilterState(): array
    {
        return [
            'date_from' => $this->date_from,
            'date_to' => $this->date_to,
            'tipo' => $this->tipo,
            'prioridad' => $this->prioridad,
            'prioridad_grupo' => $this->prioridad_grupo,
            'estado' => $this->estado,
        ];
    }

    // FIX: ahora sí incluye la etapa para que los servicios puedan filtrar por ella
    private function getFilterStateWithStage(): array
    {
        return array_merge($this->getFilterState(), [
            'etapa' => $this->etapa,
        ]);
    }

    public function etapaLabel(): string
    {
        return match ($this->etapa) {
            'bandeja' => 'Recepción, clasificación y priorización inicial.',
            'revision' => 'Validación técnica, observaciones y derivación.',
            'aprobaciones' => 'Resolución administrativa y cierre de decisión.',
            default => '',
        };
    }

    public function etapaColor(): string
    {
        return match ($this->etapa) {
            'bandeja' => 'primary',
            'revision' => 'warning',
            'aprobaciones' => 'success',
            default => 'gray',
        };
    }

    // Método auxiliar para la vista — qué etapas puede ver el usuario actual
    public function etapasDisponibles(): array
    {
        $user = auth()->user();

        if ($user?->hasAnyRole(['super_admin', 'ti'])) {
            return ['bandeja', 'revision', 'aprobaciones'];
        }

        if ($user?->hasRole('operativo')) {
            return ['bandeja', 'revision'];
        }

        if ($user?->hasRole('jefe')) {
            return ['aprobaciones'];
        }

        return [];
    }
}

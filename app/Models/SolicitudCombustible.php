<?php

namespace App\Models;

use App\Domain\Solicitudes\Contracts\Workflowable;
use App\Domain\Solicitudes\Enums\EstadoLoteEnum;
use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Enums\NivelPrioridadEnum;
use App\Domain\Solicitudes\Enums\PrioridadSolicitudEnum;
use App\Domain\Solicitudes\Services\TicketService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class SolicitudCombustible extends Model implements Workflowable
{
    use HasFactory, SoftDeletes;

    protected $table = 'solicitudes_combustible';

    protected $fillable = [
        'codigo',
        'fecha_solicitud',
        'fecha_inicio_periodo',
        'fecha_fin_periodo',
        'vehiculo_id',
        'motorista_id',
        'solicitud_transporte_id',
        'destino_actividad',
        'solicitante_id',
        'solicitada_para',
        'cantidad_combustible',
        'valor_unitario',
        'valor_total',
        'forma_pago',
        'numero_vale_ticket',
        'comprobantes',
        'estado',
        'prioridad',
        'prioridad_grupo',
        'aprobador_id',
        'fecha_aprobacion',
        'motivo_rechazo',
        'motivo_cancelacion',
        'observaciones',
        'comentario_jefe',
        'decision_final',
        // Campos para contratos
        'contrato_id',
        'serie_vale_id',
        'correlativo_inicio',
        'correlativo_fin',
        'cantidad_vales',
        'valor_unitario_vale',
        'monto_asignado',
        'fecha_asignacion',
        'asignado_por',
    ];

    protected $casts = [
        'fecha_solicitud' => 'date',
        'fecha_inicio_periodo' => 'date',
        'fecha_fin_periodo' => 'date',
        'fecha_aprobacion' => 'datetime',
        'cantidad_combustible' => 'decimal:2',
        'valor_unitario' => 'decimal:2',
        'valor_total' => 'decimal:2',
        'comprobantes' => 'array',
        'estado' => EstadoSolicitudEnum::class,
        'prioridad' => PrioridadSolicitudEnum::class,

        // Casts para lo de contratos y vales
        'valor_unitario_vale' => 'decimal:2',
        'monto_asignado' => 'decimal:2',
        'fecha_asignacion' => 'datetime',

        // Casts para el grupo y prioridad (si se agregan)
        'prioridad_grupo' => NivelPrioridadEnum::class,
    ];

    protected $appends = [
        'solicitado_por',
    ];

    public function getSolicitadoPorAttribute(): ?string
    {
        return $this->relationLoaded('solicitante')
            ? $this->solicitante?->name
            : null;
    }

    // ── Booted ──────────────────────────────────────────────

    protected static function booted()
    {
        static::creating(function ($solicitud) {
            $year = now()->year;

            $codigo = DB::transaction(function () use ($year) {
                $ultima = static::where('codigo', 'like', "CB-{$year}-%")
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                $numero = $ultima ? ((int) substr($ultima->codigo, -6)) + 1 : 1;

                return "CB-{$year}-".str_pad($numero, 6, '0', STR_PAD_LEFT);
            });

            $solicitud->codigo = $codigo;

            app(TicketService::class)->generar($solicitud);
        });
    }

    // ── Relaciones ──────────────────────────────────────────

    public function vehiculo()
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function motorista()
    {
        return $this->belongsTo(Motorista::class);
    }

    public function solicitudTransporte()
    {
        return $this->belongsTo(SolicitudTransporte::class);
    }

    public function solicitante()
    {
        return $this->belongsTo(User::class, 'solicitante_id');
    }

    public function aprobador()
    {
        return $this->belongsTo(User::class, 'aprobador_id');
    }

    public function contrato()
    {
        return $this->belongsTo(ContratoCombustible::class, 'contrato_id');
    }

    public function serieCarga()
    {
        return $this->belongsTo(SerieCarga::class, 'serie_vale_id');
    }

    public function serie()
    {
        return $this->serieCarga();
    }

    public function asignador()
    {
        return $this->belongsTo(User::class, 'asignado_por');
    }

    public function liquidacion(): MorphOne
    {
        return $this->morphOne(Liquidacion::class, 'liquidable');
    }

    // Relacion para incidencias
    public function incidencias()
    {
        return $this->morphMany(Incidencia::class, 'entidad', 'entidad_tipo', 'entidad_id');
    }

    // ── Relación polimórfica con DecisionOperativa ────────────

    public function decisionOperativa(): MorphOne
    {
        return $this->morphOne(DecisionOperativa::class, 'decidable');
    }

    // Relacion con grupo de prioridades
    public function grupo()
    {
        return $this->belongsTo(Grupo::class, 'prioridad_grupo');
    }

    // ── Relación con Lotes de combustible ───────────────────

    public function loteDetalles(): HasMany
    {
        return $this->hasMany(AsignacionCombustibleLoteDetalle::class, 'solicitud_combustible_id');
    }

    public function estaEnLoteActivo(): bool
    {
        return $this->loteDetalles()
            ->whereHas('lote', fn ($q) => $q->whereIn('estado', [
                EstadoLoteEnum::FINALIZADO,
                EstadoLoteEnum::EN_PROCESO,
            ]))
            ->exists();
    }

    // ── Workflowable ─────────────────────────────────────────

    public function getEstado(): EstadoSolicitudEnum
    {
        return $this->estado;
    }

    public function setEstado(EstadoSolicitudEnum $estado): static
    {
        $this->estado = $estado;

        return $this;
    }

    public function getEntidadTipo(): string
    {
        return 'solicitud_combustible';
    }

    public function getSolicitanteId(): int
    {
        return $this->solicitante_id;
    }

    // ── Helpers ─────────────────────────────────────────────

    public function getRouteKeyName(): string
    {
        return 'codigo';
    }

    public function tieneComprobantes(): bool
    {
        return ! empty($this->comprobantes);
    }

    public function yaEnviadaALiquidador(): bool
    {
        if ($this->estado === EstadoSolicitudEnum::LIQUIDADA || $this->liquidacion()->exists()) {
            return true;
        }

        return BitacoraEvento::query()
            ->where('entidad_tipo', $this->getEntidadTipo())
            ->where('entidad_id', $this->id)
            ->where('accion', 'enviar_liquidador')
            ->exists();
    }
}

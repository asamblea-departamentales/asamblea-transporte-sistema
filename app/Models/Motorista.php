<?php

namespace App\Models;

use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Notifications\Notifiable;
use NotificationChannels\WebPush\HasPushSubscriptions;

class Motorista extends Model
{
    use HasFactory, HasPushSubscriptions, Notifiable, SoftDeletes;

    protected $table = 'motoristas';

    protected $fillable = [
        'nombre',
        'dui',
        'telefono',
        'pin_acceso',
        'activo',
        'user_id',
        'correo',
        'numero_empleado',
        'numero_licencia',
        'tipo_licencia_id',
        'fecha_vencimiento_licencia',
        'radio',
    ];

    protected $casts = [
        'activo' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updated(function (Motorista $motorista): void {
            if ($motorista->wasChanged('activo') && ! $motorista->activo) {
                $motorista->user?->tokens()->delete();
            }
        });
    }

    // Relacion con sus estados
    public function estados()
    {
        return $this->hasMany(MotoristaEstado::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function estadoActual()
    {
        return $this->hasOne(MotoristaEstado::class)->latestOfMany('fecha_inicio');
    }

    public function asignacionesVehiculo(): HasMany
    {
        return $this->hasMany(AsignacionVehiculoMotorista::class, 'motorista_id');
    }

    public function tipoLicencia(): BelongsTo
    {
        return $this->belongsTo(TipoLicencia::class);
    }

    public function sugerencia()
    {
        return $this->hasOne(SugerenciaAsignacion::class, 'motorista_sugerido_id');
    }

    public function decisionOperativa()
    {
        return $this->hasOne(DecisionOperativa::class, 'motorista_final_id');
    }

    /**
     * Vehículo vigente del motorista (si existe).
     */
    public function asignacionVigenteVehiculo(): HasOne
    {
        return $this->hasOne(AsignacionVehiculoMotorista::class, 'motorista_id')
            ->where('vigente', true)
            ->whereNull('hasta')
            ->latest('desde');
    }

    // NUEVOS: Scopes y Accesors para estados operativos
    // True si el motorista no tiene estado o su estado actual es activo, false si su estado actual es inactivo
    public function getEstaDisponibleAttribute(): bool
    {
        return (bool) ($this->estadoActual?->activo ?? true);
    }

    // Filtra motoristas sin estado o con estado activo
    public function scopeDisponibles(Builder $query): Builder
    {
        $disponiblesIds = MotoristaEstado::query()
            ->select('motorista_id')
            ->whereIn('id', function ($q) {
                $q->selectRaw('MAX(id)')
                    ->from('motorista_estados')
                    ->groupBy('motorista_id');
            })
            ->where('activo', true)
            ->pluck('motorista_id');

        $sinEstado = Motorista::whereDoesntHave('estados')->pluck('id');

        $ids = $disponiblesIds->merge($sinEstado)->unique();

        return $query->whereIn('id', $ids);
    }

    public function horasEnPeriodo(int $dias = 7): float
    {
        $desde = now()->subDays($dias)->startOfDay();

        return round((float) SolicitudTransporte::where('motorista_id', $this->id)
            ->where(function ($q) use ($desde) {
                $q->where('fecha_salida_real', '>=', $desde)
                    ->orWhere(function ($q2) use ($desde) {
                        $q2->whereNull('fecha_salida_real')
                            ->where('fecha_salida', '>=', $desde);
                    });
            })
            ->whereIn('estado', [
                EstadoSolicitudEnum::COMPLETADA,
                EstadoSolicitudEnum::EN_EJECUCION,
            ])
            ->get()
            ->sum(function (SolicitudTransporte $viaje): float {
                if ($viaje->horas_reales !== null) {
                    return max(0.0, (float) $viaje->horas_reales);
                }

                if ($viaje->fecha_salida_real && $viaje->fecha_retorno_real) {
                    if ($viaje->fecha_llegada_destino && $viaje->fecha_inicio_retorno) {
                        $ida = $viaje->fecha_salida_real->diffInMinutes($viaje->fecha_llegada_destino, true) / 60;
                        $vuelta = $viaje->fecha_inicio_retorno->diffInMinutes($viaje->fecha_retorno_real, true) / 60;

                        return round($ida + $vuelta, 2);
                    }

                    return round($viaje->fecha_salida_real->diffInMinutes($viaje->fecha_retorno_real, true) / 60, 2);
                }

                if ($viaje->estado === EstadoSolicitudEnum::EN_EJECUCION && $viaje->fecha_salida_real) {
                    $ahora = now();

                    if ($viaje->fecha_llegada_destino && $viaje->fecha_inicio_retorno) {
                        $ida = $viaje->fecha_salida_real->diffInMinutes($viaje->fecha_llegada_destino, true) / 60;
                        $vueltaEnCurso = $viaje->fecha_inicio_retorno->lte($ahora)
                            ? $viaje->fecha_inicio_retorno->diffInMinutes($ahora, true) / 60
                            : 0.0;

                        return round($ida + $vueltaEnCurso, 2);
                    }

                    if ($viaje->fecha_llegada_destino) {
                        return round($viaje->fecha_salida_real->diffInMinutes($viaje->fecha_llegada_destino, true) / 60, 2);
                    }

                    return $viaje->fecha_salida_real->lte($ahora)
                        ? round($viaje->fecha_salida_real->diffInMinutes($ahora, true) / 60, 2)
                        : 0.0;
                }

                return 0.0;
            }), 2);
    }

    // Filtra motoristas con estado inactivo (o con estado activo pero que no es el último)
    public function scopeNoDisponibles(Builder $query): Builder
    {
        $noDisponiblesIds = MotoristaEstado::query()
            ->select('motorista_id')
            ->whereIn('id', function ($q) {
                $q->selectRaw('MAX(id)')
                    ->from('motorista_estados')
                    ->groupBy('motorista_id');
            })
            ->where('activo', false)
            ->pluck('motorista_id');

        return $query->whereIn('id', $noDisponiblesIds);
    }
}

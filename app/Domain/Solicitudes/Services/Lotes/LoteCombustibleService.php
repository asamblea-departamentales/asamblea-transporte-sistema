<?php

namespace App\Domain\Solicitudes\Services\Lotes;

use App\Domain\Solicitudes\Enums\AccionBitacoraEnum;
use App\Domain\Solicitudes\Enums\EstadoLoteEnum;
use App\Domain\Solicitudes\Enums\EstadoSolicitudEnum;
use App\Domain\Solicitudes\Events\SolicitudEstadoCambiado;
use App\Domain\Solicitudes\Services\AuditoriaService;
use App\Models\AsignacionCombustibleLote;
use App\Models\AsignacionCombustibleLoteDetalle;
use App\Models\ContratoCombustible;
use App\Models\SerieCarga;
use App\Models\SolicitudCombustible;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LoteCombustibleService
{
    // ─────────────────────────────────────────────────────────────────────────
    // CREAR LOTE
    // ─────────────────────────────────────────────────────────────────────────

    public function crearLote(array $data, int $userId): AsignacionCombustibleLote
    {
        return DB::transaction(function () use ($data, $userId) {
            $lote = AsignacionCombustibleLote::create([
                'fecha' => $data['fecha'],
                'creado_por' => $userId,
                'estado' => EstadoLoteEnum::BORRADOR,
                'observaciones' => $data['observaciones'] ?? null,
            ]);

            Log::info('Lote de combustible creado', [
                'lote_id' => $lote->id,
                'creado_por' => $userId,
            ]);

            app(AuditoriaService::class)
                ->registrar(
                    accion: AccionBitacoraEnum::CREAR,
                    modelo: 'AsignacionCombustibleLote',
                    datos: [
                        'lote_id' => $lote->id,
                        'fecha' => $lote->fecha,
                    ]
                );

            return $lote;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AGREGAR VEHÍCULO MANUAL (flujo anterior, se conserva)
    // ─────────────────────────────────────────────────────────────────────────

    public function agregarVehiculo(int $loteId, array $data): AsignacionCombustibleLoteDetalle
    {
        return DB::transaction(function () use ($loteId, $data) {
            $lote = AsignacionCombustibleLote::findOrFail($loteId);

            if ($lote->estado !== EstadoLoteEnum::BORRADOR) {
                throw new \DomainException('No se puede modificar un lote finalizado o en proceso.');
            }

            $vehiculoId = $data['vehiculo_id'];
            $solicitudId = $data['solicitud_combustible_id'] ?? null;

            if ($solicitudId !== null) {
                $exists = $lote->detalles()->where('solicitud_combustible_id', $solicitudId)->exists();
                if ($exists) {
                    throw new \DomainException('Esta solicitud ya ha sido agregada a este lote.');
                }
            } else {
                $exists = $lote->detalles()
                    ->where('vehiculo_id', $vehiculoId)
                    ->whereNull('solicitud_combustible_id')
                    ->exists();
                if ($exists) {
                    throw new \DomainException('El vehículo ya ha sido agregado a este lote.');
                }
            }

            $vehiculo = Vehiculo::findOrFail($vehiculoId);

            return $lote->detalles()->create([
                'vehiculo_id' => $vehiculoId,
                'solicitud_combustible_id' => $solicitudId,
                'placa_cache' => $vehiculo->placa,
                'monto_asignado' => $data['monto_asignado'],
                'cantidad_galones' => $data['cantidad_galones'] ?? $data['monto_asignado'] ?? 0,
                'numero_ticket' => $data['numero_ticket'],
                'estado_asignacion' => 'pendiente',
            ]);
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ELIMINAR VEHÍCULO
    // ─────────────────────────────────────────────────────────────────────────

    public function eliminarVehiculo(int $detalleId): void
    {
        DB::transaction(function () use ($detalleId) {
            $detalle = AsignacionCombustibleLoteDetalle::with('lote')->findOrFail($detalleId);
            $lote = $detalle->lote;

            if ($lote->estado !== EstadoLoteEnum::BORRADOR) {
                throw new \DomainException('No se puede modificar un lote finalizado o en proceso.');
            }

            $detalle->delete();
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // IMPORTAR SOLICITUDES DEL DÍA
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Importa automáticamente las solicitudes aprobadas del día del lote
     * que aún no hayan sido importadas. Solo funciona en BORRADOR.
     *
     * @return array{imported: int, skipped: int}
     */
    public function importarSolicitudes(int $loteId, int $userId): array
    {
        return DB::transaction(function () use ($loteId, $userId) {
            $lote = AsignacionCombustibleLote::with('detalles')->findOrFail($loteId);

            if ($lote->estado !== EstadoLoteEnum::BORRADOR) {
                throw new \DomainException('Solo se pueden importar solicitudes en lotes en borrador.');
            }

            // Solicitudes ya presentes en este lote
            $yaImportados = $lote->detalles
                ->pluck('solicitud_combustible_id')
                ->filter()
                ->all();

            $solicitudes = SolicitudCombustible::query()
                ->whereDate('fecha_solicitud', '<=', $lote->fecha)
                ->where('estado', EstadoSolicitudEnum::APROBADA->value)
                ->whereNotNull('ticket')
                ->whereNotNull('vehiculo_id')
                ->whereNotIn('id', $yaImportados)
                ->whereDoesntHave('loteDetalles')
                ->with(['vehiculo', 'decisionOperativa'])
                ->get();

            $imported = 0;
            $skipped = 0;

            if ($solicitudes->isEmpty()) {

                Log::info('Importación de solicitudes: ninguna pendiente', [
                    'lote_id' => $loteId,
                    'fecha' => $lote->fecha,
                ]);

                app(AuditoriaService::class)
                    ->registrar(
                        accion: AccionBitacoraEnum::ASIGNAR,
                        modelo: 'AsignacionCombustibleLote',
                        datos: [
                            'lote_id' => $lote->id,
                            'accion' => 'importar_solicitudes_vacio',
                            'importadas' => $imported,
                            'omitidas' => $skipped,
                        ]
                    );

                return ['imported' => 0, 'skipped' => 0];
            }

            foreach ($solicitudes as $solicitud) {
                // Evitar duplicado por solicitud en el mismo lote
                $duplicado = $lote->detalles()
                    ->where('solicitud_combustible_id', $solicitud->id)
                    ->exists();

                if ($duplicado) {
                    $skipped++;

                    continue;
                }

                $monto = (float) ($solicitud->cantidad_combustible ?: $solicitud->decisionOperativa?->monto_aprobado ?: $solicitud->monto_asignado ?: 0);

                $lote->detalles()->create([
                    'vehiculo_id' => $solicitud->vehiculo_id,
                    'solicitud_combustible_id' => $solicitud->id,
                    'placa_cache' => $solicitud->vehiculo->placa ?? '',
                    'numero_ticket' => $solicitud->ticket,
                    'monto_asignado' => $monto,
                    'cantidad_galones' => $monto,
                    'estado_asignacion' => 'pendiente',
                ]);

                $imported++;
            }

            Log::info('Solicitudes importadas al lote', [
                'lote_id' => $loteId,
                'imported' => $imported,
                'skipped' => $skipped,
                'importado_por' => $userId,
            ]);

            app(AuditoriaService::class)
                ->registrar(
                    accion: AccionBitacoraEnum::ASIGNAR,
                    modelo: 'AsignacionCombustibleLote',
                    datos: [
                        'lote_id' => $lote->id,
                        'accion' => 'importar_solicitudes',
                        'importadas' => $imported,
                        'omitidas' => $skipped,
                        'fecha_lote' => $lote->fecha,
                    ]
                );

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // FINALIZAR LOTE (BORRADOR → FINALIZADO)
    // ─────────────────────────────────────────────────────────────────────────

    /**
     * Calcula cuántas filas del lote están listas para finalizar y qué códigos
     * se excluirían por no estar aprobados todavía por Jefatura.
     *
     * @return array{total: int, aprobadas_count: int, excluidas_codigos: array<int, string>, sin_monto_count: int}
     */
    public function resumenParaFinalizar(int $loteId): array
    {
        $lote = AsignacionCombustibleLote::with('detalles.solicitudCombustible')->findOrFail($loteId);

        $noAprobadas = $lote->detalles->filter(fn ($d) => $d->solicitud_combustible_id !== null
            && optional($d->solicitudCombustible)->estado !== EstadoSolicitudEnum::APROBADA
        );
        $listas = $lote->detalles->reject(fn ($d) => $noAprobadas->contains('id', $d->id));

        return [
            'total' => $lote->detalles->count(),
            'aprobadas_count' => $listas->count(),
            'excluidas_codigos' => $noAprobadas
                ->map(fn ($d) => optional($d->solicitudCombustible)->codigo ?? "Detalle #{$d->id}")
                ->values()
                ->all(),
            'sin_monto_count' => $listas->filter(fn ($d) => (float) $d->monto_asignado <= 0)->count(),
        ];
    }

    public function finalizarLote(int $loteId, int $userId): AsignacionCombustibleLote
    {
        return DB::transaction(function () use ($loteId, $userId) {
            $lote = AsignacionCombustibleLote::with('detalles.solicitudCombustible')->findOrFail($loteId);

            if ($lote->estado !== EstadoLoteEnum::BORRADOR) {
                throw new \DomainException('Solo se pueden finalizar lotes en estado borrador.');
            }

            if ($lote->detalles->isEmpty()) {
                throw new \DomainException('No se puede finalizar un lote sin vehículos asignados.');
            }

            $noAprobadas = $lote->detalles->filter(fn ($d) => $d->solicitud_combustible_id !== null
                && optional($d->solicitudCombustible)->estado !== EstadoSolicitudEnum::APROBADA
            );

            $listas = $lote->detalles->reject(fn ($d) => $noAprobadas->contains('id', $d->id));

            if ($listas->isEmpty()) {
                $codigos = $noAprobadas
                    ->map(fn ($d) => optional($d->solicitudCombustible)->codigo ?? 'N/A')
                    ->implode(', ');

                throw new \DomainException(
                    "No se puede finalizar el lote: ninguna de las solicitudes está aprobada aún por Jefatura ({$codigos})."
                );
            }

            $sinMonto = $listas->filter(fn ($d) => (float) $d->monto_asignado <= 0);
            if ($sinMonto->isNotEmpty()) {
                throw new \DomainException(
                    "Hay {$sinMonto->count()} detalle(s) aprobados sin monto asignado. Todos deben tener monto mayor a 0."
                );
            }

            $codigosExcluidos = [];
            if ($noAprobadas->isNotEmpty()) {
                $codigosExcluidos = $noAprobadas
                    ->map(fn ($d) => optional($d->solicitudCombustible)->codigo ?? "Detalle #{$d->id}")
                    ->values()
                    ->all();

                AsignacionCombustibleLoteDetalle::whereIn('id', $noAprobadas->pluck('id'))->delete();
            }

            $lote->estado = EstadoLoteEnum::FINALIZADO->value;
            $lote->save();
            $lote->load('detalles');

            Log::info('Lote de combustible finalizado', [
                'lote_id' => $lote->id,
                'finalizado_por' => $userId,
                'total_vehiculos' => $lote->detalles->count(),
                'monto_total' => $lote->total_monto,
                'excluidas' => $codigosExcluidos,
            ]);

            app(AuditoriaService::class)
                ->registrar(
                    accion: AccionBitacoraEnum::COMPLETAR,
                    modelo: 'AsignacionCombustibleLote',
                    datos: [
                        'lote_id' => $lote->id,
                        'estado' => 'FINALIZADO',
                        'monto_total' => $lote->total_monto,
                        'vehiculos_incluidos' => $lote->detalles->count(),
                        'solicitudes_excluidas' => $codigosExcluidos,
                    ]
                );

            $lote->setAttribute('excluidas_al_finalizar', $codigosExcluidos);

            return $lote;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INICIAR ASIGNACIÓN (FINALIZADO → EN_PROCESO)
    // ─────────────────────────────────────────────────────────────────────────

    public function iniciarAsignacion(int $loteId, int $userId): AsignacionCombustibleLote
    {
        return DB::transaction(function () use ($loteId, $userId) {
            $lote = AsignacionCombustibleLote::findOrFail($loteId);

            if ($lote->estado !== EstadoLoteEnum::FINALIZADO) {
                throw new \DomainException('El lote debe estar finalizado para iniciar la asignación operativa.');
            }

            $lote->estado = EstadoLoteEnum::EN_PROCESO->value;
            $lote->save();

            Log::info('Asignación operativa iniciada', [
                'lote_id' => $lote->id,
                'iniciado_por' => $userId,
            ]);

            app(AuditoriaService::class)
                ->registrar(
                    accion: AccionBitacoraEnum::ASIGNAR,
                    modelo: 'AsignacionCombustibleLote',
                    datos: [
                        'lote_id' => $lote->id,
                        'estado' => 'EN_PROCESO',
                    ]
                );

            return $lote;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // COMPLETAR LOTE (EN_PROCESO → COMPLETADO)
    // ─────────────────────────────────────────────────────────────────────────

    public function completarLote(int $loteId, int $userId): AsignacionCombustibleLote
    {
        return DB::transaction(function () use ($loteId, $userId) {
            $lote = AsignacionCombustibleLote::with('detalles.solicitudCombustible')
                ->lockForUpdate()
                ->findOrFail($loteId);

            if ($lote->estado !== EstadoLoteEnum::EN_PROCESO) {
                throw new \DomainException('El lote debe estar en proceso para poder completarlo.');
            }

            $incompletos = $lote->detalles->filter(fn ($d) => ! $d->estaCompleto());
            if ($incompletos->isNotEmpty()) {
                throw new \DomainException(
                    "Hay {$incompletos->count()} detalle(s) sin datos operativos completos (serie, contrato, tipo combustible, cargas)."
                );
            }

            $actor = User::findOrFail($userId);

            foreach ($lote->detalles as $detalle) {
                $solicitud = $detalle->solicitud_combustible_id ? $detalle->solicitudCombustible : null;

                if ($detalle->solicitud_combustible_id && (! $solicitud || $solicitud->estado !== EstadoSolicitudEnum::APROBADA)) {
                    $codigo = $solicitud?->codigo ?? "#{$detalle->solicitud_combustible_id}";
                    $estadoActual = $solicitud?->estado?->value ?? 'sin solicitud';

                    throw new \DomainException(
                        "No se puede completar el lote: la solicitud {$codigo} está en estado \"{$estadoActual}\" y debe estar APROBADA."
                    );
                }

                $contrato = ContratoCombustible::where('numero_contrato', $detalle->numero_contrato)
                    ->lockForUpdate()
                    ->first();
                if (! $contrato) {
                    throw new \DomainException("Contrato {$detalle->numero_contrato} no encontrado (placa {$detalle->placa_cache}).");
                }
                if (! $contrato->activo) {
                    throw new \DomainException("El contrato {$contrato->numero_contrato} no está activo.");
                }

                $serie = SerieCarga::where('nombre', $detalle->numero_serie)
                    ->lockForUpdate()
                    ->first();
                if (! $serie) {
                    throw new \DomainException("Serie de carga {$detalle->numero_serie} no encontrada (placa {$detalle->placa_cache}).");
                }
                if (! $serie->activo) {
                    throw new \DomainException("La serie de carga {$serie->nombre} no está activa.");
                }
                if ($serie->fecha_vencimiento && $serie->fecha_vencimiento->lt(today())) {
                    throw new \DomainException(
                        "La serie de carga {$serie->nombre} está vencida ({$serie->fecha_vencimiento->format('d/m/Y')})."
                    );
                }
                if ($serie->contrato_id && (int) $serie->contrato_id !== (int) $contrato->id) {
                    throw new \DomainException(
                        "La serie {$serie->nombre} no pertenece al contrato {$contrato->numero_contrato} (placa {$detalle->placa_cache})."
                    );
                }

                // 1 carga = valor unitario de la serie ($1.00 por defecto)
                $cantidadVales = (int) round((float) ($detalle->cantidad_galones > 0 ? $detalle->cantidad_galones : $detalle->monto_asignado));
                if ($cantidadVales <= 0) {
                    throw new \DomainException("La cantidad de cargas debe ser mayor a 0 (placa {$detalle->placa_cache}).");
                }

                $valorUnitario = (float) ($serie->valor > 0 ? $serie->valor : 1.0);
                $montoAsignado = round($cantidadVales * $valorUnitario, 2);

                $inicio = (int) ($serie->correlativo_actual ?: $serie->correlativo_inicio);
                $fin = $inicio + $cantidadVales - 1;

                if ($serie->correlativo_fin !== null && $fin > (int) $serie->correlativo_fin) {
                    $disponibles = max(0, (int) $serie->correlativo_fin - $inicio + 1);

                    throw new \DomainException(
                        "La serie {$serie->nombre} solo tiene {$disponibles} carga(s) disponible(s) y se requieren {$cantidadVales} para la placa {$detalle->placa_cache}."
                    );
                }

                if ((float) $contrato->monto_disponible < $montoAsignado) {
                    throw new \DomainException(
                        "El contrato {$contrato->numero_contrato} no tiene saldo suficiente (disponible: \$".number_format((float) $contrato->monto_disponible, 2).', requerido: $'.number_format($montoAsignado, 2).').'
                    );
                }

                // Sincronizar detalle (cargas = monto 1:1 cuando valor = $1)
                $detalle->cantidad_galones = $cantidadVales;
                $detalle->monto_asignado = $montoAsignado;
                $detalle->estado_asignacion = 'asignado';
                $detalle->asignado_por = $detalle->asignado_por ?: $userId;
                $detalle->fecha_asignacion = $detalle->fecha_asignacion ?: now();
                $detalle->save();

                // Avanzar correlativo en la serie
                $serie->correlativo_actual = $fin + 1;
                $serie->save();

                // Descontar presupuesto del contrato
                $contrato->monto_disponible = round((float) $contrato->monto_disponible - $montoAsignado, 2);
                $contrato->save();

                if ($solicitud) {
                    $solicitud->contrato_id = $contrato->id;
                    $solicitud->serie_vale_id = $serie->id;
                    $solicitud->correlativo_inicio = $inicio;
                    $solicitud->correlativo_fin = $fin;
                    $solicitud->cantidad_vales = $cantidadVales;
                    $solicitud->valor_unitario_vale = $valorUnitario;
                    $solicitud->monto_asignado = $montoAsignado;
                    $solicitud->valor_total = $montoAsignado;
                    $solicitud->fecha_asignacion = now();
                    $solicitud->asignado_por = $userId;
                    $solicitud->estado = EstadoSolicitudEnum::ASIGNADA;
                    $solicitud->save();

                    SolicitudEstadoCambiado::dispatch(
                        $solicitud,
                        EstadoSolicitudEnum::APROBADA,
                        EstadoSolicitudEnum::ASIGNADA,
                        $actor,
                        ['accion' => 'asignar_lote'],
                    );
                }
            }

            $lote->estado = EstadoLoteEnum::COMPLETADO->value;
            $lote->save();

            Log::info('Lote de combustible completado', [
                'lote_id' => $lote->id,
                'completado_por' => $userId,
                'total_vehiculos' => $lote->detalles->count(),
                'total_galones' => $lote->total_galones,
                'monto_total' => $lote->total_monto,
            ]);

            app(AuditoriaService::class)
                ->registrar(
                    accion: AccionBitacoraEnum::COMPLETAR,
                    modelo: 'AsignacionCombustibleLote',
                    datos: [
                        'lote_id' => $lote->id,
                        'estado' => 'COMPLETADO',
                        'total_galones' => $lote->total_galones,
                        'monto_total' => $lote->total_monto,
                    ]
                );

            return $lote;
        });
    }
}

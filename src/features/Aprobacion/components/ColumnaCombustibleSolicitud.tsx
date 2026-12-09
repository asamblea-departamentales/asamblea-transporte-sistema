import React from 'react';
import { SolicitudCombustibleDetalle } from '../types';
import { Fuel, Calendar, Car, CalendarRange } from 'lucide-react';
import { formatDateSV, formatDateTimeSV, getPrioridadDisplay } from '@/shared/lib/formatDate';

interface ColumnaCombustibleSolicitudProps {
  solicitud: SolicitudCombustibleDetalle;
  justificacionOperativo?: string | null;
}

const formatCargasCount = (value: number): string =>
  Number.isInteger(value) ? `${value}` : value.toFixed(2);

export const ColumnaCombustibleSolicitud: React.FC<ColumnaCombustibleSolicitudProps> = ({
  solicitud,
  justificacionOperativo,
}) => {
  const prioridadInfo = getPrioridadDisplay(solicitud.prioridad_grupo || solicitud.prioridad);
  const cargasRaw = solicitud.cargas_solicitadas ?? solicitud.cantidad_combustible;
  const cargasSolicitadas = cargasRaw !== null && cargasRaw !== undefined && !Number.isNaN(Number(cargasRaw))
    ? Number(cargasRaw)
    : null;
  const destinoActividad = (solicitud.destino_actividad || solicitud.motivo || '').trim() || 'Sin motivo registrado';
  const observacionesSolicitante = (solicitud.observaciones_solicitante || '').trim();
  const mostrarObservaciones =
    observacionesSolicitante.length > 0 &&
    observacionesSolicitante !== destinoActividad &&
    observacionesSolicitante !== (justificacionOperativo || '').trim();
  const tienePeriodo = Boolean(solicitud.fecha_inicio_periodo || solicitud.fecha_fin_periodo);

  return (
    <div className="bg-white rounded-xl p-6 shadow-sm border border-slate-200 flex flex-col h-full">
      <div className="flex items-center justify-between gap-2 mb-5 pb-4 border-b border-slate-200">
        <div className="flex items-center gap-2">
          <Fuel className="text-slate-400" size={18} />
          <h3 className="font-bold text-slate-800 text-lg tracking-tight">Datos de Combustible</h3>
        </div>
        {prioridadInfo.label !== 'N/A' && (
          <span className={`inline-block px-2.5 py-0.5 rounded text-xs font-bold border ${prioridadInfo.badgeClass}`}>
            Prioridad {prioridadInfo.label}
          </span>
        )}
      </div>

      <div className="space-y-5 flex-1">
        {cargasSolicitadas !== null && (
          <div className="border border-indigo-200 rounded-lg p-4 flex gap-4 bg-indigo-50/60 items-center">
            <div className="w-11 h-11 rounded-full bg-indigo-100 text-indigo-600 flex items-center justify-center shrink-0">
              <Fuel size={20} />
            </div>
            <div className="flex-1">
              <p className="text-[11px] font-bold text-indigo-500 uppercase tracking-wider">Cargas Solicitadas por el Usuario</p>
              <div className="flex items-baseline gap-2 mt-0.5">
                <p className="text-2xl font-black text-indigo-900">
                  {formatCargasCount(cargasSolicitadas)} {cargasSolicitadas === 1 ? 'carga' : 'cargas'}
                </p>
                <span className="text-sm font-semibold text-indigo-700">
                  (${cargasSolicitadas.toFixed(2)})
                </span>
              </div>
            </div>
          </div>
        )}

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Solicitado por</p>
          <p className="text-sm text-slate-800 font-medium">{solicitud.solicitado_por || solicitud.solicitante}</p>
        </div>

        {solicitud.solicitada_para && (
          <div>
            <p className="text-[11px] font-bold text-indigo-500 uppercase tracking-wider mb-1">Solicitada para</p>
            <p className="text-sm text-indigo-700 font-semibold">{solicitud.solicitada_para}</p>
          </div>
        )}

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
            <Car size={12} /> Vehículo
          </p>
          <p className="text-sm text-slate-800 font-medium">{solicitud.vehiculo} - {solicitud.placa}</p>
        </div>

        <div className={tienePeriodo ? 'grid grid-cols-1 sm:grid-cols-2 gap-4' : ''}>
          <div>
            <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
              <Calendar size={12} /> Fecha de Solicitud
            </p>
            <p className="text-sm text-slate-800 font-medium">{formatDateTimeSV(solicitud.fecha_solicitud)}</p>
          </div>

          {tienePeriodo && (
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                <CalendarRange size={12} /> Período de Uso
              </p>
              <p className="text-sm text-slate-800 font-medium">
                {formatDateSV(solicitud.fecha_inicio_periodo, '—')} – {formatDateSV(solicitud.fecha_fin_periodo, '—')}
              </p>
            </div>
          )}
        </div>

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Destino / Actividad</p>
          <p className="text-sm text-slate-700 bg-slate-50 p-3 rounded-lg border border-slate-200">
            {destinoActividad}
          </p>
        </div>

        {mostrarObservaciones && (
          <div>
            <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Observaciones del Solicitante</p>
            <p className="text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-200 italic">
              "{observacionesSolicitante}"
            </p>
          </div>
        )}
      </div>
    </div>
  );
};

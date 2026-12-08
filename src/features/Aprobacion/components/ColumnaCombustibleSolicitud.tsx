import React from 'react';
import { SolicitudCombustibleDetalle } from '../types';
import { Fuel, Calendar, Car } from 'lucide-react';
import { formatDateTimeSV, getPrioridadDisplay } from '@/shared/lib/formatDate';

interface ColumnaCombustibleSolicitudProps {
  solicitud: SolicitudCombustibleDetalle;
}

export const ColumnaCombustibleSolicitud: React.FC<ColumnaCombustibleSolicitudProps> = ({ solicitud }) => {
  const prioridadInfo = getPrioridadDisplay(solicitud.prioridad_grupo || solicitud.prioridad);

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

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
            <Calendar size={12} /> Fecha de Solicitud
          </p>
          <p className="text-sm text-slate-800 font-medium">{formatDateTimeSV(solicitud.fecha_solicitud)}</p>
        </div>

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Motivo / Observación</p>
          <p className="text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-200 italic">
            "{solicitud.motivo}"
          </p>
        </div>
      </div>
    </div>
  );
};

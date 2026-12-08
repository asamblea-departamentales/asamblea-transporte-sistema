import React from 'react';
import { SolicitudDetalle } from '../types';
import { FileText, MapPin, Calendar, AlertTriangle } from 'lucide-react';
import { formatDateTimeSV, getPrioridadDisplay } from '@/shared/lib/formatDate';

interface ColumnaViajeProps {
  solicitud: SolicitudDetalle;
}

export const ColumnaViaje: React.FC<ColumnaViajeProps> = ({ solicitud }) => {
  const prioridadInfo = getPrioridadDisplay(solicitud.prioridad_grupo || solicitud.prioridad);

  return (
    <div className="bg-white rounded-xl p-6 shadow-sm border border-slate-200 flex flex-col h-full">
      <div className="flex items-center justify-between gap-2 mb-5 pb-4 border-b border-slate-200">
        <div className="flex items-center gap-2">
          <FileText className="text-slate-400" size={18} />
          <h3 className="font-bold text-slate-800 text-lg tracking-tight">Datos del Viaje</h3>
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
          <p className="text-sm text-slate-800 font-medium">{solicitud.solicitante || solicitud.solicitado_por}</p>
        </div>

        {solicitud.solicitada_para && (
          <div>
            <p className="text-[11px] font-bold text-indigo-500 uppercase tracking-wider mb-1">Solicitada para</p>
            <p className="text-sm text-indigo-700 font-semibold">{solicitud.solicitada_para}</p>
          </div>
        )}

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
            <MapPin size={12} /> Destino
          </p>
          <p className="text-sm text-slate-800 font-medium">{solicitud.destino}</p>
        </div>

        <div className="bg-slate-50 border border-slate-200 rounded-lg p-3">
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
            <Calendar size={12} /> Fecha y Hora de Salida
          </p>
          <p className="text-sm text-slate-800 font-semibold">
            {formatDateTimeSV(solicitud.fechas?.salida)}
          </p>
        </div>

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Motivo</p>
          <p className="text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-200 italic">
            "{solicitud.motivo}"
          </p>
        </div>

        {prioridadInfo.isAltaOCritica && (
          <div className="mt-auto bg-danger/5 border border-danger/20 text-danger p-3 rounded-lg flex items-start gap-2">
            <AlertTriangle size={16} className="shrink-0 mt-0.5" />
            <div>
              <p className="text-xs font-bold uppercase tracking-wider">Prioridad {prioridadInfo.label}</p>
              <p className="text-[11px] mt-0.5">Esta solicitud requiere atención inmediata.</p>
            </div>
          </div>
        )}
      </div>
    </div>
  );
};

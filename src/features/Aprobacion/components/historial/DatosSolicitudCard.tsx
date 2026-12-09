import { FileText, MapPin, Calendar, Car, Wrench, Fuel } from 'lucide-react';
import { formatDateTimeSV, getPrioridadDisplay } from '@/shared/lib/formatDate';

interface DatosSolicitudCardProps {
  isTransporteView: boolean;
  isCombustibleView: boolean;
  isMantenimientoView: boolean;
  solicitanteName: string;
  solicitadaPara?: string | null;
  prioridadRaw: string;
  prioridad: string;
  destino: string;
  fechaSalidaVal: string | undefined;
  motivo: string;
  // Combustible
  rawCreatedAt?: string;
  compFechaSolicitud?: string;
  cargasCombustible?: number | string | null;
  // Mantenimiento
  vehiculoMantenimientoMarca: string;
  vehiculoMantenimientoPlaca: string;
  tipoMantenimientoNombre: string;
  kilometrajeVal: number | null;
  rawFechaSugerida?: string;
}

export const DatosSolicitudCard = ({
  isTransporteView,
  isCombustibleView,
  isMantenimientoView,
  solicitanteName,
  solicitadaPara,
  prioridadRaw,
  prioridad,
  destino,
  fechaSalidaVal,
  motivo,
  rawCreatedAt,
  compFechaSolicitud,
  cargasCombustible,
  vehiculoMantenimientoMarca,
  vehiculoMantenimientoPlaca,
  tipoMantenimientoNombre,
  kilometrajeVal,
  rawFechaSugerida,
}: DatosSolicitudCardProps) => {
  const prioridadInfo = getPrioridadDisplay(prioridadRaw || prioridad);

  return (
    <div className="bg-white rounded-xl p-6 shadow-sm border border-slate-200">
      <div className="flex items-center gap-2 mb-5 pb-4 border-b border-slate-200">
        <FileText className="text-slate-400" size={18} />
        <h3 className="font-bold text-slate-800 text-lg tracking-tight">
          {isCombustibleView ? 'Datos de Combustible' : isMantenimientoView ? 'Datos de Mantenimiento' : 'Datos del Viaje'}
        </h3>
      </div>
      <div className="space-y-4">
        <div className="flex justify-between items-start gap-4">
          <div>
            <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Solicitado por</p>
            <p className="text-sm text-slate-800 font-medium">{solicitanteName}</p>
            {solicitadaPara && (
              <div className="mt-2">
                <p className="text-[11px] font-bold text-indigo-500 uppercase tracking-wider mb-0.5">Solicitada para</p>
                <p className="text-sm text-indigo-700 font-semibold">{solicitadaPara}</p>
              </div>
            )}
          </div>
          <div className="text-right">
            <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Prioridad</p>
            <span className={`inline-block px-2.5 py-0.5 rounded text-xs font-bold border ${prioridadInfo.badgeClass}`}>
              {prioridadInfo.label}
            </span>
          </div>
        </div>
        
        {isTransporteView && (
          <>
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                <MapPin size={12} /> Destino
              </p>
              <p className="text-sm text-slate-800 font-medium">{destino}</p>
            </div>
            <div className="bg-slate-50 border border-slate-200 rounded-lg p-3">
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                <Calendar size={12} /> Fecha y Hora de Salida
              </p>
              <p className="text-sm text-slate-800 font-semibold">
                {formatDateTimeSV(fechaSalidaVal)}
              </p>
            </div>
          </>
        )}

        {isCombustibleView && (
          <div className="space-y-4">
            {cargasCombustible !== null && cargasCombustible !== undefined && !Number.isNaN(Number(cargasCombustible)) && (
              <div className="bg-indigo-50/60 border border-indigo-200 rounded-lg p-3">
                <p className="text-[11px] font-bold text-indigo-500 uppercase tracking-wider mb-0.5 flex items-center gap-1">
                  <Fuel size={12} /> Cargas de Combustible
                </p>
                <p className="text-base font-bold text-indigo-900">
                  {Number.isInteger(Number(cargasCombustible)) ? Number(cargasCombustible) : Number(cargasCombustible).toFixed(2)}{' '}
                  {Number(cargasCombustible) === 1 ? 'carga' : 'cargas'}{' '}
                  <span className="text-xs font-semibold text-indigo-700">(${Number(cargasCombustible).toFixed(2)})</span>
                </p>
              </div>
            )}
            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                <Calendar size={12} /> Fecha de Solicitud
              </p>
              <p className="text-sm text-slate-800 font-medium">
                {formatDateTimeSV(rawCreatedAt || compFechaSolicitud)}
              </p>
            </div>
          </div>
        )}

        {isMantenimientoView && (
          <>
            <div className="grid grid-cols-2 gap-4">
              <div>
                <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                  <Car size={12} /> Vehículo
                </p>
                <p className="text-sm text-slate-800 font-medium">
                  {vehiculoMantenimientoMarca || vehiculoMantenimientoPlaca || 'N/A'}
                  {vehiculoMantenimientoPlaca && vehiculoMantenimientoMarca && (
                    <span className="text-slate-500 font-normal ml-1">({vehiculoMantenimientoPlaca})</span>
                  )}
                </p>
                {kilometrajeVal && (
                  <p className="text-xs text-slate-500 mt-0.5">Km: {kilometrajeVal} km</p>
                )}
              </div>
              <div>
                <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                  <Wrench size={12} /> Tipo Mantenimiento
                </p>
                <p className="text-sm text-slate-800 font-medium">
                  {tipoMantenimientoNombre}
                </p>
              </div>
            </div>

            <div>
              <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1 flex items-center gap-1">
                <Calendar size={12} /> Fecha Sugerida
              </p>
              <p className="text-sm text-slate-800 font-medium">
                {formatDateTimeSV(rawFechaSugerida)}
              </p>
            </div>
          </>
        )}

        <div>
          <p className="text-[11px] font-bold text-slate-400 uppercase tracking-wider mb-1">Motivo / Observación</p>
          <p className="text-sm text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-200 italic">
            "{motivo}"
          </p>
        </div>
      </div>
    </div>
  );
};

// Interfaces basadas en la respuesta de /comparativa

/** Backend puede enviar estado como string, objeto con .value, o null */
export type EstadoType = string | { value?: string; nombre?: string; status?: string } | null;

/** @deprecated Usar `normalizeEstado` de `@/shared/lib/normalizeEstado` directamente */
export { normalizeEstado as getEstadoString } from '@/shared/lib/normalizeEstado';

export interface SolicitudDetalle {
  id: string;
  horas_estimadas: number | null;
  solicitante: string;
  solicitado_por?: string | null;
  solicitada_para?: string | null;
  origen?: string;
  origen_lat?: number | null;
  origen_lng?: number | null;
  destino: string;
  destino_lat?: number | null;
  destino_lng?: number | null;
  prioridad?: string | null;
  prioridad_grupo?: string | null;
  fechas: {
    salida: string;
    retorno?: string | null;
  };
  motivo: string;
  decision_final?: 'operativo' | 'sistema' | null;
  comentario_jefe?: string | null;
  estado?: EstadoType;
  codigo: string;
}

export interface VehiculoSugerido {
  id: number;
  placa: string;
  modelo: string;
  nivel_combustible?: { valor: number; label: string };
}

export interface MotoristaSugerido {
  id: number;
  nombre: string;
  horas_periodo_7d?: number;
}

export interface AsignacionOperativo {
  autor: string;
  vehiculo: VehiculoSugerido;
  motorista: MotoristaSugerido;
  justificacion: string;
  cambio_detectado: string;
}

export interface SugerenciaSistema {
  score_confianza: number;
  vehiculo_sugerido: VehiculoSugerido;
  motorista_sugerido: MotoristaSugerido;
  horas_motorista_periodo?: number;
  bullets_tecnicos: string[];
}

export interface ComparativaResponse {
  solicitud: SolicitudDetalle;
  operativo: AsignacionOperativo | null;
  sistema: SugerenciaSistema | null;
}

export type DecisionType = 'operativo' | 'sistema' | 'ninguna';

export interface AprobacionState {
  decision: DecisionType;
  comentario: string;
}

// === TIPOS PARA COMBUSTIBLE ===

export interface SolicitudCombustibleDetalle {
  id: string;
  codigo: string;
  solicitante: string;
  solicitado_por?: string | null;
  solicitada_para?: string | null;
  vehiculo: string;
  placa: string;
  cantidad_combustible?: number | null;
  cargas_solicitadas?: number | null;
  destino_actividad?: string | null;
  observaciones_solicitante?: string | null;
  motivo: string;
  fecha_solicitud: string;
  fecha_inicio_periodo?: string | null;
  fecha_fin_periodo?: string | null;
  prioridad?: string | null;
  prioridad_grupo?: string | null;
  estado?: EstadoType;
  decision_final?: 'mantener' | 'manual' | 'operativo' | 'jefe' | null;
  comentario_jefe?: string | null;
}

export interface AsignacionOperativoCombustible {
  autor: string;
  monto_aprobado: number;
  justificacion: string;
}

export interface ComparativaCombustibleResponse {
  solicitud: SolicitudCombustibleDetalle;
  operativo: AsignacionOperativoCombustible | null;
}

export type DecisionCombustibleType = 'mantener' | 'manual' | 'ninguna';

// === TIPOS PARA MANTENIMIENTO ===

export interface SolicitudMantenimientoDetalle {
  id: string;
  codigo: string;
  solicitante: string;
  solicitado_por?: string | null;
  solicitada_para?: string | null;
  vehiculo: string | {
    placa?: string;
    marca?: string;
    veh_marca?: { nombre?: string };
    veh_modelo?: { nombre?: string };
  };
  placa: string;
  detalle?: string | null;
  motivo?: string;
  fecha_sugerida?: string;
  kilometraje_actual?: number;
  tipo_mantenimiento?: string | { nombre?: string };
  estado?: EstadoType;
  decision_final?: string | null;
  comentario_jefe?: string | null;
}

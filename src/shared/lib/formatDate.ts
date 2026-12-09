export const EL_SALVADOR_TIMEZONE = 'America/El_Salvador';

/**
 * Formatea una fecha/hora ISO o timestamp en zona horaria de El Salvador (UTC-6).
 */
export function formatDateTimeSV(value?: string | null, fallback = 'N/A'): string {
  if (!value) return fallback;

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return fallback;

  return new Intl.DateTimeFormat('es-SV', {
    timeZone: EL_SALVADOR_TIMEZONE,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: true,
  }).format(date);
}

/**
 * Formatea una fecha solo-día (YYYY-MM-DD) o ISO como DD/MM/YYYY en zona horaria de El Salvador.
 */
export function formatDateSV(value?: string | null, fallback = 'N/A'): string {
  if (!value) return fallback;

  const dateOnlyMatch = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value.trim());
  if (dateOnlyMatch) {
    const [, year, month, day] = dateOnlyMatch;
    return `${day}/${month}/${year}`;
  }

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return fallback;

  return new Intl.DateTimeFormat('es-SV', {
    timeZone: EL_SALVADOR_TIMEZONE,
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(date);
}

/**
 * Etiqueta legible y clases visuales para la prioridad de una solicitud.
 */
export function getPrioridadDisplay(prioridadRaw?: string | null): {
  label: string;
  normalized: string;
  badgeClass: string;
  isAltaOCritica: boolean;
} {
  const raw = (prioridadRaw ?? '').trim();
  const normalized = raw.toLowerCase();

  if (normalized === 'critica' || normalized === 'crítica') {
    return {
      label: 'Crítica',
      normalized: 'critica',
      badgeClass: 'bg-red-100 text-red-800 border-red-300',
      isAltaOCritica: true,
    };
  }

  if (normalized === 'alta' || normalized === 'urgente') {
    return {
      label: normalized === 'urgente' ? 'Urgente' : 'Alta',
      normalized: 'alta',
      badgeClass: 'bg-red-50 text-red-700 border-red-200',
      isAltaOCritica: true,
    };
  }

  if (normalized === 'media') {
    return {
      label: 'Media',
      normalized: 'media',
      badgeClass: 'bg-amber-50 text-amber-700 border-amber-200',
      isAltaOCritica: false,
    };
  }

  if (normalized === 'baja') {
    return {
      label: 'Baja',
      normalized: 'baja',
      badgeClass: 'bg-blue-50 text-blue-700 border-blue-200',
      isAltaOCritica: false,
    };
  }

  return {
    label: raw || 'N/A',
    normalized: normalized || 'n/a',
    badgeClass: 'bg-slate-50 text-slate-700 border-slate-200',
    isAltaOCritica: false,
  };
}

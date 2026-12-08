import { describe, expect, it } from 'vitest';
import { formatDateTimeSV, getPrioridadDisplay } from '../formatDate';

describe('formatDateTimeSV', () => {
  it('formatea fechas ISO con offset de El Salvador sin desfase de horas', () => {
    const formatted = formatDateTimeSV('2026-12-10T10:00:00-06:00');
    expect(formatted).toContain('10/12/2026');
    expect(formatted).toContain('10:00');
  });

  it('convierte fechas UTC (Z) correctamente a hora de El Salvador (UTC-6)', () => {
    const formatted = formatDateTimeSV('2026-12-10T16:00:00.000000Z');
    expect(formatted).toContain('10/12/2026');
    expect(formatted).toContain('10:00');
  });

  it('retorna el fallback cuando recibe null, vacio o fecha invalida', () => {
    expect(formatDateTimeSV(null)).toBe('N/A');
    expect(formatDateTimeSV(undefined, 'Sin fecha')).toBe('Sin fecha');
    expect(formatDateTimeSV('no-es-fecha', 'Sin fecha')).toBe('Sin fecha');
  });
});

describe('getPrioridadDisplay', () => {
  it('identifica prioridad critica y alta de forma insensible a mayusculas', () => {
    const critica = getPrioridadDisplay('critica');
    expect(critica.label).toBe('Crítica');
    expect(critica.isAltaOCritica).toBe(true);

    const alta = getPrioridadDisplay('ALTA');
    expect(alta.label).toBe('Alta');
    expect(alta.isAltaOCritica).toBe(true);
  });

  it('mapea media, baja y vacio correctamente', () => {
    expect(getPrioridadDisplay('media').isAltaOCritica).toBe(false);
    expect(getPrioridadDisplay('baja').label).toBe('Baja');
    expect(getPrioridadDisplay(null).label).toBe('N/A');
  });
});

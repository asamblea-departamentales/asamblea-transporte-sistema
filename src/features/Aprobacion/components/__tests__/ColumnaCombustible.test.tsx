import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { ColumnaCombustibleSolicitud } from '../ColumnaCombustibleSolicitud';
import { ColumnaCombustibleOperativo } from '../ColumnaCombustibleOperativo';

describe('Vista de Combustible en Aprobación', () => {
  it('muestra las cargas solicitadas por el usuario, destino/actividad y período sin duplicar el comentario del operativo', () => {
    render(
      <ColumnaCombustibleSolicitud
        justificacionOperativo="oki"
        solicitud={{
          id: '16',
          codigo: 'CB-2026-000016',
          solicitante: 'Julian Solicitante',
          solicitado_por: 'Julian Solicitante',
          vehiculo: 'Mitsubishi Lancer EX',
          placa: 'P618425',
          cantidad_combustible: 60,
          cargas_solicitadas: 60,
          destino_actividad: 'Gira institucional zona oriental',
          observaciones_solicitante: 'oki',
          motivo: 'Gira institucional zona oriental',
          fecha_solicitud: '2026-12-09T06:02:00.000Z',
          fecha_inicio_periodo: '2026-12-09',
          fecha_fin_periodo: '2026-12-12',
          prioridad_grupo: 'baja',
        }}
      />,
    );

    expect(screen.getByText(/Cargas Solicitadas por el Usuario/i)).toBeInTheDocument();
    expect(screen.getByText('60 cargas')).toBeInTheDocument();
    expect(screen.getByText('($60.00)')).toBeInTheDocument();
    expect(screen.getByText('Gira institucional zona oriental')).toBeInTheDocument();
    expect(screen.getByText('09/12/2026 – 12/12/2026')).toBeInTheDocument();
    expect(screen.queryByText(/Observaciones del Solicitante/i)).not.toBeInTheDocument();
  });

  it('indica cuando el operativo ajustó las cargas respecto a lo solicitado', () => {
    render(
      <ColumnaCombustibleOperativo
        data={{
          autor: 'Operativo',
          monto_aprobado: 45,
          justificacion: 'Ajuste por disponibilidad semanal',
        }}
        cargasSolicitadas={60}
        isSelected={true}
        isFaded={false}
        onSelect={() => {}}
      />,
    );

    expect(screen.getByText('45 cargas')).toBeInTheDocument();
    expect(screen.getByText('($45.00)')).toBeInTheDocument();
    expect(screen.getByText('Ajustado de 60 a 45 cargas')).toBeInTheDocument();
  });
});

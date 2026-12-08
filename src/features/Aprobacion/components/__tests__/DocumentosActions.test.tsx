import { fireEvent, render, screen, waitFor } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { toast } from 'sonner';
import { DocumentosActions } from '../DocumentosActions';
import { documentosApi } from '../../api/documentosApi';

vi.mock('@/features/Auth/context/useAuth', () => ({
  useAuth: () => ({
    user: { id: 1, name: 'Jefe', roles: ['jefe'] },
  }),
}));

vi.mock('../../api/documentosApi', () => ({
  documentosApi: {
    obtener: vi.fn(),
  },
}));

vi.mock('sonner', () => ({
  toast: {
    success: vi.fn(),
    error: vi.fn(),
  },
}));

describe('DocumentosActions', () => {
  beforeEach(() => {
    vi.clearAllMocks();
    URL.createObjectURL = vi.fn(() => 'blob:mock-pdf');
    URL.revokeObjectURL = vi.fn();
  });

  it('descarga el PDF automáticamente cuando el navegador bloquea ventanas emergentes', async () => {
    vi.spyOn(window, 'open').mockReturnValue(null);
    const clickSpy = vi.spyOn(HTMLAnchorElement.prototype, 'click').mockImplementation(() => {});
    vi.mocked(documentosApi.obtener).mockResolvedValue(new Blob(['%PDF-1.4'], { type: 'application/pdf' }));

    render(
      <DocumentosActions
        codigo="TR-2026-000022"
        modulo="transporte"
        estado="aprobada"
        vehiculoPlaca="N6645"
        motoristaNombre="NELSON EDGARDO COLORADO"
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Documento de Autorización/i }));

    await waitFor(() => {
      expect(documentosApi.obtener).toHaveBeenCalledWith({
        codigo: 'TR-2026-000022',
        modulo: 'transporte',
        tipo: 'transporte-documento-oficial',
        combustibleId: undefined,
      });
    });

    await waitFor(() => {
      expect(clickSpy).toHaveBeenCalledTimes(1);
    });
    expect(toast.error).not.toHaveBeenCalled();
    expect(toast.success).toHaveBeenCalledWith('PDF descargado correctamente.');
  });

  it('abre el PDF en nueva pestaña cuando window.open está permitido', async () => {
    const fakePopup = {
      closed: false,
      document: { title: '', body: { innerHTML: '' } },
      location: { href: '' },
      close: vi.fn(),
    } as unknown as Window;

    vi.spyOn(window, 'open').mockReturnValue(fakePopup);
    vi.mocked(documentosApi.obtener).mockResolvedValue(new Blob(['%PDF-1.4'], { type: 'application/pdf' }));

    render(
      <DocumentosActions
        codigo="TR-2026-000022"
        modulo="transporte"
        estado="aprobada"
        vehiculoPlaca="N6645"
        motoristaNombre="NELSON EDGARDO COLORADO"
      />
    );

    fireEvent.click(screen.getByRole('button', { name: /Misión Oficial/i }));

    await waitFor(() => {
      expect(fakePopup.location.href).toBe('blob:mock-pdf');
    });
    expect(toast.error).not.toHaveBeenCalled();
  });
});

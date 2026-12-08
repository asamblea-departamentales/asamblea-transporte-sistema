import { act, renderHook, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it, vi } from 'vitest';
import type { ReactNode } from 'react';
import { useAprobacionBase } from '../useAprobacionBase';

vi.mock('sonner', () => ({
  toast: {
    success: vi.fn(),
    error: vi.fn(),
  },
}));

const wrapper = ({ children }: { children: ReactNode }) => (
  <MemoryRouter>{children}</MemoryRouter>
);

describe('useAprobacionBase', () => {
  it('mantiene data, comentario y error en null cuando falla executeAction', async () => {
    const fetchFn = vi.fn().mockResolvedValue({ codigo: 'TR-2026-000022' });

    const { result } = renderHook(
      () => useAprobacionBase({ codigo: 'TR-2026-000022', fetchFn }),
      { wrapper }
    );

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.data).toEqual({ codigo: 'TR-2026-000022' });
    expect(result.current.error).toBeNull();

    act(() => {
      result.current.setComentario('Aprobado con asignacion operativa');
    });

    await act(async () => {
      await result.current.executeAction(
        () => Promise.reject({
          isAxiosError: true,
          response: {
            status: 422,
            data: { message: 'La licencia del motorista vence antes de la fecha del viaje.' },
          },
        }),
        'Solicitud procesada'
      );
    });

    // No debe destruir la vista con error fatal ni perder el comentario
    expect(result.current.error).toBeNull();
    expect(result.current.data).toEqual({ codigo: 'TR-2026-000022' });
    expect(result.current.comentario).toBe('Aprobado con asignacion operativa');
    expect(result.current.submitError).toBe('La licencia del motorista vence antes de la fecha del viaje.');

    act(() => {
      result.current.clearSubmitError();
    });
    expect(result.current.submitError).toBeNull();
  });

  it('asigna error fatal solo cuando falla la carga inicial', async () => {
    const fetchFn = vi.fn().mockRejectedValue({
      isAxiosError: true,
      response: { status: 404, data: { message: 'No encontrada' } },
    });

    const { result } = renderHook(
      () => useAprobacionBase({ codigo: 'TR-999', fetchFn }),
      { wrapper }
    );

    await waitFor(() => expect(result.current.isLoading).toBe(false));
    expect(result.current.data).toBeNull();
    expect(result.current.error).toBe('No encontrada');
    expect(result.current.submitError).toBeNull();
  });
});

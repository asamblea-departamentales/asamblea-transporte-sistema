<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    /**
     * Verifica que el usuario autenticado (y su perfil de motorista, si tiene)
     * siga activo en cada petición a la API. Si fue desactivado después de
     * recibir el token, revoca sus tokens y responde 403 de inmediato.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        $motorista = $user->motorista;

        if (! $user->activo || ($motorista && ! $motorista->activo)) {
            $user->tokens()->delete();

            return response()->json([
                'message' => 'La cuenta está desactivada. Contacte al administrador.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}

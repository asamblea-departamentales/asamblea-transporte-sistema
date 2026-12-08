<?php

// -----------------------------------------------------------------------------
// CONTROLADOR DE AUTENTICACIÓN POR TOKEN (API)
// -----------------------------------------------------------------------------
// Este controlador permite el inicio de sesión usando un "token" (una llave
// digital) en lugar de sesiones del navegador. Se usa para que aplicaciones
// externas, como una página web en Vercel, puedan conectarse al sistema.
// Al iniciar sesión devuelve un token que la aplicación debe guardar y
// enviar en cada petición para identificarse.

namespace App\Http\Controllers\Api;

use App\Domain\Solicitudes\Enums\AccionBitacoraEnum;
use App\Domain\Solicitudes\Services\AuditoriaService;
use App\Domain\Solicitudes\Services\LdapAuthenticator;
use App\Http\Controllers\Controller;
use App\Http\Requests\TokenLoginRequest;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class TokenAuthController extends Controller
{
    public function login(TokenLoginRequest $request)
    {
        $credentials = $request->validated();

        $rawUsername = trim((string) $credentials['username']);
        $username = LdapAuthenticator::normalizeUsername($rawUsername);
        $password = (string) $credentials['password'];

        $user = User::where('username', $username)->first();

        // Permite que los motoristas escriban su teléfono con o sin guiones (ej. 7700-0001 o 77000001).
        if (! $user) {
            $digitsOnly = preg_replace('/\D/', '', $rawUsername);
            if ($digitsOnly !== '' && $digitsOnly !== $username) {
                $user = User::where('username', $digitsOnly)
                    ->where(function ($query) {
                        $query->whereHas('motorista')
                            ->orWhereHas('roles', fn ($roleQuery) => $roleQuery->where('name', 'motorista'));
                    })
                    ->first();
            }
        }

        $authenticatedViaLdap = false;

        if (! $user && config('ldap.enabled')) {
            $user = $this->attemptLdapAndCreateUser($username, $password);
            $authenticatedViaLdap = $user !== null;
        }

        if (! $user) {
            return response()->json(['message' => 'Credenciales inválidas'], 401);
        }

        $motorista = $user->motorista;

        if (! $user->activo || ($motorista && ! $motorista->activo)) {
            return response()->json(['message' => 'La cuenta está desactivada. Contacte al administrador.'], 403);
        }

        $isSuperAdmin = $user->isSuperAdmin();
        $isMotorista = $user->hasRole('motorista') || $motorista !== null;

        if ($isSuperAdmin || $isMotorista) {
            // Cuentas locales: super_admin (contingencia) y motoristas (teléfono + PIN propio).
            if (! $user->password || ! Hash::check($password, $user->password)) {
                return response()->json(['message' => 'Credenciales inválidas'], 401);
            }
        } elseif (config('ldap.enabled')) {
            if (! $authenticatedViaLdap) {
                $ldapAuth = app(LdapAuthenticator::class);
                if (! $ldapAuth->authenticate($username, $password)) {
                    return response()->json(['message' => 'Credenciales inválidas'], 401);
                }
            }
        } else {
            if (! $user->password || ! Hash::check($password, $user->password)) {
                return response()->json(['message' => 'Credenciales inválidas'], 401);
            }
        }

        $user->tokens()->where('name', 'vercel')->delete();

        $token = $user->createToken('vercel')->plainTextToken;

        app(AuditoriaService::class)->registrar(
            AccionBitacoraEnum::LOGIN,
            'users',
            $user->id,
            ['via' => 'token'],
            $user->id,
        );

        $accesoTres = $user->tieneAccesoTresSolicitudes();
        $puedeTransporte = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_transporte;
        $puedeMantenimiento = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_mantenimiento;
        $puedeCombustible = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_combustible;

        return response()->json([
            'message' => 'Login exitoso',
            'token' => $token,
            'debe_cambiar_password' => (bool) $user->debe_cambiar_password,
            'motorista_id' => $user->motorista?->id,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'username' => $user->username,
                'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames() : [],
                'permissions' => method_exists($user, 'getAllPermissions') ? $user->getAllPermissions()->pluck('name') : [],
                'permisos_solicitud' => [
                    'transporte' => $puedeTransporte,
                    'mantenimiento' => $puedeMantenimiento,
                    'combustible' => $puedeCombustible,
                    'puede_indicar_solicitada_para' => $user->puedeIndicarSolicitadaPara(),
                ],
                'unidad' => $user->unidadSolicitante ? [
                    'id' => $user->unidadSolicitante->id,
                    'nombre' => $user->unidadSolicitante->nombre,
                    'transporte' => $puedeTransporte,
                    'mantenimiento' => $puedeMantenimiento,
                    'combustible' => $puedeCombustible,
                ] : null,
            ],
        ]);
    }

    protected function attemptLdapAndCreateUser(string $username, string $password): ?User
    {
        $ldapAuth = app(LdapAuthenticator::class);

        if (! $ldapAuth->authenticate($username, $password)) {
            return null;
        }

        $ldapUser = $ldapAuth->findUser($username);

        if (! $ldapUser) {
            return null;
        }

        if (User::where('email', $ldapUser['email'])->exists()) {
            Log::warning('LDAP colision de correo al auto-crear usuario desde API', [
                'username' => $username,
                'email' => $ldapUser['email'],
            ]);

            return null;
        }

        try {
            $user = User::create([
                'username' => $username,
                'name' => $ldapUser['name'],
                'email' => $ldapUser['email'],
                'password' => Hash::make(Str::random(32)),
                'activo' => true,
            ]);
        } catch (QueryException $e) {
            Log::error('LDAP error al guardar usuario auto-creado desde API', [
                'username' => $username,
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        $user->assignRole('solicitante');

        return $user;
    }

    public function me(Request $request)
    {
        $user = $request->user();

        $accesoTres = $user->tieneAccesoTresSolicitudes();
        $puedeTransporte = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_transporte;
        $puedeMantenimiento = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_mantenimiento;
        $puedeCombustible = $accesoTres || (bool) $user->unidadSolicitante?->puede_solicitar_combustible;

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'motorista_id' => $user->motorista?->id,
            'roles' => method_exists($user, 'getRoleNames') ? $user->getRoleNames() : [],
            'permissions' => method_exists($user, 'getAllPermissions') ? $user->getAllPermissions()->pluck('name') : [],
            'permisos_solicitud' => [
                'transporte' => $puedeTransporte,
                'mantenimiento' => $puedeMantenimiento,
                'combustible' => $puedeCombustible,
                'puede_indicar_solicitada_para' => $user->puedeIndicarSolicitadaPara(),
            ],
            'unidad' => $user->unidadSolicitante ? [
                'id' => $user->unidadSolicitante->id,
                'nombre' => $user->unidadSolicitante->nombre,
                'transporte' => $puedeTransporte,
                'mantenimiento' => $puedeMantenimiento,
                'combustible' => $puedeCombustible,
            ] : null,
        ]);
    }

    public function logout(Request $request)
    {
        app(AuditoriaService::class)->registrar(
            AccionBitacoraEnum::LOGOUT,
            'users',
            $request->user()->id,
            ['via' => 'token'],
        );

        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logout exitoso']);
    }
}

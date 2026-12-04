<?php

namespace App\Domain\Solicitudes\Services;

use Illuminate\Support\Facades\Log;
use LdapRecord\Auth\BindException;
use LdapRecord\Connection;
use Throwable;

class LdapAuthenticator
{
    protected function connection(): Connection
    {
        $name = config('ldap.default', 'default');
        $config = config("ldap.connections.{$name}", []);

        return new Connection([
            'hosts' => $config['hosts'] ?? [],
            'base_dn' => (string) ($config['base_dn'] ?? ''),
            'username' => (string) ($config['username'] ?? ''),
            'password' => (string) ($config['password'] ?? ''),
            'port' => (int) ($config['port'] ?? 389),
            'version' => (int) ($config['version'] ?? 3),
            'timeout' => (int) ($config['timeout'] ?? 5),
            'follow_referrals' => (bool) ($config['follow_referrals'] ?? false),
            'use_tls' => (bool) ($config['use_tls'] ?? false),
            'use_starttls' => (bool) ($config['use_starttls'] ?? false),
            'use_sasl' => (bool) ($config['use_sasl'] ?? false),
        ]);
    }

    /**
     * Normaliza un nombre de usuario ingresado por el usuario:
     * quita espacios, prefijos de dominio (ASAMBLEA\usuario) y sufijos (@asamblea.gob.sv),
     * y lo convierte a minúsculas.
     */
    public static function normalizeUsername(string $username): string
    {
        $normalized = trim($username);

        if (str_contains($normalized, '\\')) {
            $parts = explode('\\', $normalized);
            $normalized = end($parts) ?: '';
        }

        if (str_contains($normalized, '@')) {
            $normalized = strstr($normalized, '@', true) ?: '';
        }

        return strtolower(trim($normalized));
    }

    public function authenticate(string $username, string $password): bool
    {
        $username = self::normalizeUsername($username);

        if ($username === '' || $password === '') {
            return false;
        }

        $domain = trim((string) config('ldap.domain', 'ASAMBLEA'));
        $bindUsername = $domain !== '' ? "{$domain}\\{$username}" : $username;

        try {
            $connection = $this->connection();

            $connection->connect();

            return $connection->auth()->attempt(
                $bindUsername,
                $password
            );
        } catch (BindException $e) {
            Log::warning('LDAP credenciales invalidas', [
                'user' => $username,
                'error' => $e->getMessage(),
            ]);

            return false;
        } catch (Throwable $e) {
            Log::error('LDAP error general', [
                'user' => $username,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    public function findUser(string $username): ?array
    {
        $username = self::normalizeUsername($username);

        if ($username === '') {
            return null;
        }

        try {
            $connection = $this->connection();

            $connection->connect();

            $user = $connection->query()
                ->where('samaccountname', '=', $username)
                ->first();

            if (! $user || ! is_array($user)) {
                return null;
            }

            $name = $this->getLdapAttribute($user, 'displayname')
                ?? $this->getLdapAttribute($user, 'cn')
                ?? $username;

            $email = strtolower(trim(
                $this->getLdapAttribute($user, 'mail')
                ?? "{$username}@asamblea.gob.sv"
            ));

            return [
                'username' => $username,
                'name' => $name,
                'email' => $email,
            ];
        } catch (Throwable $e) {
            Log::error('LDAP busqueda de usuario fallo', [
                'user' => $username,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function getLdapAttribute(array $entry, string $attribute): ?string
    {
        $attribute = strtolower($attribute);

        if (! array_key_exists($attribute, $entry)) {
            return null;
        }

        $value = $entry[$attribute];

        if (is_array($value)) {
            return $value[0] ?? null;
        }

        return $value ?: null;
    }
}

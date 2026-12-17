<?php

namespace App\Auth;

use App\Models\LegacyUser;
use App\Support\CifradoLegacy;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\ConnectionResolverInterface;
use SensitiveParameter;

/**
 * Proveedor de usuarios sobre FBUSERSV4 con la clave cifrada del sistema legacy.
 *
 * El "remember me" no cabe en la tabla legacy: el token se guarda en la caché
 * configurada (file por defecto) y se valida contra el recaller cookie de Laravel.
 */
class LegacyUserProvider implements UserProvider
{
    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly CacheRepository $cache,
    ) {}

    public function retrieveById($identifier): ?LegacyUser
    {
        $nick = mb_strtoupper(trim((string) $identifier));

        if ($nick === '') {
            return null;
        }

        $fila = $this->db->connection('firebird')
            ->table('FBUSERSV4')
            ->where('NICK', $nick)
            ->first(['NICK', 'CATEGORIA', 'NOMBRE', 'APELLIDOPAT', 'APELLIDOMAT', 'CLAVE']);

        return $fila ? new LegacyUser((array) $fila) : null;
    }

    public function retrieveByToken($identifier, #[SensitiveParameter] $token): ?LegacyUser
    {
        $guardado = $this->cache->get($this->claveRecuerdo($identifier));

        if (! is_string($guardado) || $guardado === '' || ! hash_equals($guardado, (string) $token)) {
            return null;
        }

        return $this->retrieveById($identifier);
    }

    public function updateRememberToken(Authenticatable $user, #[SensitiveParameter] $token): void
    {
        $clave = $this->claveRecuerdo($user->getAuthIdentifier());

        if ($token === null || $token === '') {
            $this->cache->forget($clave);

            return;
        }

        $this->cache->forever($clave, $token);
    }

    public function retrieveByCredentials(array $credentials): ?LegacyUser
    {
        $usuario = $credentials['username'] ?? $credentials['NICK'] ?? null;

        return $usuario === null ? null : $this->retrieveById($usuario);
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $clave = (string) ($credentials['password'] ?? '');
        $guardada = (string) $user->getAuthPassword();

        return hash_equals($guardada, CifradoLegacy::encriptar($clave));
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void
    {
        // El algoritmo legacy no hace rehash.
    }

    private function claveRecuerdo(mixed $identifier): string
    {
        return 'remember_legacy:'.sha1(mb_strtoupper(trim((string) $identifier)));
    }
}

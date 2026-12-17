<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Usuario leído de FBUSERSV4 (no es un modelo Eloquent: la tabla es del sistema legacy).
 *
 * CATEGORIA define el rol: ADMIN tiene acceso a todo; ALMACEN solo a almacén,
 * ajuste de stock y traslados.
 */
class LegacyUser implements Authenticatable
{
    public function __construct(private array $datos) {}

    public function __get(string $nombre): mixed
    {
        return match (strtolower($nombre)) {
            'username', 'nick' => $this->datos['NICK'] ?? null,
            'name' => trim(($this->datos['NOMBRE'] ?? '').' '.($this->datos['APELLIDOPAT'] ?? '')),
            'role', 'categoria' => $this->datos['CATEGORIA'] ?? null,
            default => $this->datos[strtoupper($nombre)] ?? null,
        };
    }

    public function categoria(): string
    {
        return mb_strtoupper(trim((string) ($this->datos['CATEGORIA'] ?? '')));
    }

    public function esAdmin(): bool
    {
        return $this->categoria() === 'ADMIN';
    }

    public function esAlmacen(): bool
    {
        return $this->categoria() === 'ALMACEN';
    }

    public function tieneRol(string ...$roles): bool
    {
        $permitidos = array_map(fn (string $rol) => mb_strtoupper(trim($rol)), $roles);

        return in_array($this->categoria(), $permitidos, true);
    }

    /** Ruta inicial según el rol. */
    public function homeRoute(): string
    {
        return $this->esAdmin() ? 'cuentas.index' : 'ajuste.index';
    }

    public function getAuthIdentifierName(): string
    {
        return 'NICK';
    }

    public function getAuthIdentifier(): mixed
    {
        return $this->datos['NICK'] ?? null;
    }

    public function getAuthPasswordName(): string
    {
        return 'CLAVE';
    }

    public function getAuthPassword(): string
    {
        return (string) ($this->datos['CLAVE'] ?? '');
    }

    public function getRememberToken(): string
    {
        return (string) ($this->datos['remember_token'] ?? '');
    }

    public function setRememberToken($value): void
    {
        $this->datos['remember_token'] = $value;
    }

    public function getRememberTokenName(): string
    {
        return 'remember_token';
    }
}

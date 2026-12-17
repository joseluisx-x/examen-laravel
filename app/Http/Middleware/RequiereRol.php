<?php

namespace App\Http\Middleware;

use App\Models\LegacyUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta a los roles CATEGORIA de FBUSERSV4 indicados, p. ej. "rol:ADMIN,ALMACEN".
 */
class RequiereRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario instanceof LegacyUser || ! $usuario->tieneRol(...$roles)) {
            abort(403, 'Tu usuario no tiene permiso para acceder a esta sección.');
        }

        return $next($request);
    }
}

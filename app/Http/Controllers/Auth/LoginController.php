<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\LegacyUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Login con el sistema de autenticación propio de Laravel (guard "web", sesión).
 */
class LoginController extends Controller
{
    /** Intentos fallidos permitidos por usuario e IP antes de bloquear un minuto. */
    public const MAX_INTENTOS = 5;

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'username' => ['required', 'string', 'max:32'],
            'password' => ['required', 'string', 'max:255'],
        ], [], [
            'username' => 'usuario',
            'password' => 'contraseña',
        ]);

        $usuario = mb_strtoupper(trim($datos['username']));
        $llave = Str::transliterate($usuario.'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($llave, self::MAX_INTENTOS)) {
            throw ValidationException::withMessages([
                'username' => 'Demasiados intentos. Intenta de nuevo en '.RateLimiter::availableIn($llave).' segundos.',
            ]);
        }

        if (! Auth::attempt(['username' => $usuario, 'password' => $datos['password']], $request->boolean('recordar'))) {
            RateLimiter::hit($llave);

            throw ValidationException::withMessages([
                'username' => 'Usuario o contraseña incorrectos.',
            ]);
        }

        $autenticado = Auth::user();

        if (! $autenticado instanceof LegacyUser
            || ! ($autenticado->esAdmin() || $autenticado->esAlmacen())) {
            Auth::logout();

            throw ValidationException::withMessages([
                'username' => 'Tu usuario no tiene acceso al sistema de inventarios.',
            ]);
        }

        RateLimiter::clear($llave);
        $request->session()->regenerate();

        // La URL intentada puede ser de un módulo solo ADMIN (p. ej. /cuentas): si el rol
        // no puede entrar ahí, se ignora y se va a la pantalla inicial de su rol.
        return $autenticado->esAdmin()
            ? redirect()->intended(route($autenticado->homeRoute()))
            : redirect()->route($autenticado->homeRoute());
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}

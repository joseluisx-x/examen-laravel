<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('titulo', 'Inicio') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<header class="barra">
    <div class="contenido">
        <a class="marca" href="{{ route(auth()->user()->esAdmin() ? 'estado' : 'ajuste.index') }}">{{ config('app.name') }}</a>

        <button class="menu-toggle" type="button" id="menu-toggle" aria-controls="nav-principal" aria-expanded="false" aria-label="Abrir menú">☰ Menú</button>

        <nav id="nav-principal">
            @if (auth()->user()->esAdmin())
                <a href="{{ route('cuentas.index') }}" @class(['activo' => request()->routeIs('cuentas.*')])>Cuentas</a>
                <a href="{{ route('registros.index') }}" @class(['activo' => request()->routeIs('registros.*')])>Registro</a>
            @endif
            <a href="{{ route('almacen.create') }}" @class(['activo' => request()->routeIs('almacen.*')])>Almacén</a>
            <a href="{{ route('traslados.create') }}" @class(['activo' => request()->routeIs('traslados.*')])>Traslados</a>
            <a href="{{ route('ajuste.index') }}" @class(['activo' => request()->routeIs('ajuste.*')])>Ajuste de stock</a>
            @if (auth()->user()->esAdmin())
                <a href="{{ route('estado') }}" @class(['activo' => request()->routeIs('estado')])>Estado</a>
            @endif
        </nav>

        @auth
            <div class="sesion">
                <span class="suave">{{ auth()->user()->username }}</span>
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">Salir</button>
                </form>
            </div>
        @endauth
    </div>
</header>

<main class="contenido">
    @if (session('exito'))
        <div class="panel exito" role="status">{{ session('exito') }}</div>
    @endif

    @if ($errors->any())
        <div class="panel errores">
            @foreach ($errors->all() as $error)
                <div>{{ $error }}</div>
            @endforeach
        </div>
    @endif

    @yield('contenido')
</main>

<script>
(() => {
    const boton = document.getElementById('menu-toggle');
    const nav = document.getElementById('nav-principal');
    if (!boton || !nav) return;

    boton.addEventListener('click', () => {
        const abierto = nav.classList.toggle('abierto');
        boton.setAttribute('aria-expanded', abierto ? 'true' : 'false');
    });
})();
</script>
</body>
</html>

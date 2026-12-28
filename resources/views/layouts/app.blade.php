<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Clientes') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <script src="{{ asset('js/app.js') }}" defer></script>
</head>
<body>
<header>
    <nav>
        <a href="{{ route('clients.index') }}">Clientes</a>
        @can('audit.view')
            <a href="{{ route('audit.index') }}">Auditoría</a>
        @endcan
    </nav>
    @auth
        <div class="actions">
            <span>{{ auth()->user()->name }}</span>
            <a href="{{ route('account.devices.index') }}">Mis dispositivos</a>
            <a href="{{ route('account.password.edit') }}">Contraseña</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-secondary" type="submit">Salir</button>
            </form>
        </div>
    @endauth
</header>
<main>
    @if (session('status'))
        <div class="flash">{{ session('status') }}</div>
    @endif

    @yield('content')
</main>
</body>
</html>

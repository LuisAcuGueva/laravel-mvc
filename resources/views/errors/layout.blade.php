<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
<main>
    <div class="card">
        <h1>@yield('title')</h1>
        <p class="muted">@yield('message')</p>
        <a class="btn" href="{{ url('/') }}">Ir al inicio</a>
    </div>
</main>
</body>
</html>

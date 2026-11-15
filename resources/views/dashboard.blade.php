<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Panel | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Panel de tesorería</h1>
            @if (session('status'))
                <p class="exito" role="status">{{ session('status') }}</p>
            @endif
            <p>Bienvenido, {{ auth()->user()->name }}.</p>
            @can('users.view')
                <p><a href="{{ route('users.index') }}">Administrar usuarios</a></p>
            @endcan
            @can('students.view')
                <p><a href="{{ route('students.index') }}">Estudiantes</a></p>
            @endcan
            @can('receipts.view')
                <p><a href="{{ route('receipts.index') }}">Recibos</a></p>
            @endcan
            @can('catalogs.manage')
                <p><a href="{{ route('catalogs.home') }}">Organización académica</a></p>
            @endcan
            @can('fees.manage')
                <p><a href="{{ route('charge-concepts.index') }}">Conceptos de cobro</a></p>
                <p><a href="{{ route('fees.index') }}">Tarifas</a></p>
            @endcan
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit">Cerrar sesión</button>
            </form>
        </div>
    </main>
</body>
</html>

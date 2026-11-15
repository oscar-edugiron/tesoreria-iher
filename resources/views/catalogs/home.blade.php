<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Organización académica | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Organización académica</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        <ul>
            <li><a href="{{ route('academic-years.index') }}">Años académicos</a></li>
            <li><a href="{{ route('catalogs.index', 'grades') }}">Grados</a></li>
            <li><a href="{{ route('catalogs.index', 'careers') }}">Carreras</a></li>
            <li><a href="{{ route('catalogs.index', 'shifts') }}">Jornadas</a></li>
            <li><a href="{{ route('catalogs.index', 'sections') }}">Secciones</a></li>
        </ul>
    </main>
</body>
</html>

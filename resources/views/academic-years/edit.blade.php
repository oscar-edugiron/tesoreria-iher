<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Editar año académico | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Editar año académico</h1>
            <p><a href="{{ route('academic-years.index') }}">Volver a años académicos</a></p>
            @if ($errors->any())
                <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif
            <form method="POST" action="{{ route('academic-years.update', $academicYear) }}">
                @csrf
                @method('PUT')
                <div class="campo"><label for="year">Año (2000 a 2100)</label><input id="year" name="year" type="number" min="2000" max="2100" step="1" value="{{ old('year', $academicYear->year) }}" required></div>
                <button type="submit">Guardar cambios</button>
            </form>
            <p><a href="{{ route('academic-years.index') }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Ficha de estudiante | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>{{ $student->first_names }} {{ $student->last_names }}</h1>
            <p><a href="{{ route('students.index') }}">Volver a estudiantes</a></p>
            @if (session('status'))
                <p class="exito" role="status">{{ session('status') }}</p>
            @endif
            <dl class="ficha">
                <dt>Nombres</dt><dd>{{ $student->first_names }}</dd>
                <dt>Apellidos</dt><dd>{{ $student->last_names }}</dd>
                <dt>DNI</dt><dd>{{ $student->formatted_dni ?? 'Sin DNI' }}</dd>
                <dt>Fecha de nacimiento</dt><dd>{{ $student->birth_date?->format('d/m/Y') ?? 'No registrado' }}</dd>
                <dt>Teléfono</dt><dd>{{ $student->phone ?? 'No registrado' }}</dd>
                <dt>Dirección</dt><dd>{{ $student->address ?? 'No registrado' }}</dd>
            </dl>
            @can('students.update')
                <p><a href="{{ route('students.edit', $student) }}">Editar</a></p>
            @endcan
        </div>
    </main>
</body>
</html>

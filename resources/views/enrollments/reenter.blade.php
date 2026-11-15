<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reingresar | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Reingresar</h1>
            <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
            <dl class="ficha">
                <dt>Año académico</dt><dd>{{ $enrollment->academicYear->year }}</dd>
                <dt>Grado</dt><dd>{{ $enrollment->grade->name }}</dd>
                <dt>Fecha de retiro</dt><dd>{{ $enrollment->withdrawn_on?->format('d/m/Y') ?? 'No registrada' }}</dd>
                <dt>Motivo del retiro</dt><dd>{{ $enrollment->withdrawal_reason ?? 'Sin motivo' }}</dd>
            </dl>
            <p class="aviso">Al reingresar se borrarán la fecha y el motivo del retiro.</p>
            <form method="POST" action="{{ route('enrollments.reenter', $enrollment) }}">
                @csrf
                @method('PATCH')
                <button type="submit">Confirmar reingreso</button>
            </form>
            <p><a href="{{ route('students.show', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>

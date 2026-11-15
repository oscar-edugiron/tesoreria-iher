<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Generar cargos | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="contenedor">
        <div class="tarjeta tarjeta-ancha">
            <p class="institucion">IHER · Choluteca</p>
            <h1>Generar cargos</h1>
            <p><a href="{{ route('students.show', $student) }}">Volver a la ficha</a></p>
            <dl class="ficha">
                <dt>Estudiante</dt><dd>{{ $student->first_names }} {{ $student->last_names }}</dd>
                <dt>Año académico</dt><dd>{{ $enrollment->academicYear->year }}</dd>
                <dt>Grado</dt><dd>{{ $enrollment->grade->name }}</dd>
                <dt>Carrera</dt><dd>{{ $enrollment->career?->name ?? 'Sin carrera' }}</dd>
            </dl>
            @if (count($messages) > 0)
                <div class="error" role="alert">
                    <p>No se pueden generar los cargos.</p>
                    @foreach ($messages as $message)
                        <p>{{ $message }}</p>
                    @endforeach
                </div>
            @endif
            @if ($plan->isUpToDate())
                <p class="aviso" role="status">Los cargos de esta matrícula ya estaban generados.</p>
            @endif
            @if (count($plan->items) > 0)
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Cargo</th><th>Monto</th><th>Estado</th></tr></thead>
                        <tbody>
                            @foreach ($plan->items as $item)
                                <tr>
                                    <td>{{ $item->description }}</td>
                                    <td>{{ $item->formattedAmount() }}</td>
                                    <td>{{ $item->exists ? 'Ya generado' : 'Se creará' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($plan->hasPending())
                    <p><strong>Total a generar: {{ $plan->formattedPendingTotal() }}</strong></p>
                @endif
            @endif
            @if ($plan->canGenerate())
                <form method="POST" action="{{ route('enrollments.charges.generate', $enrollment) }}">
                    @csrf
                    <button type="submit">Generar cargos</button>
                </form>
            @endif
            <p><a href="{{ route('students.show', $student) }}">Cancelar</a></p>
        </div>
    </main>
</body>
</html>

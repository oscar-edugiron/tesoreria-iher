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
        <div class="tarjeta tarjeta-ancha">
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
            <p class="acciones">
                @can('students.update')
                    <a href="{{ route('students.edit', $student) }}">Editar datos</a>
                @endcan
                @can('enrollments.create')
                    <a href="{{ route('enrollments.create', $student) }}">Matricular</a>
                @endcan
                @can('charges.view')
                    <a href="{{ route('students.account', $student) }}">Estado de cuenta</a>
                @endcan
                @can('payments.create')
                    <a href="{{ route('students.payments.create', $student) }}">Cobrar</a>
                @endcan
            </p>
            @can('enrollments.view')
                <h2>Matrículas</h2>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <div class="tabla-contenedor">
                    <table>
                        <thead><tr><th>Año</th><th>Grado</th><th>Carrera</th><th>Jornada</th><th>Sección</th><th>Fecha de matrícula</th><th>Estado</th>@canany(['enrollments.update', 'charges.create'])<th>Acciones</th>@endcanany</tr></thead>
                        <tbody>
                            @forelse ($enrollments as $enrollment)
                                <tr>
                                    <td>{{ $enrollment->academicYear->year }}</td>
                                    <td>{{ $enrollment->grade->name }}</td>
                                    <td>{{ $enrollment->career?->name ?? '—' }}</td>
                                    <td>{{ $enrollment->shift?->name ?? '—' }}</td>
                                    <td>{{ $enrollment->section?->name ?? '—' }}</td>
                                    <td>{{ $enrollment->enrolled_on->format('d/m/Y') }}</td>
                                    <td>
                                        {{ $enrollment->status->value }}
                                        @if ($enrollment->withdrawn_on)
                                            <br>Retiro: {{ $enrollment->withdrawn_on->format('d/m/Y') }}
                                        @endif
                                        @if ($enrollment->withdrawal_reason)
                                            <br>Motivo: {{ $enrollment->withdrawal_reason }}
                                        @endif
                                    </td>
                                    @canany(['enrollments.update', 'charges.create'])
                                        <td>
                                            @can('enrollments.update')
                                                <a href="{{ route('enrollments.edit', $enrollment) }}">Corregir</a>
                                                @if ($enrollment->isEnrolled())
                                                    <a href="{{ route('enrollments.withdraw.form', $enrollment) }}">Retirar</a>
                                                @else
                                                    <a href="{{ route('enrollments.reenter.form', $enrollment) }}">Reingresar</a>
                                                @endif
                                            @endcan
                                            @if ($enrollment->isEnrolled())
                                                @can('charges.create')
                                                    <a href="{{ route('enrollments.charges.preview', $enrollment) }}">Generar cargos</a>
                                                @endcan
                                            @endif
                                        </td>
                                    @endcanany
                                </tr>
                            @empty
                                <tr><td colspan="{{ auth()->user()->canAny(['enrollments.update', 'charges.create']) ? 8 : 7 }}">Sin matrículas registradas.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            @endcan
        </div>
    </main>
</body>
</html>

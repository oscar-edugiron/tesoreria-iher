<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estudiantes | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Estudiantes</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        @can('students.create')
            <p><a href="{{ route('students.create') }}">Registrar estudiante</a></p>
        @endcan
        @if (session('status'))
            <p class="exito" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="error" role="alert">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        <form method="GET" action="{{ route('students.index') }}" class="busqueda">
            <label for="search">Buscar por nombre, apellido o DNI</label>
            <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100">
            @if ($canFilterByEnrollment)
                <div class="filtro">
                    <label for="academic_year_id">Año académico</label>
                    <select id="academic_year_id" name="academic_year_id">
                        <option value="">Todos</option>
                        @foreach ($academicYears as $academicYear)
                            <option value="{{ $academicYear->id }}" @selected($selectedAcademicYearId === $academicYear->id)>{{ $academicYear->year }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="filtro">
                    <label for="grade_id">Grado</label>
                    <select id="grade_id" name="grade_id">
                        <option value="">Todos</option>
                        @foreach ($grades as $grade)
                            <option value="{{ $grade->id }}" @selected($selectedGradeId === $grade->id)>{{ $grade->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button type="submit">Buscar</button>
        </form>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Apellidos</th><th>Nombres</th><th>DNI</th><th>Teléfono</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($students as $student)
                        <tr>
                            <td>{{ $student->last_names }}</td>
                            <td>{{ $student->first_names }}</td>
                            <td>{{ $student->formatted_dni ?? 'Sin DNI' }}</td>
                            <td>{{ $student->phone }}</td>
                            <td>
                                <a href="{{ route('students.show', $student) }}">Ver</a>
                                @can('students.update')
                                    <a href="{{ route('students.edit', $student) }}">Editar</a>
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
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5">No se encontraron estudiantes.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <nav aria-label="Paginación">
            @if ($students->previousPageUrl())
                <a href="{{ $students->previousPageUrl() }}">Anterior</a>
            @endif
            <span>Página {{ $students->currentPage() }} de {{ $students->lastPage() }}</span>
            @if ($students->nextPageUrl())
                <a href="{{ $students->nextPageUrl() }}">Siguiente</a>
            @endif
        </nav>
    </main>
</body>
</html>

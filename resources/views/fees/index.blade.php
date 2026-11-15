<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tarifas | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <main class="pagina">
        <p class="institucion">IHER · Choluteca</p>
        <h1>Tarifas</h1>
        @can('dashboard.view')
            <p><a href="{{ route('dashboard') }}">Volver al panel</a></p>
        @endcan
        <p><a href="{{ route('fees.create') }}">Crear tarifa</a></p>
        <p><a href="{{ route('charge-concepts.index') }}">Conceptos de cobro</a></p>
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
        <form method="GET" action="{{ route('fees.index') }}" class="busqueda">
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
            <button type="submit">Filtrar</button>
        </form>
        <div class="tabla-contenedor">
            <table>
                <thead><tr><th>Año</th><th>Grado</th><th>Carrera</th><th>Concepto</th><th>Monto</th><th>Estado</th><th>Acciones</th></tr></thead>
                <tbody>
                    @forelse ($fees as $fee)
                        <tr data-fee="{{ $fee->id }}">
                            <td>{{ $fee->academicYear->year }}</td>
                            <td>{{ $fee->grade->name }}</td>
                            <td>{{ $fee->career?->name ?? 'Sin carrera' }}</td>
                            <td>{{ $fee->chargeConcept->name }}</td>
                            <td>{{ $fee->formatted_amount }}</td>
                            <td>{{ $fee->is_active ? 'Activo' : 'Inactivo' }}</td>
                            <td>
                                <a href="{{ route('fees.edit', $fee) }}">Editar</a>
                                @if ($fee->is_active)
                                    <form method="POST" action="{{ route('fees.deactivate', $fee) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Desactivar</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('fees.activate', $fee) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit">Reactivar</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7">No hay tarifas registradas.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <nav aria-label="Paginación">
            @if ($fees->previousPageUrl())
                <a href="{{ $fees->previousPageUrl() }}">Anterior</a>
            @endif
            <span>Página {{ $fees->currentPage() }} de {{ $fees->lastPage() }}</span>
            @if ($fees->nextPageUrl())
                <a href="{{ $fees->nextPageUrl() }}">Siguiente</a>
            @endif
        </nav>
    </main>
</body>
</html>

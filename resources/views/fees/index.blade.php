<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Tarifas | Tesorería IHER</title>
    <link rel="stylesheet" href="{{ asset('css/administracion.css') }}">
</head>
<body>
    <div class="app">
        <aside class="lateral no-imprimir">
            <img class="logo" src="{{ asset('img/logo-iher.webp') }}" alt="IHER, Instituto Hondureño de Educación por Radio" width="1536" height="1024">
            <nav aria-label="Navegación principal">
                @can('dashboard.view')
                    <a class="lateral-enlace" href="{{ route('dashboard') }}"><span class="icono icono-inicio" aria-hidden="true"></span>Inicio</a>
                @endcan
                @can('students.view')
                    <a class="lateral-enlace" href="{{ route('students.index') }}"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
                @endcan
                @can('receipts.view')
                    <a class="lateral-enlace" href="{{ route('receipts.index') }}"><span class="icono icono-recibos" aria-hidden="true"></span>Recibos</a>
                @endcan
                @can('sales.create')
                    <a class="lateral-enlace" href="{{ route('public-sales.create') }}"><span class="icono icono-cobrar" aria-hidden="true"></span>Venta al público</a>
                @endcan
                @can('document-requests.view')
                    <a class="lateral-enlace" href="{{ route('document-requests.index') }}"><span class="icono icono-matricular" aria-hidden="true"></span>Certificaciones</a>
                @endcan
                @canany(['subsedes.manage', 'subsede-contributions.view'])
                    <a class="lateral-enlace" href="{{ route('subsedes.home') }}"><span class="icono icono-subsedes" aria-hidden="true"></span>Subsedes</a>
                @endcanany
                @canany(['reports.view', 'reports.income', 'receipts.view'])
                    <a class="lateral-enlace" href="{{ route('reports.index') }}"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
                @endcanany
                @can('catalogs.manage')
                    <a class="lateral-enlace" href="{{ route('catalogs.home') }}"><span class="icono icono-academico" aria-hidden="true"></span>Organización académica</a>
                @endcan
                @can('academic-results.manage')
                    <a class="lateral-enlace" href="{{ route('year-closing.index') }}"><span class="icono icono-cierre-anio" aria-hidden="true"></span>Cierre de año</a>
                @endcan
                @can('fees.manage')
                    <a class="lateral-enlace" href="{{ route('charge-concepts.index') }}"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
                    <a class="lateral-enlace activo" href="{{ route('fees.index') }}" aria-current="page"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
                @endcan
                @can('users.view')
                    <a class="lateral-enlace" href="{{ route('users.index') }}"><span class="icono icono-usuarios" aria-hidden="true"></span>Usuarios</a>
                @endcan
            </nav>
        </aside>
        <div class="principal">
            <header class="barra no-imprimir">
                <details class="usuario">
                    <summary>
                        <span class="usuario-iniciales" aria-hidden="true">{{ auth()->user()->initials }}</span>
                        <span class="usuario-datos">
                            <span class="usuario-nombre">{{ auth()->user()->name }}</span>
                            <span class="usuario-rol">{{ auth()->user()->getRoleNames()->first() ?? 'Sin rol' }}</span>
                        </span>
                        <span class="icono icono-abajo" aria-hidden="true"></span>
                    </summary>
                    <div class="usuario-menu">
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="boton boton-secundario boton-bloque" type="submit"><span class="icono icono-salir" aria-hidden="true"></span>Cerrar sesión</button>
                        </form>
                    </div>
                </details>
            </header>
            <main class="contenido">
                @can('dashboard.view')
                    <a class="enlace-volver" href="{{ route('dashboard') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver al panel</a>
                @endcan
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-tarifas" aria-hidden="true"></span></span>
                    <div>
                        <h1>Tarifas</h1>
                        <p>Montos por año, grado, carrera y concepto.</p>
                    </div>
                </div>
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
                <section class="panel" aria-label="Listado de tarifas">
                    <div class="herramientas">
                        <form method="GET" action="{{ route('fees.index') }}" class="herramientas-formulario">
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
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Filtrar</button>
                        </form>
                        <a class="boton boton-secundario" href="{{ route('charge-concepts.index') }}"><span class="icono icono-conceptos" aria-hidden="true"></span>Conceptos de cobro</a>
                        <a class="boton boton-principal" href="{{ route('fees.create') }}"><span class="icono icono-mas" aria-hidden="true"></span>Crear tarifa</a>
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead><tr><th>Año</th><th>Grado</th><th>Carrera</th><th>Concepto</th><th class="monto">Monto</th><th>Estado</th><th class="columna-acciones">Acciones</th></tr></thead>
                            <tbody>
                                @forelse ($fees as $fee)
                                    <tr data-fee="{{ $fee->id }}">
                                        <td>{{ $fee->academicYear->year }}</td>
                                        <td>{{ $fee->grade->name }}</td>
                                        <td>{{ $fee->career?->name ?? 'Sin carrera' }}</td>
                                        <td>{{ $fee->chargeConcept->name }}</td>
                                        <td class="monto">{{ $fee->formatted_amount }}</td>
                                        <td><span class="insignia {{ $fee->is_active ? 'insignia-verde' : 'insignia-gris' }}">{{ $fee->is_active ? 'Activo' : 'Inactivo' }}</span></td>
                                        <td class="celda-acciones acciones-en-linea">
                                            <a class="boton boton-icono" href="{{ route('fees.edit', $fee) }}" title="Editar" aria-label="Editar"><span class="icono icono-editar" aria-hidden="true"></span><span class="solo-lectores">Editar</span></a>
                                            @if ($fee->is_active)
                                                <form method="POST" action="{{ route('fees.deactivate', $fee) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="boton boton-secundario" type="submit">Desactivar</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('fees.activate', $fee) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button class="boton boton-secundario" type="submit">Reactivar</button>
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
                    <div class="paginacion">
                        <nav aria-label="Paginación">
                            @if ($fees->previousPageUrl())
                                <a href="{{ $fees->previousPageUrl() }}">Anterior</a>
                            @endif
                            <span>Página {{ $fees->currentPage() }} de {{ $fees->lastPage() }}</span>
                            @if ($fees->nextPageUrl())
                                <a href="{{ $fees->nextPageUrl() }}">Siguiente</a>
                            @endif
                        </nav>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estudiantes | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('students.index') }}" aria-current="page"><span class="icono icono-estudiantes" aria-hidden="true"></span>Estudiantes</a>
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
                    <a class="lateral-enlace" href="{{ route('fees.index') }}"><span class="icono icono-tarifas" aria-hidden="true"></span>Tarifas</a>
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
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-estudiantes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Estudiantes</h1>
                        <p>Gestione el registro de estudiantes del IHER.</p>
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
                <div class="estadisticas">
                    <div class="estadistica">
                        <span class="estadistica-icono"><span class="icono icono-estudiantes" aria-hidden="true"></span></span>
                        <div>
                            <span class="estadistica-etiqueta">Total de estudiantes</span>
                            <span class="estadistica-numero">{{ $statistics['total'] }}</span>
                        </div>
                    </div>
                    @can('enrollments.view')
                        <div class="estadistica">
                            <span class="estadistica-icono estadistica-icono-verde"><span class="icono icono-ok" aria-hidden="true"></span></span>
                            <div>
                                <span class="estadistica-etiqueta">Matriculados</span>
                                <span class="estadistica-numero">{{ $statistics['enrolled'] }}</span>
                            </div>
                        </div>
                        <div class="estadistica">
                            <span class="estadistica-icono estadistica-icono-gris"><span class="icono icono-reloj" aria-hidden="true"></span></span>
                            <div>
                                <span class="estadistica-etiqueta">Sin matrícula activa</span>
                                <span class="estadistica-numero">{{ $statistics['withoutEnrollment'] }}</span>
                            </div>
                        </div>
                    @endcan
                </div>
                <section class="panel" aria-label="Listado de estudiantes">
                    <div class="herramientas">
                        <form method="GET" action="{{ route('students.index') }}" class="herramientas-formulario">
                            <div class="campo-icono">
                                <label class="solo-lectores" for="search">Buscar por nombre, apellido o DNI</label>
                                <span class="icono icono-buscar" aria-hidden="true"></span>
                                <input id="search" type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Buscar estudiante por nombre o identidad...">
                            </div>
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
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Buscar</button>
                        </form>
                        @can('students.create')
                            <a class="boton boton-principal" href="{{ route('students.create') }}"><span class="icono icono-mas" aria-hidden="true"></span>Registrar estudiante</a>
                        @endcan
                    </div>
                    <div class="tabla-contenedor">
                        <table>
                            <thead>
                                <tr>
                                    <th>N.º</th>
                                    <th>Nombre completo</th>
                                    <th>Identidad</th>
                                    <th>Teléfono</th>
                                    @if ($canFilterByEnrollment)
                                        <th>Estado</th>
                                    @endif
                                    <th class="columna-acciones">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($students as $student)
                                    <tr>
                                        <td>{{ $students->firstItem() + $loop->index }}</td>
                                        <td>{{ $student->first_names }} {{ $student->last_names }}</td>
                                        <td>{{ $student->formatted_dni ?? 'Sin DNI' }}</td>
                                        <td>{{ $student->phone }}</td>
                                        @if ($canFilterByEnrollment)
                                            <td>
                                                @if ($student->has_active_enrollment)
                                                    <span class="insignia insignia-verde">Matriculado</span>
                                                @else
                                                    <span class="insignia insignia-gris">Sin matrícula</span>
                                                @endif
                                            </td>
                                        @endif
                                        <td class="celda-acciones">
                                            <a class="boton boton-icono" href="{{ route('students.show', $student) }}" title="Ver" aria-label="Ver"><span class="icono icono-ver" aria-hidden="true"></span><span class="solo-lectores">Ver</span></a>
                                            @can('students.update')
                                                <a class="boton boton-icono" href="{{ route('students.edit', $student) }}" title="Editar" aria-label="Editar"><span class="icono icono-editar" aria-hidden="true"></span><span class="solo-lectores">Editar</span></a>
                                            @endcan
                                            @can('payments.create')
                                                <a class="boton boton-icono" href="{{ route('students.payments.create', $student) }}" title="Cobrar" aria-label="Cobrar"><span class="icono icono-cobrar" aria-hidden="true"></span><span class="solo-lectores">Cobrar</span></a>
                                            @endcan
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td class="tabla-vacia" colspan="{{ $canFilterByEnrollment ? 6 : 5 }}">No se encontraron estudiantes.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="paginacion">
                        <p>Mostrando {{ $students->firstItem() ?? 0 }} a {{ $students->lastItem() ?? 0 }} de {{ $students->total() }} {{ $students->total() === 1 ? 'estudiante' : 'estudiantes' }}</p>
                        <nav aria-label="Paginación">
                            @if ($students->previousPageUrl())
                                <a href="{{ $students->previousPageUrl() }}">Anterior</a>
                            @endif
                            <span>Página {{ $students->currentPage() }} de {{ $students->lastPage() }}</span>
                            @if ($students->nextPageUrl())
                                <a href="{{ $students->nextPageUrl() }}">Siguiente</a>
                            @endif
                        </nav>
                    </div>
                </section>
            </main>
        </div>
    </div>
</body>
</html>

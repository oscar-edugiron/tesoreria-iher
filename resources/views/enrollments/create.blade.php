<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Matricular estudiante | Tesorería IHER</title>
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
                <a class="enlace-volver" href="{{ route('students.show', $student) }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a la ficha</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-matricular" aria-hidden="true"></span></span>
                    <div>
                        <h1>Matricular estudiante</h1>
                        <p><strong>{{ $student->first_names }} {{ $student->last_names }}</strong> · DNI: {{ $student->formatted_dni ?? 'Sin DNI' }}</p>
                    </div>
                </div>
                <section class="panel panel-formulario" aria-label="Datos de la matrícula">
                    @if ($errors->any())
                        <div class="error" role="alert"><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                    @endif
                    @if ($academicYears->isEmpty() || $grades->isEmpty())
                        <div class="aviso" role="alert">
                            @if ($academicYears->isEmpty())
                                <p>No hay años académicos activos. Pida al administrador que registre o reactive uno antes de matricular.</p>
                            @endif
                            @if ($grades->isEmpty())
                                <p>No hay grados activos. Pida al administrador que registre o reactive uno antes de matricular.</p>
                            @endif
                        </div>
                        <div class="acciones">
                            <a class="boton boton-secundario" href="{{ route('students.show', $student) }}">Cancelar</a>
                        </div>
                    @else
                        <form method="POST" action="{{ route('enrollments.store', $student) }}">
                            @csrf
                            <div class="campo">
                                <label for="academic_year_id">Año académico</label>
                                <select id="academic_year_id" name="academic_year_id" required>
                                    <option value="">Seleccione un año</option>
                                    @foreach ($academicYears as $academicYear)
                                        <option value="{{ $academicYear->id }}" @selected((string) old('academic_year_id') === (string) $academicYear->id)>{{ $academicYear->year }}</option>
                                    @endforeach
                                </select>
                                @error('academic_year_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="grade_id">Grado</label>
                                <select id="grade_id" name="grade_id" required>
                                    <option value="">Seleccione un grado</option>
                                    @foreach ($grades as $grade)
                                        <option value="{{ $grade->id }}" @selected((string) old('grade_id') === (string) $grade->id)>{{ $grade->name }}</option>
                                    @endforeach
                                </select>
                                @error('grade_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="career_id">Carrera (opcional)</label>
                                <select id="career_id" name="career_id">
                                    <option value="">Sin carrera</option>
                                    @foreach ($careers as $career)
                                        <option value="{{ $career->id }}" @selected((string) old('career_id') === (string) $career->id)>{{ $career->name }}@if ($career->grades->isNotEmpty()) ({{ $career->grades->pluck('name')->implode(', ') }})@endif</option>
                                    @endforeach
                                </select>
                                <p class="ayuda-campo">De Primero a Décimo se deja sin carrera.</p>
                                @error('career_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="shift_id">Jornada (opcional)</label>
                                <select id="shift_id" name="shift_id">
                                    <option value="">Sin jornada</option>
                                    @foreach ($shifts as $shift)
                                        <option value="{{ $shift->id }}" @selected((string) old('shift_id') === (string) $shift->id)>{{ $shift->name }}</option>
                                    @endforeach
                                </select>
                                @error('shift_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="section_id">Sección (opcional)</label>
                                <select id="section_id" name="section_id">
                                    <option value="">Sin sección</option>
                                    @foreach ($sections as $section)
                                        <option value="{{ $section->id }}" @selected((string) old('section_id') === (string) $section->id)>{{ $section->name }}</option>
                                    @endforeach
                                </select>
                                @error('section_id')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="campo">
                                <label for="enrolled_on">Fecha de matrícula</label>
                                <input id="enrolled_on" name="enrolled_on" type="date" value="{{ old('enrolled_on', $today) }}" required>
                                @error('enrolled_on')<p class="error">{{ $message }}</p>@enderror
                            </div>
                            <div class="acciones">
                                <button class="boton boton-principal" type="submit">Matricular</button>
                                <a class="boton boton-secundario" href="{{ route('students.show', $student) }}">Cancelar</a>
                            </div>
                        </form>
                    @endif
                </section>
            </main>
        </div>
    </div>
</body>
</html>

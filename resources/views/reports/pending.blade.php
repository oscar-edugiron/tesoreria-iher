<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Estudiantes con saldo pendiente | Tesorería IHER</title>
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
                    <a class="lateral-enlace activo" href="{{ route('reports.index') }}" aria-current="page"><span class="icono icono-reportes" aria-hidden="true"></span>Reportes</a>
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
                <a class="enlace-volver" href="{{ route('reports.index') }}"><span class="icono icono-volver" aria-hidden="true"></span>Volver a reportes</a>
                <div class="encabezado-pagina">
                    <span class="encabezado-icono"><span class="icono icono-reportes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Estudiantes con saldo pendiente</h1>
                        <p>Cargos vigentes con saldo de las matrículas del año académico.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                <section class="panel" aria-label="Filtros del reporte">
                    <form class="filtros-reporte" method="GET" action="{{ route('reports.pending') }}">
                        <div class="filtro">
                            <label for="academic_year_id">Año académico</label>
                            <select id="academic_year_id" name="academic_year_id">
                                @foreach ($options['years'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['year'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="grade_id">Grado</label>
                            <select id="grade_id" name="grade_id">
                                <option value="">Todos</option>
                                @foreach ($options['grades'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['grade'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="section_id">Sección</label>
                            <select id="section_id" name="section_id">
                                <option value="">Todas</option>
                                @foreach ($options['sections'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['section'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="filtro">
                            <label for="career_id">Carrera</label>
                            <select id="career_id" name="career_id">
                                <option value="">Todas</option>
                                @foreach ($options['careers'] as $option)
                                    <option value="{{ $option['id'] }}" @selected($filters['career'] === $option['id'])>{{ $option['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver reporte</button>
                    </form>
                </section>
                @if ($report === null)
                    <section class="panel" aria-label="Sin años académicos">
                        <p class="grafico-vacio">No hay años académicos registrados.</p>
                    </section>
                @else
                    @if ($canExport)
                        <div class="reporte-acciones">
                            <a class="boton boton-secundario" href="{{ route('reports.pending.print', array_filter(['academic_year_id' => $filters['year'], 'grade_id' => $filters['grade'], 'section_id' => $filters['section'], 'career_id' => $filters['career']])) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                        </div>
                    @endif
                    <div class="tablero-cifras">
                        <div class="tarjeta-cifra tarjeta-cifra-amarilla">
                            <span class="tarjeta-cifra-numero">{{ \App\Support\Money::format($report['totals']['balance']) }}</span>
                            <span class="tarjeta-cifra-etiqueta">Saldo pendiente</span>
                            <span class="tarjeta-cifra-detalle">Año {{ $filters['yearLabel'] }}</span>
                        </div>
                        <div class="tarjeta-cifra tarjeta-cifra-oscura">
                            <span class="tarjeta-cifra-numero">{{ $report['totals']['students'] }}</span>
                            <span class="tarjeta-cifra-etiqueta">Estudiantes con saldo</span>
                        </div>
                    </div>
                    <section class="panel" aria-labelledby="titulo-saldos">
                        <h2 id="titulo-saldos">Saldos por estudiante</h2>
                        @if ($report['page']['last'] > 1)
                            <p>Estudiantes {{ ($report['page']['current'] - 1) * $report['page']['perPage'] + 1 }} a {{ ($report['page']['current'] - 1) * $report['page']['perPage'] + count($report['students']) }} de {{ $report['totals']['students'] }}. Los totales de arriba y del pie son de todos los estudiantes.</p>
                        @endif
                        @if ($report['students'] === [])
                            <p class="grafico-vacio">No hay estudiantes con saldo pendiente.</p>
                        @else
                            <div class="tabla-contenedor">
                                <table class="tabla-reporte">
                                    <thead><tr><th>Descripción</th><th>Concepto</th><th class="monto">Monto</th><th class="monto">Abonado</th><th class="monto">Saldo</th></tr></thead>
                                    @foreach ($report['students'] as $student)
                                        <tbody>
                                            <tr class="fila-tipo">
                                                <th colspan="5">
                                                    <span class="reporte-estudiante">
                                                        <span>{{ $student['name'] }} · DNI {{ $student['dni'] ?? 'sin DNI' }} · Año {{ $student['year'] }} · {{ $student['grade'] }}@if ($student['section']) · Sección {{ $student['section'] }}@endif @if ($student['career']) · {{ $student['career'] }}@endif</span>
                                                        @can('charges.view')
                                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('students.account', $student['id']) }}"><span class="icono icono-cuenta" aria-hidden="true"></span>Estado de cuenta</a>
                                                        @endcan
                                                    </span>
                                                </th>
                                            </tr>
                                            @foreach ($student['charges'] as $charge)
                                                <tr><td>{{ $charge['description'] }}</td><td>{{ $charge['concept'] }}</td><td class="monto">{{ \App\Support\Money::format($charge['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['balance']) }}</td></tr>
                                            @endforeach
                                            <tr class="fila-subtotal"><th colspan="2">Subtotal del estudiante</th><td class="monto">{{ \App\Support\Money::format($student['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($student['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($student['balance']) }}</td></tr>
                                        </tbody>
                                    @endforeach
                                    <tfoot><tr><th colspan="2">Total general ({{ $report['totals']['students'] }} estudiantes)</th><td class="monto">{{ \App\Support\Money::format($report['totals']['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['balance']) }}</td></tr></tfoot>
                                </table>
                            </div>
                            @if ($report['page']['last'] > 1)
                                <div class="paginacion">
                                    <nav aria-label="Paginación">
                                        @if ($report['page']['current'] > 1)
                                            <a href="{{ route('reports.pending', array_filter(['academic_year_id' => $filters['year'], 'grade_id' => $filters['grade'], 'section_id' => $filters['section'], 'career_id' => $filters['career']]) + ['page' => $report['page']['current'] - 1]) }}">Anterior</a>
                                        @endif
                                        <span>Página {{ $report['page']['current'] }} de {{ $report['page']['last'] }}</span>
                                        @if ($report['page']['current'] < $report['page']['last'])
                                            <a href="{{ route('reports.pending', array_filter(['academic_year_id' => $filters['year'], 'grade_id' => $filters['grade'], 'section_id' => $filters['section'], 'career_id' => $filters['career']]) + ['page' => $report['page']['current'] + 1]) }}">Siguiente</a>
                                        @endif
                                    </nav>
                                </div>
                            @endif
                        @endif
                    </section>
                    @if ($report['unassigned']['students'] !== [])
                        <section class="panel" aria-labelledby="titulo-sin-matricula">
                            <h2 id="titulo-sin-matricula">Sin matrícula asociada</h2>
                            <p>Cargos vigentes con saldo que no pertenecen a ninguna matrícula, solo de los estudiantes de esta página.</p>
                            <div class="tabla-contenedor">
                                <table class="tabla-reporte">
                                    <thead><tr><th>Descripción</th><th>Concepto</th><th class="monto">Monto</th><th class="monto">Abonado</th><th class="monto">Saldo</th></tr></thead>
                                    @foreach ($report['unassigned']['students'] as $student)
                                        <tbody>
                                            <tr class="fila-tipo">
                                                <th colspan="5">
                                                    <span class="reporte-estudiante">
                                                        <span>{{ $student['name'] }}</span>
                                                        @can('charges.view')
                                                            <a class="boton boton-secundario boton-pequeno" href="{{ route('students.account', $student['id']) }}"><span class="icono icono-cuenta" aria-hidden="true"></span>Estado de cuenta</a>
                                                        @endcan
                                                    </span>
                                                </th>
                                            </tr>
                                            @foreach ($student['charges'] as $charge)
                                                <tr><td>{{ $charge['description'] }}</td><td>{{ $charge['concept'] }}</td><td class="monto">{{ \App\Support\Money::format($charge['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($charge['balance']) }}</td></tr>
                                            @endforeach
                                            <tr class="fila-subtotal"><th colspan="2">Subtotal del estudiante</th><td class="monto">{{ \App\Support\Money::format($student['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($student['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($student['balance']) }}</td></tr>
                                        </tbody>
                                    @endforeach
                                    <tfoot><tr><th colspan="2">Total sin matrícula asociada</th><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['amount']) }}</td><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['paid']) }}</td><td class="monto">{{ \App\Support\Money::format($report['unassigned']['totals']['balance']) }}</td></tr></tfoot>
                                </table>
                            </div>
                        </section>
                    @endif
                @endif
            </main>
        </div>
    </div>
</body>
</html>

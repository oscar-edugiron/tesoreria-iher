<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Aportes por subsede | Tesorería IHER</title>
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
                    <span class="encabezado-icono"><span class="icono icono-subsedes" aria-hidden="true"></span></span>
                    <div>
                        <h1>Aportes por subsede</h1>
                        <p>Entregas emitidas de las subsedes{{ $year === null ? '' : ' en el año '.$year->year }}.</p>
                    </div>
                </div>
                @if ($errors->any())
                    <div class="error" role="alert">
                        @foreach ($errors->all() as $error)
                            <p>{{ $error }}</p>
                        @endforeach
                    </div>
                @endif
                @if ($report === null)
                    <section class="panel" aria-label="Sin años">
                        <p class="grafico-vacio">No hay años académicos registrados.</p>
                    </section>
                @else
                    <section class="panel" aria-label="Filtros del reporte">
                        <form class="filtros-reporte" method="GET" action="{{ route('reports.subsedes') }}">
                            <div class="filtro">
                                <label for="academic_year_id">Año académico</label>
                                <select id="academic_year_id" name="academic_year_id">
                                    @foreach ($years as $option)
                                        <option value="{{ $option->id }}" @selected($year->id === $option->id)>{{ $option->year }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="boton boton-secundario" type="submit"><span class="icono icono-filtro" aria-hidden="true"></span>Ver reporte</button>
                        </form>
                    </section>
                    @if ($canExport)
                        <div class="reporte-acciones">
                            <a class="boton boton-secundario" href="{{ route('reports.subsedes.print', ['academic_year_id' => $year->id]) }}"><span class="icono icono-imprimir" aria-hidden="true"></span>Imprimir / Guardar PDF</a>
                        </div>
                    @endif
                    <section class="panel" aria-labelledby="titulo-subsedes">
                        <h2 id="titulo-subsedes">Aportes por subsede del año {{ $year->year }}</h2>
                        @if ($report['rows'] === [])
                            <p class="grafico-vacio">No hay entregas emitidas en este año.</p>
                        @else
                            <div class="tabla-contenedor">
                                <table class="tabla-reporte">
                                    <thead><tr><th>Subsede</th><th class="monto">Matrícula</th><th class="monto">Libros</th><th class="monto">Aporte de mensualidad</th><th class="monto">Total</th><th class="monto">Entregas</th><th>Meses cubiertos</th></tr></thead>
                                    <tbody>
                                        @foreach ($report['rows'] as $row)
                                            <tr>
                                                <td>{{ $row['name'] }}</td>
                                                <td class="monto">{{ \App\Support\Money::format($row['enrollment']) }}</td>
                                                <td class="monto">{{ \App\Support\Money::format($row['books']) }}</td>
                                                <td class="monto">{{ \App\Support\Money::format($row['monthly']) }}</td>
                                                <td class="monto">{{ \App\Support\Money::format($row['total']) }}</td>
                                                <td class="monto">{{ $row['count'] }}</td>
                                                <td>{{ $row['months'] === [] ? '—' : implode(', ', $row['months']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot><tr><th>Total</th><td class="monto">{{ \App\Support\Money::format($report['totals']['enrollment']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['books']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['monthly']) }}</td><td class="monto">{{ \App\Support\Money::format($report['totals']['total']) }}</td><td class="monto">{{ $report['totals']['count'] }}</td><td></td></tr></tfoot>
                                </table>
                            </div>
                        @endif
                    </section>
                @endif
            </main>
        </div>
    </div>
</body>
</html>
